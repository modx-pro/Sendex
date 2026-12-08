<?php

require_once dirname(__FILE__, 4) . '/model/sendex/sxsendexacl.class.php';

/**
 * Update an Newsletter
 */

class sxNewsletterUpdateProcessor extends modObjectUpdateProcessor
{
    /** Max length of sxNewsletter.name (varchar(100)). */
    const NAME_MAX_LENGTH = 100;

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

        $name = $this->getProperty('name');
        if (
            is_string($name) && $name !== ''
            && (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > self::NAME_MAX_LENGTH
        ) {
            $this->addFieldError('name', $this->modx->lexicon('sendex_newsletter_err_name_long', array(
                'max' => self::NAME_MAX_LENGTH,
            )));
        }

        $template = $this->getProperty('template');
        if ($template !== null && $template !== '' && !is_numeric($template)) {
            $this->addFieldError('template', $this->modx->lexicon('sendex_newsletter_err_template_nf'));
        } elseif ((int) $template > 0 && !$this->modx->getObject('modTemplate', (int) $template)) {
            $this->addFieldError('template', $this->modx->lexicon('sendex_newsletter_err_template_nf'));
        }

        foreach (array('email_from', 'email_reply') as $field) {
            $value = $this->getProperty($field);
            if ($value === null || $value === '') {
                continue;
            }
            if (is_scalar($value)) {
                $value = trim((string) $value);
                $this->setProperty($field, $value);
            }
            if (!is_string($value) || ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false)) {
                $this->addFieldError($field, $this->modx->lexicon('sendex_newsletter_err_email_invalid', array(
                    'field' => $this->modx->lexicon('sendex_newsletter_' . $field),
                )));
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
