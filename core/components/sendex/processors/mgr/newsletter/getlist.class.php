<?php

require_once dirname(__FILE__, 4) . '/model/sendex/sxnewsletterlistquery.class.php';
require_once dirname(__FILE__, 4) . '/model/sendex/sxsendexacl.class.php';

/**
 * Get a list of Newsletters
 */
class sxNewsletterGetListProcessor extends modObjectGetListProcessor
{
    public $objectType = 'sxNewsletter';
    public $classKey = 'sxNewsletter';
    public $defaultSortField = 'id';
    public $defaultSortDirection = 'DESC';
    public $permission = 'sendex_view';

    /** @var bool|null memoized per request (prepareRow runs per row, #283 review) */
    private $canManage;

    /** @var bool|null */
    private $canSend;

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

    /**
     * @param xPDOQuery $c
     *
     * @return xPDOQuery
     */
    public function prepareQueryBeforeCount(xPDOQuery $c)
    {
        return sxNewsletterListQuery::applyFilters($c, array(
            'query' => $this->getProperty('query'),
            'combo' => $this->getProperty('combo'),
        ));
    }

    /**
     * @param xPDOObject $object
     *
     * @return array
     */
    public function prepareRow(xPDOObject $object)
    {
        $array = sxNewsletterListQuery::enrichRow($this->modx, $object->toArray());
        $array['actions'] = array();

        // Row actions mirror the processor gates (#283): view-only managers
        // no longer see edit/send/remove buttons that would only fail.
        if ($this->canManage === null) {
            $this->canManage = sxSendexAcl::allows($this->modx, sxSendexAcl::MANAGE, array('edit_document'));
        }
        if ($this->canSend === null) {
            $this->canSend = sxSendexAcl::allows($this->modx, sxSendexAcl::SEND, array('edit_document'));
        }
        $canManage = $this->canManage;
        $canSend = $this->canSend;

        if ($canManage) {
            // Update
            $array['actions'][] = array(
                'class'  => '',
                'button' => true,
                'menu'   => true,
                'icon'   => 'edit',
                'type'   => 'updateNewsletter',
            );
            // Disable
            if (empty($array['active'])) {
                $array['actions'][] = array(
                    'class'  => '',
                    'button' => true,
                    'menu'   => true,
                    'icon'   => 'check-circle-o',
                    'type'   => 'enableNewsletter',
                );
            } else {
                // Enable
                $array['actions'][] = array(
                    'class'  => '',
                    'button' => true,
                    'menu'   => true,
                    'icon'   => 'power-off',
                    'type'   => 'disableNewsletter',
                );
            }
        }
        // Send to all subscribers (#29)
        if ($canSend) {
            $array['actions'][] = array(
                'class'  => '',
                'button' => true,
                'menu'   => true,
                'icon'   => 'send',
                'type'   => 'sendNewsletter',
            );
        }
        // Remove
        if ($canManage) {
            $array['actions'][] = array(
                'class'  => '',
                'button' => true,
                'menu'   => true,
                'icon'   => 'trash-o',
                'type'   => 'removeNewsletter',
            );
        }

        return $array;
    }
}

return 'sxNewsletterGetListProcessor';
