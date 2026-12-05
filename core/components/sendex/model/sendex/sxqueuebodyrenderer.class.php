<?php

require_once dirname(__FILE__) . '/sxnewsletterqueueusers.class.php';

/**
 * Render queue email body at send time for compact rows (#64).
 *
 * Call chain from issue #64: `sxQueue::send()` → `sxQueueSender::deliverMail`
 * → `sxNewsletterMailer::messageFromQueue` → this class when body is empty.
 *
 * Compact mode: empty `email_body` (no separate column). Legacy rows with non-empty
 * `email_body` skip rendering and are sent as-is via sxNewsletterMailer.
 */
class sxQueueBodyRenderer
{
    /**
     * True when queue row stores pre-rendered HTML (legacy). False = compact (#64).
     *
     * @param object $queue sxQueue-like
     * @return bool
     */
    public static function usesStoredBody($queue)
    {
        return trim((string) self::field($queue, 'email_body')) !== '';
    }

    public const RENDER_SKIP_RECIPIENT_INELIGIBLE = 'recipient_ineligible';
    public const RENDER_ERROR_TEMPLATE_MISSING = 'template_missing';
    public const RENDER_ERROR_NEWSLETTER_MISSING = 'newsletter_missing';
    public const RENDER_ERROR_SUBSCRIBER_MISSING = 'subscriber_missing';

    /**
     * @param object $xpdo
     * @param object $queue sxQueue-like
     * @return string|false
     */
    public static function renderForQueue($xpdo, $queue)
    {
        $newsletterId = (int) self::field($queue, 'newsletter_id');
        /** @var sxNewsletter|null $newsletter */
        $newsletter = $xpdo->getObject('sxNewsletter', $newsletterId);
        if (!$newsletter) {
            return false;
        }

        $subscriber = self::resolveSubscriber($xpdo, $queue, $newsletterId);
        if (!$subscriber) {
            return false;
        }

        return self::render($xpdo, $newsletter, $subscriber);
    }

    /**
     * Classify why renderForQueue() would return false.
     *
     * @param object $xpdo
     * @param object $queue sxQueue-like
     * @return string
     */
    public static function renderFailureReason($xpdo, $queue)
    {
        $newsletterId = (int) self::field($queue, 'newsletter_id');
        $newsletter = $xpdo->getObject('sxNewsletter', $newsletterId);
        if (!$newsletter) {
            return self::RENDER_ERROR_NEWSLETTER_MISSING;
        }

        $subscriber = self::resolveSubscriber($xpdo, $queue, $newsletterId);
        if (!$subscriber) {
            return self::RENDER_ERROR_SUBSCRIBER_MISSING;
        }

        $templateId = (int) $newsletter->get('template');
        $template = $templateId > 0 ? $xpdo->getObject('modTemplate', $templateId) : null;
        if (!$template || !($template instanceof modTemplate)) {
            return self::RENDER_ERROR_TEMPLATE_MISSING;
        }

        $userId = (int) $subscriber->get('user_id');
        if ($userId > 0) {
            $contexts = sxNewsletterQueueUsers::loadContexts($xpdo, array($userId));
            if (in_array($userId, $contexts['loadedIds'], true) && !isset($contexts['eligible'][$userId])) {
                return self::RENDER_SKIP_RECIPIENT_INELIGIBLE;
            }
        }

        return '';
    }

    /**
     * @param object $xpdo
     * @param object $newsletter sxNewsletter
     * @param object $subscriber sxSubscriber
     * @return string|false
     */
    public static function render($xpdo, $newsletter, $subscriber)
    {
        $templateId = (int) $newsletter->get('template');
        /** @var modTemplate|null $template */
        $template = $templateId > 0 ? $xpdo->getObject('modTemplate', $templateId) : null;
        if (!$template || !($template instanceof modTemplate)) {
            return false;
        }

        $scriptProperties = array(
            'newsletter'      => $newsletter->toArray(),
            'subscriber'      => $subscriber->toArray(),
            'unsubscribe_url' => self::buildUnsubscribeUrl($xpdo, $newsletter, $subscriber),
        );

        $userId = (int) $subscriber->get('user_id');
        if ($userId > 0) {
            $contexts = sxNewsletterQueueUsers::loadContexts($xpdo, array($userId));
            if (isset($contexts['eligible'][$userId])) {
                $scriptProperties['user'] = $contexts['eligible'][$userId]['user'];
                $scriptProperties['profile'] = $contexts['eligible'][$userId]['profile'];
            } elseif (in_array($userId, $contexts['loadedIds'], true)) {
                return false;
            }
        }

        self::clearUserProfilePlaceholders($xpdo);

        $template->_cacheable = false;
        $template->_processed = false;
        $template->_output = '';

        try {
            $body = $template->process($scriptProperties);

            // Nested [[~[[++site_start]]]] becomes [[~[[57]]]] after ++ expands — invalid link tag.
            $body = self::flattenNestedResourceLinks($body, (int) $xpdo->getOption('site_start'));

            /** @var modParser|null $parser */
            $parser = sxModxCompat::getParser($xpdo);
            if ($parser && $parser instanceof modParser) {
                $maxIterations = (int) $xpdo->getOption('parser_max_iterations', null, 10);
                $parser->processElementTags('', $body, true, true, '[[', ']]', array(), $maxIterations);
            }
        } finally {
            self::clearUserProfilePlaceholders($xpdo);
        }

        return $body;
    }

