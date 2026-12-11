<?php

require_once dirname(__FILE__, 4) . '/model/sendex/sxsendexacl.class.php';

/**
 * Update an Newsletter
 */

class sxNewsletterUpdateProcessor extends modObjectUpdateProcessor
{
    /** Max length of sxNewsletter.name (varchar(100)). */
    const NAME_MAX_LENGTH = 100;

    /** Max length of sxNewsletter email_from/email_reply (varchar(191)). */
    const EMAIL_MAX_LENGTH = 191;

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

        $name = $this->getProperty('name');
        if (!is_string($name) || trim($name) === '') {
            $this->addFieldError('name', $this->modx->lexicon('field_required'));
        } else {
            $name = trim($name);
            $this->setProperty('name', $name);
            $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
            if ($nameLength > self::NAME_MAX_LENGTH) {
                $this->addFieldError('name', $this->modx->lexicon('sendex_newsletter_err_name_long', array(
                    'max' => self::NAME_MAX_LENGTH,
                )));
            }
        }

        $template = $this->getProperty('template');
        if ($template === null || $template === '' || $template === 0 || $template === '0' || $template === false) {
            $this->addFieldError('template', $this->modx->lexicon('field_required'));
        } else {
            // Canonicalize before checking: -5 / 0.5 / "7.5" must not pass as
            // template 0/7 through a bare (int) cast (#280).
            $templateId = 0;
            if ((is_int($template) || is_string($template)) && preg_match('/^\d+$/', trim((string) $template))) {
                $templateId = (int) trim((string) $template);
            }
            if ($templateId <= 0 || !$this->modx->getObject('modTemplate', $templateId)) {
                $this->addFieldError('template', $this->modx->lexicon('sendex_newsletter_err_template_nf'));
            } else {
                $this->setProperty('template', $templateId);
            }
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
            $valueLength = is_string($value)
                ? (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value))
                : 0;
            if (
                !is_string($value)
                || $valueLength > self::EMAIL_MAX_LENGTH
                || ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false)
            ) {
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
