<?php

require_once dirname(__FILE__) . '/sxqueuedeliver.class.php';
require_once dirname(__FILE__) . '/sxnewslettermailer.class.php';
require_once dirname(__FILE__) . '/sxqueuebodyrenderer.class.php';
require_once dirname(__FILE__) . '/sxsendexevent.class.php';
require_once dirname(__FILE__) . '/sxmodxcompat.class.php';
require_once dirname(__FILE__) . '/sxqueueschema.class.php';
require_once dirname(__FILE__) . '/sxobjectcache.class.php';

/**
 * Single entry point for queue delivery (#65): cron and mgr processors call flush/sendOne.
 */
class sxQueueSender
{
    /** Default batch size when sendex_queue_limit is empty/non-positive (#278). */
    const DEFAULT_QUEUE_LIMIT = 100;

    /**
     * Normalize flush stats for dispatch and processors (#179).
     *
     * @param array $stats
     * @return array{sent:int,skipped:int,failed:int,remaining:int}
     */
    public static function summary(array $stats)
    {
        return array(
            'sent'      => (int) $stats['sent'],
            'skipped'   => (int) $stats['skipped'],
            'failed'    => (int) $stats['failed'],
            'remaining' => isset($stats['remaining']) ? (int) $stats['remaining'] : 0,
        );
    }

    /**
     * Batch size from the sendex_queue_limit setting, floored to the
     * default when the setting is empty/zero/negative (#278): a present
     * but empty option must not turn bounded batches into one unbounded
     * request (flush treats limit <= 0 as unlimited by design).
     *
     * @param object $xpdo modX / xPDO
     * @return int
     */
    public static function queueLimit($xpdo)
    {
        $limit = (int) $xpdo->getOption('sendex_queue_limit', null, self::DEFAULT_QUEUE_LIMIT, true);

        return $limit > 0 ? $limit : self::DEFAULT_QUEUE_LIMIT;
    }

    /**
     * Claim, send mail, requeue on failure (#55).
     *
     * @param object $queue sxQueue
     * @return true|false|string
     */
    public static function sendOne($queue)
    {
        return sxQueueDeliver::send($queue, array(__CLASS__, 'deliverMail'));
    }

    /**
     * Send a batch of queue rows.
     *
     * Options:
     * - criteria (array): xPDO where, e.g. array('id:IN' => array(1, 2))
     * - limit (int): max rows (cron)
     * - stopOnError (bool): mgr processors stop on first mail error
     * - logErrors (bool): cron-style error log for non-true results
     * - sendFn (callable): test hook; defaults to sendOne
     *
     * @param object $xpdo modX / xPDO
     * @param array $options
     * @return array{sent:int,skipped:int,failed:int,firstError:string|null,remaining:int}
     */
    public static function flush($xpdo, array $options = array())
    {
        $stopOnError = !empty($options['stopOnError']);
        $logErrors = !empty($options['logErrors']);
        $sendFn = isset($options['sendFn']) && is_callable($options['sendFn'])
            ? $options['sendFn']
            : array(__CLASS__, 'sendOne');
        $criteria = !empty($options['criteria']) && is_array($options['criteria'])
            ? $options['criteria']
            : array();
        $limit = isset($options['limit']) && (int) $options['limit'] > 0
            ? (int) $options['limit']
            : 0;

        $query = $xpdo->newQuery('sxQueue');
        $claimFields = sxQueueSchema::ensureClaimFields($xpdo);
        if ($claimFields) {
            $query->where(sxQueueClaim::claimableCondition());
        }
        if ($criteria !== array()) {
            $query->where($criteria);
        }
        $query->sortby('id', 'ASC');
        if ($limit > 0) {
            // One extra row tells us whether more work exists without a COUNT (#249).
            $query->limit($limit + 1);
        }

        $stats = array(
            'sent'       => 0,
            'skipped'    => 0,
            'failed'     => 0,
            'firstError' => null,
            'remaining'  => 0,
        );

        // Memoize newsletter/template per flush; iterate rows instead of loading all (#179).
        $processed = 0;
        $hasMore = false;
        sxObjectCache::enable();
        try {
            $queues = $xpdo->getIterator('sxQueue', $query);
            foreach ($queues as $queue) {
                if ($limit > 0 && $processed >= $limit) {
                    // The limit+1 probe row: there is more work for a next batch.
                    $hasMore = true;
                    break;
                }
                $processed++;
                try {
                    $result = call_user_func($sendFn, $queue);
                } catch (Throwable $e) {
                    // Last line of defence for custom sendFn/claim failures:
                    // one throwing row counts as a mail error and must not
                    // abort the remaining batch (#267). The default path is
                    // already converted inside sxQueueDeliver::send so the
                    // row goes through backoff/drop there. Exceptions are
                    // unexpected, unlike mail errors gated by logErrors, so
                    // they are always logged.
                    $result = 'send exception: ' . $e->getMessage();
                    if (method_exists($xpdo, 'log')) {
                        $xpdo->log(
                            self::logLevelError(),
                            '[Sendex] queue id ' . $queue->get('id') . ': ' . $result
                        );
                    }
                }
                if ($result === true) {
                    $stats['sent']++;
                    continue;
                }

                // Plugin / claim / ineligible skip: count only, never treat as failure (#161).
                // firstError is reserved for non-empty string mail errors.
                if ($result === false || !is_string($result) || $result === '') {
                    $stats['skipped']++;
                    if ($logErrors && method_exists($xpdo, 'log')) {
                        $skipMessage = method_exists($xpdo, 'lexicon')
                            ? $xpdo->lexicon('sendex_queue_send_skipped')
                            : 'sendex_queue_send_skipped';
                        $xpdo->log(
                            self::logLevelInfo(),
                            '[Sendex] queue id ' . $queue->get('id') . ': ' . $skipMessage
                        );
                    }
                    continue;
                }

                $stats['failed']++;
                if ($stats['firstError'] === null) {
                    $stats['firstError'] = $result;
                }

                if ($logErrors && method_exists($xpdo, 'log')) {
                    $xpdo->log(
                        self::logLevelError(),
                        '[Sendex] queue id ' . $queue->get('id') . ': ' . $result
                    );
                }

                if ($stopOnError) {
                    // Stopped before the limit+1 probe row, so iterator
                    // exhaustion is unproven: more claimable rows may exist
                    // even after a single processed row. Report conservative
                    // remaining (#266); if the queue is actually empty, the
                    // next batch costs one extra empty request and reports 0.
                    $hasMore = true;
                    break;
                }
            }
        } finally {
            sxObjectCache::reset();
        }

        // Boolean "more work" flag from the limit+1 probe: no COUNT over the
        // unindexed claim columns after every batch (#249). Backoff rows are
        // not claimable, so they never keep the mgr progress loop alive (#254).
        $stats['remaining'] = $hasMore ? 1 : 0;

        $newsletterId = 0;
        if (!empty($options['criteria']['newsletter_id'])) {
            $newsletterId = (int) $options['criteria']['newsletter_id'];
        }

        $flushParams = array(
            'newsletter_id' => $newsletterId,
            'stats'         => $stats,
        );
        sxSendexEvent::invoke($xpdo, 'sxOnQueueFlushComplete', $flushParams);

        return $stats;
    }

