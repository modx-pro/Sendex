<?php

require_once dirname(__FILE__, 4) . '/model/sendex/sxsendexacl.class.php';

/**
 * Get an Newsletter
 */

class sxNewsletterGetProcessor extends modObjectGetProcessor
{
    public $objectType = 'sxNewsletter';
    public $classKey = 'sxNewsletter';
    public $languageTopics = array('sendex:default');
    public $permission = 'sendex_view';

    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return sxSendexAcl::allows(
            $this->modx,
            $this->permission,
            array('view_sendex', 'view_document')
        );
    }
}

return 'sxNewsletterGetProcessor';
