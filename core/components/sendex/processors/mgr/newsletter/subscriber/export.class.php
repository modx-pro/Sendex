<?php

/**
 * Export subscribers as CSV through the authenticated mgr connector.
 * Does not write files under assets/ or return a public URL.
 */

require_once dirname(__FILE__, 5) . '/model/sendex/sxsubscribercsv.class.php';
require_once dirname(__FILE__, 5) . '/model/sendex/sxsendexacl.class.php';

class sxSubscribersExportProcessor extends modObjectProcessor
{
    public $objectType = 'sxSubscriber';
    public $classKey = 'sxSubscriber';
    public $languageTopics = array('sendex');
    /** Exporting subscriber data is its own permission (#170). */
    public $permission = 'sendex_export';

    /** Rows per request; the manager asks for the next chunk until done (#184). */
    public const DEFAULT_LIMIT = 1000;
    public const MAX_LIMIT = 5000;

    /** Selected only to compute the next keyset cursor; stripped from the CSV. */
    public const CURSOR_COLUMN = '_cursor_id';


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return sxSendexAcl::allows($this->modx, $this->permission, array('edit_document'));
    }


    /**
     * @return array|string
     */
    public function process()
    {
        $newsletterId = (int) $this->getProperty('newsletter_id');
        if (!$newsletterId) {
            return $this->failure($this->modx->lexicon('sendex_newsletter_err_ns'));
        }

        $fields = sxSubscriberCsv::resolveFields(
            $this->modx->getOption('sendex_export_fields', null, 'email', true)
        );
        if (empty($fields)) {
            return $this->failure($this->modx->lexicon('sendex_subscribers_export_fields_err'));
        }

        // Keyset paging: rows may be inserted or removed between requests, so
        // an OFFSET would skip or repeat subscribers. id > last_id is stable (#241).
        $lastId = max(0, (int) $this->getProperty('last_id', 0));
        $limit = (int) $this->getProperty('limit', self::DEFAULT_LIMIT);
        if ($limit <= 0) {
            $limit = self::DEFAULT_LIMIT;
        }
        $limit = min($limit, self::MAX_LIMIT);

        $rows = $this->fetchRows($newsletterId, $fields, $limit, $lastId);
        if ($rows === null) {
            return $this->failure($this->modx->lexicon('sendex_subscribers_export_error'));
        }

        $nextId = $lastId;
        if ($rows !== array()) {
            $lastRow = end($rows);
            $nextId = (int) $lastRow[self::CURSOR_COLUMN];
            foreach ($rows as $index => $row) {
                unset($rows[$index][self::CURSOR_COLUMN]);
            }
        }

        // BOM and header belong to the first chunk only.
        $csv = $lastId === 0
            ? sxSubscriberCsv::encode($rows, $fields)
            : sxSubscriberCsv::encodeRows($rows);

        return $this->success('', array(
            'filename' => 'subscribers_' . date('Ymd-His') . '.csv',
            'csv'      => $csv,
            'last_id'  => $nextId,
            'done'     => count($rows) < $limit,
        ));
    }


    /**
     * Fetch one bounded page of subscribers after $lastId, ordered by id.
     *
     * @param int $newsletterId
     * @param string[] $fields
     * @param int $limit
     * @param int $lastId
     * @return array[]|null Null when the query cannot be executed
     */
    protected function fetchRows($newsletterId, array $fields, $limit, $lastId)
    {
        $q = $this->modx->newQuery($this->classKey);
        $q->select(sxSubscriberCsv::selectColumns($fields, $this->classKey));
        $q->select($this->classKey . '.id AS ' . self::CURSOR_COLUMN);

        if (sxSubscriberCsv::needsUserJoin($fields)) {
            $q->leftJoin('modUser', 'User', '`User`.`id`=`sxSubscriber`.`user_id`');
        }
        if (sxSubscriberCsv::needsProfileJoin($fields)) {
            $q->leftJoin(
                'modUserProfile',
                'Profile',
                'Profile.internalKey = sxSubscriber.user_id'
            );
        }

        $where = array($this->classKey . '.newsletter_id' => $newsletterId);
        if ((int) $lastId > 0) {
            $where[$this->classKey . '.id:>'] = (int) $lastId;
        }
        $q->where($where);
        $q->sortby($this->classKey . '.id', 'ASC');
        $q->limit($limit);

        if (!$q->prepare() || !is_object($q->stmt) || !$q->stmt->execute()) {
            return null;
        }

        $rows = array();
        while ($row = $q->stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }

        return $rows;
    }
}

return 'sxSubscribersExportProcessor';
