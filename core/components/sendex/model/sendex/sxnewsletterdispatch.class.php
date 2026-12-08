<?php

require_once dirname(__FILE__) . '/sxqueuesender.class.php';

/**
 * Queue + send workflow for a newsletter (#29).
 */
class sxNewsletterDispatch
{
    /**
     * Add queue rows for subscribers, then flush pending rows for this newsletter.
     *
     * When addQueues creates nothing but queue rows already exist (re-send), flush still runs.
     * Options: limit (batch size, #179), skipQueue (send already queued rows only), sendFn (tests).
     *
     * @param sxNewsletter $newsletter
     * @param array $options Optional sxQueueSender::flush options (e.g. sendFn for tests)
     * @return array{success:bool,message:string,queued:int,sent:int,skipped:int,failed:int,remaining:int}
     */
    public static function queueAndSend(sxNewsletter $newsletter, array $options = array())
    {
        $xpdo = $newsletter->xpdo;
        $newsletterId = (int) $newsletter->get('id');
        $queued = 0;

        if (empty($options['skipQueue'])) {
            $addResult = $newsletter->addQueues();
            if (is_int($addResult)) {
                $queued = $addResult;
            } elseif ((int) $xpdo->getCount('sxQueue', array('newsletter_id' => $newsletterId)) <= 0) {
                return self::failure($addResult, $queued);
            }
        }

        $flushOptions = array(
            'criteria'    => array('newsletter_id' => $newsletterId),
            'stopOnError' => true,
        );
        if (!empty($options['limit'])) {
            $flushOptions['limit'] = (int) $options['limit'];
        }
        if (isset($options['sendFn']) && is_callable($options['sendFn'])) {
            $flushOptions['sendFn'] = $options['sendFn'];
        }

        $stats = sxQueueSender::flush($xpdo, $flushOptions);
        if ($stats['firstError'] !== null) {
            return self::failure($stats['firstError'], $queued, $stats);
        }

        $summary = sxQueueSender::summary($stats);
        return array(
            'success'  => true,
            'message'  => $xpdo->lexicon('sendex_newsletter_send_success', array(
                'queued'  => $queued,
                'sent'    => $summary['sent'],
                'skipped' => $summary['skipped'],
            )),
            'queued'    => $queued,
            'sent'      => $summary['sent'],
            'skipped'   => $summary['skipped'],
            'failed'    => $summary['failed'],
            'remaining' => $summary['remaining'],
        );
    }

    /**
     * @param string $message
     * @param int $queued
     * @param array|null $stats
     * @return array{success:bool,message:string,queued:int,sent:int,skipped:int,failed:int,remaining:int}
     */
    protected static function failure($message, $queued = 0, ?array $stats = null)
    {
        if ($stats === null) {
            $stats = array('sent' => 0, 'skipped' => 0, 'failed' => 0);
        }
        $summary = sxQueueSender::summary($stats);

        return array(
            'success'   => false,
            'message'   => $message,
            'queued'    => $queued,
            'sent'      => $summary['sent'],
            'skipped'   => $summary['skipped'],
            'failed'    => $summary['failed'],
            'remaining' => $summary['remaining'],
        );
    }
}
