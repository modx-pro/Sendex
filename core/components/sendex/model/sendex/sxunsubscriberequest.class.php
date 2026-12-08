<?php

/**
 * Classify an unsubscribe request that arrived from an email (#180).
 *
 * - one_click: RFC 8058 POST from the mail client (`List-Unsubscribe=One-Click`)
 * - confirm:   GET from a link scanner or a user click; render the form, never unsubscribe
 * - execute:   POST from the rendered form, or legacy GET when confirmation is disabled
 * - none:      not a code unsubscribe request
 */
class sxUnsubscribeRequest
{
    const MODE_NONE = 'none';
    const MODE_CONFIRM = 'confirm';
    const MODE_ONE_CLICK = 'one_click';
    const MODE_EXECUTE = 'execute';

    /**
     * @param array $request $_REQUEST-like
     * @param array $server $_SERVER-like
     * @param bool $confirmEnabled show the confirmation form for plain GET links
     * @return string one of the MODE_* constants
     */
    public static function mode(array $request, array $server = array(), $confirmEnabled = true)
    {
        if (!self::hasCode($request)) {
            return self::MODE_NONE;
        }

        $method = self::requestMethod($server);
        if (self::isOneClick($request, $method)) {
            return self::MODE_ONE_CLICK;
        }
        if ($method === 'POST') {
            return self::MODE_EXECUTE;
        }

        return $confirmEnabled ? self::MODE_CONFIRM : self::MODE_EXECUTE;
    }

    /**
     * @param array $request
     * @return bool
     */
    public static function hasCode(array $request)
    {
        return isset($request['sx_action'])
            && (string) $request['sx_action'] === 'unsubscribe'
            && !empty($request['code']);
    }

    /**
     * RFC 8058: POST with the body `List-Unsubscribe=One-Click`.
     *
     * @param array $request
     * @param string $method Request method
     * @return bool
     */
    public static function isOneClick(array $request, $method)
    {
        $method = strtoupper(trim((string) $method));
        if ($method !== 'POST') {
            return false;
        }

        $value = isset($request['List-Unsubscribe']) ? $request['List-Unsubscribe'] : null;

        return is_string($value) && strcasecmp(trim($value), 'One-Click') === 0;
    }

    /**
     * @param array $server
     * @return string
     */
    protected static function requestMethod(array $server)
    {
        return strtoupper(trim((string) (isset($server['REQUEST_METHOD']) ? $server['REQUEST_METHOD'] : 'GET')));
    }
}
