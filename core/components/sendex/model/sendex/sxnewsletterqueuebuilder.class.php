<?php

require_once dirname(__FILE__) . '/sxqueuelink.class.php';
require_once dirname(__FILE__) . '/sxnewslettermailer.class.php';
require_once dirname(__FILE__) . '/sxnewsletterqueueusers.class.php';
require_once dirname(__FILE__) . '/sxsendexevent.class.php';

/**
 * Build queue rows from newsletter subscribers.
 *
 * Post-#62 home of `sxNewsletter::addQueues` (issue #64 also named this path).
 * Send path: `sxQueue::send()` → `sxQueueSender` → compact body via `sxQueueBodyRenderer`.
 *
 * Compact mode (#64): new rows store empty `email_body` (no extra DB column); headers
 * and recipient are snapshotted; HTML is rendered at send time.
 *
 * Batched mode (#179): subscribers are streamed in chunks; each chunk preloads user
 * contexts and existing queue rows once, then inserts inside a transaction.
 */
class sxNewsletterQueueBuilder
{
    /** Rows per context / dedupe / insert batch (#179). */
    const BATCH_SIZE = 500;

    /** @var sxNewsletter */
    protected $newsletter;

    /**
     * @param sxNewsletter $newsletter
     */
    public function __construct(sxNewsletter $newsletter)
    {
        $this->newsletter = $newsletter;
    }

    /**
     * @return int|string Number of queue rows created, or lexicon error key/message
     */
    public function addQueues()
    {
        $newsletter = $this->newsletter;
        $xpdo = $newsletter->xpdo;
        $newsletterId = (int) $newsletter->id;

        if ($tmp = $newsletter->get('template')) {
            /** @var modTemplate $template */
            $template = $xpdo->getObject('modTemplate', $tmp);
        }
        if (empty($template) || !($template instanceof modTemplate)) {
            return $xpdo->lexicon('sendex_newsletter_err_no_template');
        }

        if ((int) $xpdo->getCount('sxSubscriber', array('newsletter_id' => $newsletterId)) <= 0) {
            return $xpdo->lexicon('sendex_newsletter_err_no_subscribers');
        }

        $eventParams = array(
            'newsletter'  => $newsletter,
            'subscribers' => array(),
        );
        // Keep the 2.x event contract when a plugin listens: it sees (and may
        // mutate) the full list. Without listeners the list is streamed (#179).
        $fullList = $this->hasEventListeners($xpdo, 'sxOnBeforeAddQueues');
        if ($fullList) {
            $eventParams['subscribers'] = $newsletter->getMany('Subscribers');
        }
        $beforeEvent = sxSendexEvent::invoke($xpdo, 'sxOnBeforeAddQueues', $eventParams);
        if ($beforeEvent !== true) {
            return $beforeEvent;
        }

        $subject = !empty($newsletter->email_subject) ? $newsletter->email_subject : 'No subject';
        $headers = sxNewsletterMailer::resolveHeaders($newsletter, $xpdo);
        $created = 0;

        if ($fullList && is_array($eventParams['subscribers'])) {
            foreach (array_chunk($eventParams['subscribers'], self::BATCH_SIZE) as $batch) {
                $created += $this->addQueueBatch($batch, $newsletterId, $subject, $headers);
            }
        } else {
            $query = $xpdo->newQuery('sxSubscriber', array('newsletter_id' => $newsletterId));
            $query->sortby('id', 'ASC');
            $batch = array();
            foreach ($xpdo->getIterator('sxSubscriber', $query) as $subscriber) {
                $batch[] = $subscriber;
                if (count($batch) >= self::BATCH_SIZE) {
                    $created += $this->addQueueBatch($batch, $newsletterId, $subject, $headers);
                    $batch = array();
                }
            }
            if ($batch) {
                $created += $this->addQueueBatch($batch, $newsletterId, $subject, $headers);
            }
        }

        if ($created <= 0) {
            return $xpdo->lexicon('sendex_newsletter_err_no_queues');
        }

        $afterParams = array(
            'newsletter' => $newsletter,
            'created'    => $created,
        );
        sxSendexEvent::invoke($xpdo, 'sxOnAddQueues', $afterParams);

        return $created;
    }

