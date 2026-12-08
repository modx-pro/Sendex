<?php

require_once dirname(__FILE__, 4) . '/model/sendex/sxsendexacl.class.php';

/**
 * Update an Newsletter
 */

class sxNewsletterUpdateProcessor extends modObjectUpdateProcessor
{
    public $objectType = 'sxNewsletter';
    public $classKey = 'sxNewsletter';
    public $languageTopics = array('sendex');
    public $permission = 'sendex_manage';


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return sxSendexAcl::allows($this->modx, $this->permission, array('edit_document'));
    }


    /**
     * @return bool
     */
    public function beforeSet()
    {

        $required = array(
        'name',
        'template',
        );
        foreach ($required as $tmp) {
            if (!$this->getProperty($tmp)) {
                $this->addFieldError($tmp, $this->modx->lexicon('field_required'));
            }
        }

        $unique = array('name');
        foreach ($unique as $tmp) {
            if (
                $this->modx->getCount($this->classKey, array(
                'name'  => $this->getProperty($tmp),
                'id:!=' => $this->getProperty('id'),
                ))
            ) {
                $this->addFieldError($tmp, $this->modx->lexicon('sendex_newsletter_err_ae'));
            }
        }

        if (array_key_exists('active', $this->getProperties())) {
            $active = $this->getProperty('active');
            $this->setProperty('active', !empty($active) && $active !== 'false' && $active !== '0');
        }

        return !$this->hasErrors();
    }
}

return 'sxNewsletterUpdateProcessor';
