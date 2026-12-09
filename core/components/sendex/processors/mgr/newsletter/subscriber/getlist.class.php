<?php

/**
 * Get a list of Subscribers
 */

require_once dirname(dirname(__DIR__)) . '/likequery.class.php';
require_once dirname(__FILE__, 5) . '/model/sendex/sxsendexacl.class.php';

class sxSubscriberGetListProcessor extends modObjectGetListProcessor
{
    /** Page size used when an unprivileged caller asks for an unlimited list. */
    const DEFAULT_LIMIT = 20;

    /**
     * Largest page an unprivileged caller may request (#240).
     *
     * The manager subscriber grid pages with the MODx grid default of 20 rows,
     * so 200 leaves room for "jump to page" / larger page sizes while keeping
     * one response to a bounded slice of subscriber PII.
     */
    const MAX_LIMIT = 200;

    public $objectType = 'sxSubscriber';
    public $classKey = 'sxSubscriber';
    public $defaultSortField = 'id';
    public $defaultSortDirection = 'DESC';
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


    /**
     * limit=0 means "no limit" in MODX, which would dump every subscriber
     * (email, username, fullname) to a view-only user. Only an export user may
     * request that; everyone else gets one normal page (#170).
     *
     * Positive limits are capped as well: a view-only user could otherwise
     * ask for limit=100000 and bypass the unbounded-list mitigation (#240).
     * Export users keep the old behaviour because they may legitimately read
     * the whole list.
     *
     * @return array
     */
    public function getData()
    {
        $limit = (int) $this->getProperty('limit');
        $canExport = sxSendexAcl::allows($this->modx, sxSendexAcl::EXPORT, array('edit_document'));
        if (!$canExport) {
            if ($limit <= 0) {
                $this->setProperty('limit', self::DEFAULT_LIMIT);
            } elseif ($limit > self::MAX_LIMIT) {
                $this->setProperty('limit', self::MAX_LIMIT);
            }
        }

        return parent::getData();
    }


    /**
     * @param xPDOQuery $c
     *
     * @return xPDOQuery
     */
    public function prepareQueryBeforeCount(xPDOQuery $c)
    {
        $c->where(array('newsletter_id' => $this->getProperty('newsletter_id')));
        $c->leftJoin('modUser', 'modUser', 'sxSubscriber.user_id = modUser.id');
        $c->leftJoin('modUserProfile', 'modUserProfile', 'sxSubscriber.user_id = modUserProfile.internalKey');

        $c->select($this->modx->getSelectColumns($this->classKey, $this->classKey));
        $c->select('modUser.username, modUserProfile.fullname');

        $like = SendexLikeQuery::prepare($this->getProperty('query', ''));
        if ($like !== null) {
            $c->where(array(
                'email:LIKE' => $like,
                'OR:modUser.username:LIKE' => $like,
            ));
        }

        return $c;
    }


    /** {@inheritDoc} */
    public function prepareRow(xPDOObject $object)
    {
        $array = $object->toArray();

        if (empty($array['username'])) {
            $array['username'] = $this->modx->lexicon('sendex_subscriber_guest');
        }
        if (empty($array['fullname'])) {
            $array['fullname'] = $this->modx->lexicon('sendex_subscriber_anonymous');
        }

        $array['actions'] = array();
        // Remove
        $array['actions'][] = array(
            'class'  => '',
            'button' => true,
            'menu'   => true,
            'icon'   => 'trash-o',
            'type'   => 'removeSubscriber',
        );

        return $array;
    }
}

return 'sxSubscriberGetListProcessor';