    /**
     * Insert one batch, preloading contexts and duplicates once (#179).
     *
     * @param object[] $subscribers
     * @param int $newsletterId
     * @param string $subject
     * @param array $headers
     * @return int
     */
    protected function addQueueBatch(array $subscribers, $newsletterId, $subject, array $headers)
    {
        $xpdo = $this->newsletter->xpdo;

        $userIds = array();
        $subscriberIds = array();
        $guestEmails = array();
        foreach ($subscribers as $subscriber) {
            $userId = (int) $subscriber->get('user_id');
            if ($userId > 0) {
                $userIds[] = $userId;
            }
            $subscriberId = sxQueueLink::subscriberIdFromSubscriber($subscriber);
            if ($subscriberId > 0) {
                $subscriberIds[] = $subscriberId;
            } else {
                $guestEmails[] = (string) $subscriber->get('email');
            }
        }

        $userContexts = sxNewsletterQueueUsers::loadContexts($xpdo, $userIds);
        $existing = $this->existingQueueKeys($newsletterId, $subscriberIds, $guestEmails);

        $transaction = method_exists($xpdo, 'beginTransaction') && $xpdo->beginTransaction();
        $created = 0;
        try {
            /** @var sxSubscriber $subscriber */
            foreach ($subscribers as $subscriber) {
                $userId = (int) $subscriber->get('user_id');
                if (
                    $userId > 0
                    && in_array($userId, $userContexts['loadedIds'], true)
                    && !isset($userContexts['eligible'][$userId])
                ) {
                    continue;
                }

                $subscriberId = sxQueueLink::subscriberIdFromSubscriber($subscriber);
                $email = (string) $subscriber->get('email');
                $key = $subscriberId > 0
                    ? 'id:' . $subscriberId
                    : 'email:' . strtolower(trim($email));
                if (isset($existing[$key])) {
                    continue;
                }

                /** @var sxQueue $queue */
                $queue = $xpdo->newObject('sxQueue');
                $queue->fromArray(array(
                    'subscriber_id'   => $subscriberId,
                    'newsletter_id'   => $newsletterId,
                    'email_to'        => $email,
                    'email_subject'   => $subject,
                    'email_body'      => '',
                    'email_from'      => $headers['email_from'],
                    'email_from_name' => $headers['email_from_name'],
                    'email_reply'     => $headers['email_reply'],
                ));
                // Duplicates were preloaded for the whole batch above.
                $queue->skipDuplicateCheck = true;
                try {
                    $saved = $queue->save();
                } catch (Throwable $e) {
                    // Concurrent addQueues won the preload/insert race: the unique
                    // hash index rejected this row — "already queued", not batch failure (#277).
                    if (!self::isDuplicateKeyError($e)) {
                        throw $e;
                    }
                    $existing[$key] = true;
                    continue;
                }
                if ($saved && !$queue->isNew()) {
                    $created++;
                    $existing[$key] = true;
                } elseif (!$saved && $this->rowAlreadyQueued($newsletterId, $subscriberId, $email)) {
                    // Silent-mode duplicate: winner row exists — mark key, stop retries (#277).
                    $existing[$key] = true;
                }
            }

            if ($transaction) {
                $xpdo->commit();
            }
        } catch (Throwable $e) {
            if ($transaction) {
                $xpdo->rollBack();
            }
            throw $e;
        }

        return $created;
    }

    /** Unique-index duplicate (MySQL 1062 / SQLSTATE 23000), possibly wrapped by xPDO/PDO. */
    protected static function isDuplicateKeyError($e)
    {
        for ($current = $e; $current; $current = $current->getPrevious()) {
            // Both signals required: 23000 alone also covers unrelated integrity violations.
            $isDuplicateCode = (string) $current->getCode() === '23000';
            if ($isDuplicateCode && stripos($current->getMessage(), 'duplicate entry') !== false) {
                return true;
            }
        }

        return false;
    }

    /** Pending row covers this recipient? Silent save-failure path only (#277). */
    protected function rowAlreadyQueued($newsletterId, $subscriberId, $email)
    {
        if ((int) $subscriberId > 0) {
            $keys = $this->existingQueueKeys($newsletterId, array((int) $subscriberId), array());

            return isset($keys['id:' . (int) $subscriberId]);
        }
        $keys = $this->existingQueueKeys($newsletterId, array(), array((string) $email));

        return isset($keys['email:' . strtolower(trim((string) $email))]);
    }

    /**
     * @param int $newsletterId
     * @param int[] $subscriberIds
     * @param string[] $guestEmails
     * @return array<string,bool> "id:<pk>" / "email:<lowercase>"
     */
    protected function existingQueueKeys($newsletterId, array $subscriberIds, array $guestEmails)
    {
        $xpdo = $this->newsletter->xpdo;
        $keys = array();

        $subscriberIds = array_values(array_unique(array_filter(array_map('intval', $subscriberIds))));
        if ($subscriberIds) {
            $rows = $xpdo->getCollection('sxQueue', array(
                'newsletter_id' => (int) $newsletterId,
                'subscriber_id:IN' => $subscriberIds,
            ));
            foreach ($rows as $queue) {
                $keys['id:' . (int) $queue->get('subscriber_id')] = true;
            }
        }

        $guestEmails = array_values(array_unique(array_filter(array_map('trim', $guestEmails), 'strlen')));
        if ($guestEmails) {
            $rows = $xpdo->getCollection('sxQueue', array(
                'newsletter_id' => (int) $newsletterId,
                'subscriber_id' => 0,
                'email_to:IN'   => $guestEmails,
            ));
            foreach ($rows as $queue) {
                $keys['email:' . strtolower((string) $queue->get('email_to'))] = true;
            }
        }

        return $keys;
    }

    /**
     * @param object $xpdo
     * @param string $eventName
     * @return bool
     */
    protected function hasEventListeners($xpdo, $eventName)
    {
        if (!method_exists($xpdo, 'getEvent')) {
            // Unknown platform: keep the full-list event contract.
            return true;
        }

        $event = $xpdo->getEvent($eventName);
        if (!$event) {
            return false;
        }
        if (!method_exists($event, 'getMany')) {
            return true;
        }

        $plugins = $event->getMany('PluginEvents');

        return is_array($plugins) && count($plugins) > 0;
    }
}
