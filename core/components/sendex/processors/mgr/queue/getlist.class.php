<?php

/**
 * Get a list of Queues
 */

require_once dirname(__DIR__) . '/likequery.class.php';
require_once dirname(__DIR__, 3) . '/model/sendex/sxsendexacl.class.php';

class sxQueueGetListProcessor extends modObjectGetListProcessor
{
    public $objectType = 'sxQueue';
    public $classKey = 'sxQueue';
    public $defaultSortField = 'id';
    public $defaultSortDirection = 'DESC';
    public $permission = 'sendex_view';

    /** @var bool|null memoized per request (prepareRow runs per row, #283) */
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
        $c->innerJoin('sxNewsletter', 'sxNewsletter', 'sxNewsletter.id = sxQueue.newsletter_id');
        $c->select($this->modx->getSelectColumns('sxQueue', 'sxQueue'));
        $c->select('sxNewsletter.name as newsletter');

        $like = SendexLikeQuery::prepare($this->getProperty('query', ''));
        if ($like !== null) {
            $c->leftJoin('sxSubscriber', 'sxSubscriber', 'sxSubscriber.id = sxQueue.subscriber_id');
            $c->leftJoin('modUser', 'modUser', 'modUser.id = sxSubscriber.user_id');
            $c->where(array(
                'email_to:LIKE' => $like,
                'OR:modUser.username:LIKE' => $like,
            ));
        }

        return $c;
    }


    /**
     * @param xPDOObject $object
     *
     * @return array
     */
    public function prepareRow(xPDOObject $object)
    {
        $array = $object->toArray();
        $array['actions'] = array();

        // Row actions mirror the processor gates (#283): view-only managers
        // no longer see send/remove buttons that would only fail.
        if ($this->canSend === null) {
            $this->canSend = sxSendexAcl::allows($this->modx, sxSendexAcl::SEND, array('edit_document'));
        }
        if ($this->canManage === null) {
            $this->canManage = sxSendexAcl::allows($this->modx, sxSendexAcl::MANAGE, array('edit_document'));
        }

        if ($this->canSend) {
            // Send
            $array['actions'][] = array(
                'class'  => '',
                'button' => true,
                'menu'   => true,
                'icon'   => 'send',
                'type'   => 'sendQueue',
            );
        }

        if ($this->canManage) {
            // Remove
            $array['actions'][] = array(
                'class'  => '',
                'button' => true,
                'menu'   => true,
                'icon'   => 'trash-o',
                'type'   => 'removeQueue',
            );
        }

        return $array;
    }
}

return 'sxQueueGetListProcessor';
