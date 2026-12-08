<?php

require_once dirname(__DIR__) . '/sendexprocessor.class.php';
require_once dirname(dirname(dirname(dirname(__FILE__))))
    . '/model/sendex/sxqueuesender.class.php';

/**
 * Send all queue rows (mgr).
 */
class sxQueueSendAllProcessor extends sxSendexProcessor
{
    public $objectType = 'sxQueue';
    public $classKey = 'sxQueue';
    public $permission = 'sendex_send';


    /** {inheritDoc} */
    public function process()
    {
        if ($failure = $this->failureIfNoPermission()) {
            return $failure;
        }

        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'limit'       => (int) $this->modx->getOption('sendex_queue_limit', null, 100, true),
        ));
        $data = sxQueueSender::summary($stats);

        if ($stats['firstError'] !== null) {
            return $this->failure($this->escapeHtml($stats['firstError']), $data);
        }

        $message = $this->modx->lexicon('sendex_queue_send_success', array(
            'sent'    => $stats['sent'],
            'skipped' => $stats['skipped'],
        ));

        return $this->success($this->escapeHtml($message), $data);
    }
}

return 'sxQueueSendAllProcessor';
