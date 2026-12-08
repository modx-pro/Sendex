<?php

require_once dirname(__FILE__, 3) . '/model/sendex/sxprocessorinput.class.php';
require_once dirname(__FILE__, 3) . '/model/sendex/sxsendexacl.class.php';

/**
 * Base mgr processor: permission gate + shared ids parsing (#69, #170).
 */
abstract class sxSendexProcessor extends modProcessor
{
    /** @var string Sendex permission checked by failureIfNoPermission() */
    public $permission = 'sendex_manage';

    /** @var string[] Old permissions kept working until the Sendex policy is installed */
    public $legacyPermissions = array('edit_document');

    /**
     * @return array|null failure response when permission is missing
     */
    protected function failureIfNoPermission()
    {
        if ($this->permission === '' || $this->permission === null) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }
        if (!sxSendexAcl::allows($this->modx, $this->permission, $this->legacyPermissions)) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }

        return null;
    }

    /**
     * @param string $lexiconKey
     * @return array{0:int[],1:array|null}
     */
    protected function requireIds($lexiconKey)
    {
        $ids = sxProcessorInput::parseIds($this->getProperty('ids'));
        if ($ids === array()) {
            return array(array(), $this->failure($this->modx->lexicon($lexiconKey)));
        }

        return array($ids, null);
    }

    /**
     * @param mixed $value
     * @return string
     */
    protected function escapeHtml($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Failure response from plain-text lines joined with a <br/> separator.
     *
     * @param string[] $lines
     * @return array
     */
    protected function failureWithEscapedLines(array $lines)
    {
        $lines = array_map(function ($line) {
            return $this->escapeHtml($line);
        }, $lines);

        return $this->failure(implode('<br/>', $lines));
    }
}