    /**
     * @param object $queue sxQueue
     * @return true|false|string true sent, false plugin skip, string mail error
     */
    public static function deliverMail($queue)
    {
        $xpdo = $queue->xpdo;

        // Orphan subscriber_id: drop without retry (unsubscribe already removed the row, #157).
        if (sxQueueBodyRenderer::isMissingSubscriber($xpdo, $queue)) {
            return false;
        }

        $message = sxNewsletterMailer::messageFromQueue($queue);
        if ($message === false) {
            $reason = sxQueueBodyRenderer::renderFailureReason($xpdo, $queue);
            if (
                $reason === sxQueueBodyRenderer::RENDER_SKIP_RECIPIENT_INELIGIBLE
                || $reason === sxQueueBodyRenderer::RENDER_ERROR_SUBSCRIBER_MISSING
            ) {
                return false;
            }
            if ($reason === sxQueueBodyRenderer::RENDER_ERROR_NEWSLETTER_MISSING) {
                return $xpdo->lexicon('sendex_newsletter_err_newsletter_missing');
            }
            if ($reason === sxQueueBodyRenderer::RENDER_ERROR_TEMPLATE_MISSING) {
                return $xpdo->lexicon('sendex_newsletter_err_template_missing');
            }

            return $xpdo->lexicon('sendex_newsletter_err_render');
        }

        $params = array(
            'queue'   => $queue,
            'message' => $message,
        );
        $before = sxSendexEvent::invoke($xpdo, 'sxOnBeforeQueueSend', $params);
        if ($before !== true) {
            return false;
        }
        if (isset($params['message']) && is_array($params['message'])) {
            $message = $params['message'];
        }

        /** @var modPHPMailer $mail */
        $mail = sxModxCompat::getMail($xpdo);
        sxNewsletterMailer::configureMailer($mail, $message);
        if (!$mail->send()) {
            $error = $mail->mailer->ErrorInfo;
            $xpdo->log(
                xPDO::LOG_LEVEL_ERROR,
                'An error occurred while trying to send the email: ' . $error
            );
            $mail->reset();

            return $error;
        }

        $mail->reset();

        $afterParams = array(
            'queue'   => $queue,
            'message' => $message,
        );
        try {
            sxSendexEvent::invoke($xpdo, 'sxOnQueueSend', $afterParams);
        } catch (Throwable $e) {
            // The mail is already sent: a throwing post-send handler must not
            // convert this delivery into a retryable failure (duplicate
            // delivery on the next flush, #306).
            $xpdo->log(
                xPDO::LOG_LEVEL_ERROR,
                '[Sendex] sxOnQueueSend handler failed after send: ' . $e->getMessage()
            );
        }

        return true;
    }

    /**
     * @return int
     */
    protected static function logLevelError()
    {
        if (class_exists('modX', false) && defined('modX::LOG_LEVEL_ERROR')) {
            return constant('modX::LOG_LEVEL_ERROR');
        }
        if (defined('xPDO::LOG_LEVEL_ERROR')) {
            return constant('xPDO::LOG_LEVEL_ERROR');
        }

        return 3;
    }

    /**
     * @return int
     */
    protected static function logLevelInfo()
    {
        if (class_exists('modX', false) && defined('modX::LOG_LEVEL_INFO')) {
            return constant('modX::LOG_LEVEL_INFO');
        }
        if (defined('xPDO::LOG_LEVEL_INFO')) {
            return constant('xPDO::LOG_LEVEL_INFO');
        }

        return 4;
    }
}
