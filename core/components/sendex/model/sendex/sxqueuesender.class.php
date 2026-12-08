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

        $query = $xpdo->newQuery('sxQueue');
        $claimFields = sxQueueSchema::ensureClaimFields($xpdo);
        if ($claimFields) {
            $query->where('(claimed_at IS NULL OR (expires_at IS NOT NULL AND expires_at < NOW()))');
        }
        if ($criteria !== array()) {
            $query->where($criteria);
        }
        $query->sortby('id', 'ASC');
        if (isset($options['limit']) && (int) $options['limit'] > 0) {
            $query->limit((int) $options['limit']);
        }

        $stats = array(
            'sent'       => 0,
            'skipped'    => 0,
            'failed'     => 0,
            'firstError' => null,
            'remaining'  => 0,
        );

        // Memoize newsletter/template per flush; iterate rows instead of loading all (#179).
        sxObjectCache::enable();
        try {
            $queues = $xpdo->getIterator('sxQueue', $query);
            foreach ($queues as $queue) {
                $result = call_user_func($sendFn, $queue);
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
                    break;
                }
            }
        } finally {
            sxObjectCache::reset();
        }

        // Count only rows a next batch could actually pick: claimed/backoff rows
        // would otherwise keep the mgr progress loop alive forever (#179).
        $remainingQuery = $xpdo->newQuery('sxQueue');
        if ($claimFields) {
            $remainingQuery->where('(claimed_at IS NULL OR (expires_at IS NOT NULL AND expires_at < NOW()))');
        }
        if ($criteria !== array()) {
            $remainingQuery->where($criteria);
        }
        $stats['remaining'] = (int) $xpdo->getCount('sxQueue', $remainingQuery);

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
        sxSendexEvent::invoke($xpdo, 'sxOnQueueSend', $afterParams);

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
