<?php

require_once dirname(__DIR__, 2) . '/sendexprocessor.class.php';
require_once dirname(__DIR__, 4) . '/model/sendex/sxnewslettersubscriberimport.class.php';
require_once dirname(__DIR__, 4) . '/model/sendex/sxnewsletterbulksubscribe.class.php';

/**
 * Import subscribers from a free-form list of email addresses (bulk; #import).
 */
class sxSubscriberImportProcessor extends sxSendexProcessor
{
    public $classKey = 'sxNewsletter';
    public $languageTopics = array('sendex');
    public $permission = 'sendex_manage';

    /**
     * Legacy ACL parity with export/getlist (#170).
     *
     * @return bool
     */
    public function checkPermissions()
    {
        return sxSendexAcl::allows($this->modx, $this->permission, $this->legacyPermissions);
    }

    /**
     * @return array|string
     */
    public function process()
    {
        if ($failure = $this->failureIfNoPermission()) {
            return $failure;
        }

        $newsletterId = (int) $this->getProperty('newsletter_id');
        $emails = (string) $this->getProperty('emails');

        if (!$newsletterId) {
            return $this->failure($this->modx->lexicon('sendex_newsletter_err_ns'));
        }
        if (trim($emails) === '') {
            return $this->failure($this->modx->lexicon('sendex_subscribers_import_empty'));
        }

        /** @var sxNewsletter $newsletter */
        $newsletter = $this->modx->getObject('sxNewsletter', $newsletterId);
        if (!$newsletter) {
            return $this->failure($this->modx->lexicon('sendex_newsletter_err_nf'));
        }

        $members = sxNewsletterSubscriberImport::parseEmails($emails, $this->modx);
        if ($members === array()) {
            return $this->failure($this->modx->lexicon('sendex_subscribers_import_empty'));
        }

        $result = sxNewsletterBulkSubscribe::subscribeMembers($newsletter, $members);

        if ($result['errors'] !== array()) {
            return $this->failureWithEscapedLines($result['errors']);
        }

        $added = (int) $result['added'];

        return $this->success($this->modx->lexicon('sendex_subscribers_import_done', array('count' => $added)));
    }
}

return 'sxSubscriberImportProcessor';
