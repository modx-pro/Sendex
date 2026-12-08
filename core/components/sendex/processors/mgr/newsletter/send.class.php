<?php

require_once dirname(__DIR__) . '/sendexprocessor.class.php';
require_once dirname(dirname(dirname(dirname(__FILE__))))
    . '/model/sendex/sxqueuesender.class.php';

/**
 * Queue all subscribers and send pending queue rows for one newsletter (#29).
 */
class sxNewsletterSendProcessor extends sxSendexProcessor
{
    public $objectType = 'sxNewsletter';
    public $classKey = 'sxNewsletter';
    public $permission = 'sendex_send';


    /** {inheritDoc} */
    public function process()
    {
        if ($failure = $this->failureIfNoPermission()) {
            return $failure;
        }

        $id = (int) $this->getProperty('id', $this->getProperty('newsletter_id'));
        if ($id <= 0) {
            return $this->failure($this->modx->lexicon('sendex_newsletter_err_ns'));
        }

        /** @var sxNewsletter|null $newsletter */
        if (!$newsletter = $this->modx->getObject('sxNewsletter', $id)) {
            return $this->failure($this->modx->lexicon('sendex_newsletter_err_nf'));
        }

        $options = array(
            'limit' => (int) $this->modx->getOption('sendex_queue_limit', null, 100, true),
        );
        // The mgr progress loop calls the processor repeatedly: queue once, then only send (#179).
        if ($this->getProperty('skip_queue')) {
            $options['skipQueue'] = true;
        }

        $result = $newsletter->sendToSubscribers($options);
        $data = array_merge(
            array('queued' => $result['queued']),
            sxQueueSender::summary($result)
        );
        if (!$result['success']) {
            return $this->failure($this->escapeHtml($result['message']), $data);
        }

        return $this->success($result['message'], $data);
    }
}

return 'sxNewsletterSendProcessor';