    /**
     * modTemplate::process() leaves `user.*` / `profile.*` in the global placeholder store (#156).
     *
     * Guests have no user/profile properties, so without this they would see the
     * previous recipient's values. Cleanup also runs on failure so a long-running
     * flush cannot carry data into the next row.
     *
     * @param object $xpdo
     */
    protected static function clearUserProfilePlaceholders($xpdo)
    {
        if (!method_exists($xpdo, 'unsetPlaceholders')) {
            return;
        }

        $xpdo->unsetPlaceholders('user.');
        $xpdo->unsetPlaceholders('profile.');
    }

    /**
     * Absolute unsubscribe URL for email templates (avoids nested [[~[[++site_start]]]]).
     *
     * @param object $xpdo
     * @param object $newsletter
     * @param object $subscriber
     * @return string
     */
    public static function buildUnsubscribeUrl($xpdo, $newsletter, $subscriber)
    {
        $resourceId = (int) $xpdo->getOption('sendex_unsubscribe_page', null, 0);
        if ($resourceId <= 0) {
            $resourceId = (int) $xpdo->getOption('site_start');
        }
        if ($resourceId <= 0 || !method_exists($xpdo, 'makeUrl')) {
            return '';
        }

        $params = array(
            'sx_action'     => 'unsubscribe',
            'newsletter_id' => (int) $newsletter->get('id'),
            'code'          => (string) $subscriber->get('code'),
        );

        $url = $xpdo->makeUrl($resourceId, '', $params, 'full');

        return is_string($url) ? $url : '';
    }

    /**
     * Rewrite [[~[[++site_start]]…]] / residual [[~[[123]]…]] into [[~123…]].
     *
     * @param string $body
     * @param int $siteStart
     * @return string
     */
    public static function flattenNestedResourceLinks($body, $siteStart)
    {
        $siteStart = (int) $siteStart;
        if ($siteStart <= 0 || !is_string($body) || $body === '') {
            return $body;
        }

        $body = preg_replace(
            '/\[\[~\s*\[\[\+\+site_start\]\]/',
            '[[~' . $siteStart,
            $body
        );

        return preg_replace(
            '/\[\[~\s*\[\[(\d+)\]\]/',
            '[[~$1',
            $body
        );
    }

    /**
     * @param object $xpdo
     * @param object $queue sxQueue-like
     * @param int $newsletterId
     * @return sxSubscriber|null
     */
    protected static function resolveSubscriber($xpdo, $queue, $newsletterId)
    {
        $subscriberId = (int) self::field($queue, 'subscriber_id');
        if ($subscriberId > 0) {
            /** @var sxSubscriber|null $subscriber */
            $subscriber = $xpdo->getObject('sxSubscriber', $subscriberId);

            // Missing row: do not invent a guest (would resend after unsubscribe, #157).
            return $subscriber ? $subscriber : null;
        }

        // Legacy compact/guest rows store subscriber_id = 0 and only email_to.
        $email = trim((string) self::field($queue, 'email_to'));
        if ($email === '') {
            return null;
        }

        /** @var sxSubscriber $guest */
        $guest = $xpdo->newObject('sxSubscriber');
        $guest->fromArray(array(
            'newsletter_id' => $newsletterId,
            'user_id'       => 0,
            'email'         => $email,
        ), '', true, true);

        return $guest;
    }

    /**
     * True when the queue points at a subscriber_id that no longer exists (#157).
     *
     * @param object $xpdo
     * @param object $queue sxQueue-like
     * @return bool
     */
    public static function isMissingSubscriber($xpdo, $queue)
    {
        $subscriberId = (int) self::field($queue, 'subscriber_id');
        if ($subscriberId <= 0) {
            return false;
        }

        return !$xpdo->getObject('sxSubscriber', $subscriberId);
    }

    /**
     * @param object $source
     * @param string $key
     * @return mixed
     */
    protected static function field($source, $key)
    {
        if (is_object($source) && method_exists($source, 'get')) {
            return $source->get($key);
        }

        return '';
    }
}
