<?php

/**
 * Queue row → sxSubscriber link: subscriber_id is always sxSubscriber.id (#52 / #67).
 */
class sxQueueLink
{
    /**
     * Canonical value for new queue rows.
     *
     * @param object $subscriber xPDOObject / stub with get('id')
     * @return int
     */
    public static function subscriberIdFromSubscriber($subscriber)
    {
        return (int) $subscriber->get('id');
    }

    /**
     * Remap legacy queue.subscriber_id (often modUser.id) to sxSubscriber.id.
     *
     * Prefer an existing subscriber PK for the newsletter. Otherwise treat the
     * stored value as user_id. For 0 / guests, fall back to email_to.
     *
     * @param int $stored
     * @param int $newsletterId
     * @param string $emailTo
     * @param callable $findById function (int $id, int $newsletterId): ?object
     * @param callable $findByUserId function (int $userId, int $newsletterId): ?object
     * @param callable $findByEmail function (string $email, int $newsletterId): ?object
     * @return int Resolved sxSubscriber.id, or unchanged $stored when unknown (>0), or 0
     */
    public static function remapStoredSubscriberId(
        $stored,
        $newsletterId,
        $emailTo,
        $findById,
        $findByUserId,
        $findByEmail
    ) {
        $stored = (int) $stored;
        $newsletterId = (int) $newsletterId;

        if ($stored > 0) {
            $byId = call_user_func($findById, $stored, $newsletterId);
            if ($byId !== null) {
                return (int) $byId->get('id');
            }

            $byUser = call_user_func($findByUserId, $stored, $newsletterId);
            if ($byUser !== null) {
                return (int) $byUser->get('id');
            }

            return $stored;
        }

        $email = trim((string) $emailTo);
        if ($email === '') {
            return 0;
        }

        $byEmail = call_user_func($findByEmail, $email, $newsletterId);
        if ($byEmail !== null) {
            return (int) $byEmail->get('id');
        }

        return 0;
    }

    /**
     * Resolve the subscriber a queue row points at (#180).
     *
     * subscriber_id is sxSubscriber.id; legacy guest rows store 0 and only email_to.
     * A missing row returns null: do not invent a guest (would resend after unsubscribe, #157).
     *
     * @param object $xpdo
     * @param object $queue sxQueue-like
     * @param int|null $newsletterId Defaults to the queue newsletter_id
     * @return object|null sxSubscriber
     */
    public static function subscriberForQueue($xpdo, $queue, $newsletterId = null)
    {
        $subscriberId = (int) $queue->get('subscriber_id');
        if ($subscriberId > 0) {
            $subscriber = $xpdo->getObject('sxSubscriber', $subscriberId);

            return $subscriber ? $subscriber : null;
        }

        if ($newsletterId === null) {
            $newsletterId = (int) $queue->get('newsletter_id');
        }

        $email = trim((string) $queue->get('email_to'));
        if ($email === '') {
            return null;
        }

        $guest = $xpdo->newObject('sxSubscriber');
        $guest->fromArray(array(
            'newsletter_id' => (int) $newsletterId,
            'user_id'       => 0,
            'email'         => $email,
        ), '', true, true);

        return $guest;
    }
}
