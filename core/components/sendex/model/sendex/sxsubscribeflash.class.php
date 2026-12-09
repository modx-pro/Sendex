<?php

require_once dirname(__FILE__) . '/sxsubscriberegistry.class.php';

/**
 * Signed PRG flash for the frontend snippet (#183).
 *
 * The flash travels in the URL as an opaque HMAC-signed token: a message
 * supplied only via ?sx_message=... is ignored, and every token is bound to
 * the newsletter id and widget key of the snippet instance that handled the
 * request. No PHP session is needed (anonymous_sessions=0): the one-time
 * nonce is kept in the MODX registry and consumed on restore (#239).
 */
class sxSubscribeFlash
{
    public const PARAM = 'sx_flash';
    public const TTL = 600;
    public const MAX_TOKEN_LENGTH = 4096;
    public const MAX_MESSAGE_LENGTH = 500;

    /**
     * @param object $modx
     * @param array $payload
     * @param int|string $newsletterId
     * @param string $widgetKey
     * @param int|null $now
     * @return string
     */
    public static function encode($modx, array $payload, $newsletterId, $widgetKey, $now = null)
    {
        $message = isset($payload['message']) ? (string) $payload['message'] : '';
        if (strlen($message) > self::MAX_MESSAGE_LENGTH) {
            $message = substr($message, 0, self::MAX_MESSAGE_LENGTH);
        }

        $nonce = self::nonce();
        $data = array(
            'newsletter_id' => (int) $newsletterId,
            'widget_key'    => (string) $widgetKey,
            'issued_at'     => $now === null ? time() : (int) $now,
            'nonce'         => $nonce,
            'message'       => $message,
            'class'         => isset($payload['class']) ? (string) $payload['class'] : '',
            'error'         => empty($payload['error']) ? 0 : 1,
            'subscribed'    => empty($payload['subscribed']) ? 0 : 1,
            'confirmed'     => empty($payload['confirmed']) ? 0 : 1,
            'unsubscribed'  => empty($payload['unsubscribed']) ? 0 : 1,
        );

        $json = json_encode($data);
        if (!is_string($json) || $json === '') {
            return '';
        }

        $encoded = self::base64UrlEncode($json);
        $signature = self::sign($encoded, $modx);
        if ($encoded === '' || $signature === '') {
            return '';
        }

        // Without the server-side record the token could never be restored.
        if (!sxSubscribeRegistry::storeFlash($modx, $nonce, self::TTL)) {
            return '';
        }

        return $encoded . '.' . $signature;
    }

    /**
     * @param object $modx
     * @param array $request
     * @param int|string $newsletterId
     * @param string $widgetKey
     * @param int|null $now
     * @return array|null
     */
    public static function restore($modx, array $request, $newsletterId, $widgetKey, $now = null)
    {
        if (!isset($request[self::PARAM]) || !is_string($request[self::PARAM])) {
            return null;
        }

        $data = self::decode($request[self::PARAM], $modx, $now);
        if ($data === null) {
            return null;
        }

        if (
            $data['newsletter_id'] !== (int) $newsletterId
            || $data['widget_key'] !== (string) $widgetKey
        ) {
            return null;
        }

        // One-time: a replayed URL finds no nonce any more (#239).
        if (sxSubscribeRegistry::consumeFlash($modx, $data['nonce']) === null) {
            return null;
        }

        return array(
            'message'      => $data['message'],
            'class'        => $data['class'],
            'error'        => $data['error'],
            'subscribed'   => $data['subscribed'],
            'confirmed'    => $data['confirmed'],
            'unsubscribed' => $data['unsubscribed'],
        );
    }

    /**
     * @param string $token
     * @param object $modx
     * @param int|null $now
     * @return array|null
     */
    protected static function decode($token, $modx, $now = null)
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $expected = self::sign($parts[0], $modx);
        if ($expected === '' || !hash_equals($expected, $parts[1])) {
            return null;
        }

        $json = self::base64UrlDecode($parts[0]);
        if ($json === '') {
            return null;
        }

        $data = json_decode($json, true);
        if (!is_array($data) || !self::isValidPayload($data)) {
            return null;
        }

        $now = $now === null ? time() : (int) $now;
        $age = $now - $data['issued_at'];
        // Allow one minute of clock skew, reject stale tokens.
        if ($age < -60 || $age > self::TTL) {
            return null;
        }

        return $data;
    }

    /**
     * @param array $data
     * @return bool
     */
    protected static function isValidPayload(array $data)
    {
        $keys = array(
            'newsletter_id',
            'widget_key',
            'issued_at',
            'nonce',
            'message',
            'class',
            'error',
            'subscribed',
            'confirmed',
            'unsubscribed',
        );
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                return false;
            }
        }

        return is_int($data['newsletter_id'])
            && is_string($data['widget_key'])
            && is_int($data['issued_at'])
            && $data['issued_at'] > 0
            && is_string($data['nonce'])
            && preg_match('/^[a-f0-9]{32}$/', $data['nonce']) === 1
            && is_string($data['message'])
            && is_string($data['class'])
            && self::isFlag($data['error'])
            && self::isFlag($data['subscribed'])
            && self::isFlag($data['confirmed'])
            && self::isFlag($data['unsubscribed']);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private static function isFlag($value)
    {
        return $value === 0 || $value === 1;
    }

    /**
     * @param string $encoded
     * @param object $modx
     * @return string
     */
    protected static function sign($encoded, $modx)
    {
        $key = self::signingKey($modx);
        if ($key === '') {
            return '';
        }

        return hash_hmac('sha256', 'sendex-flash|' . $encoded, $key);
    }

    /**
     * site_id is a random per-install identifier already used as the CSRF key.
     *
     * On stock MODX it is a modX property loaded from config.inc.php, not a
     * system setting, so the property must win over getOption() (#238).
     *
     * @param object $modx
     * @return string
     */
    protected static function signingKey($modx)
    {
        if (!is_object($modx)) {
            return '';
        }

        $key = isset($modx->site_id) ? trim((string) $modx->site_id) : '';
        if ($key !== '') {
            return $key;
        }

        if (!method_exists($modx, 'getOption')) {
            return '';
        }

        return trim((string) $modx->getOption('site_id', null, ''));
    }

    /**
     * @return string 32 hex chars
     */
    private static function nonce()
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param string $value
     * @return string
     */
    protected static function base64UrlEncode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param string $value
     * @return string
     */
    protected static function base64UrlDecode($value)
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            return '';
        }

        $padded = strtr($value, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? '' : $decoded;
    }
}
