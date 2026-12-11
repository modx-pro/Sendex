<?php

/**
 * PDO statement stub for bulk INSERT tests (#70).
 */
class FakePdoStatement
{
    /** @var FakeModX */
    private $modx;

    /** @var FakePdoConnection */
    private $connection;

    /** @var string */
    private $sql;

    /** @var int */
    private $affectedRows = 0;

    /** @var array */
    private $lastErrorInfo = array('00000', null, null);

    /** @var int */
    private $lastSelectAttemptsId = 0;

    /**
     * @param FakeModX $modx
     * @param FakePdoConnection $connection
     * @param string $sql
     */
    public function __construct(FakeModX $modx, FakePdoConnection $connection, $sql)
    {
        $this->modx = $modx;
        $this->connection = $connection;
        $this->sql = $sql;
    }

    /**
     * @param array $values
     * @return bool
     */
    public function execute(array $values = array())
    {
        $this->connection->executeCalls++;
        $this->connection->executions[] = array(
            'sql'    => $this->sql,
            'values' => $values,
        );

        if (!$this->connection->executeResult) {
            $this->affectedRows = 0;
            return false;
        }

        if (stripos($this->sql, 'DELETE FROM') === 0) {
            if (!empty($this->connection->failDelete)) {
                $this->affectedRows = 0;
                $this->lastErrorInfo = array('HY000', null, 'Simulated delete failure');
                return false;
            }
            $this->affectedRows = $this->deleteQueueRow($values);

            return true;
        }

        if (
            stripos($this->sql, 'UPDATE ') === 0
            && strpos($this->sql, 'claimed_at') !== false
            && strpos($this->sql, 'attempts = attempts + 1') !== false
        ) {
            if (!empty($this->connection->failClaimUpdate)) {
                $this->affectedRows = 0;
                $this->lastErrorInfo = array(
                    $this->connection->claimUpdateErrorCode,
                    null,
                    $this->connection->claimUpdateErrorMessage,
                );
                return false;
            }
            $this->affectedRows = $this->claimQueueRow($values);

            return true;
        }

        if (
            stripos($this->sql, 'UPDATE ') === 0
            && strpos($this->sql, 'claimed_at = NULL') !== false
            && strpos($this->sql, 'expires_at = NULL') !== false
            && strpos($this->sql, 'expires_at = ?') === false
        ) {
            $this->affectedRows = $this->releaseClaimRow($values);

            return true;
        }

        if (
            stripos($this->sql, 'UPDATE ') === 0
            && strpos($this->sql, 'SET expires_at = NULL') !== false
            && strpos($this->sql, 'claimed_at = NULL') === false
            && strpos($this->sql, 'claimed_by = ?') !== false
        ) {
            $this->affectedRows = $this->pinClaimRowByToken($values);

            return true;
        }

        if (
            stripos($this->sql, 'UPDATE ') === 0
            && strpos($this->sql, 'claimed_at = NULL') !== false
            && strpos($this->sql, 'expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ? SECOND)') !== false
        ) {
            $this->affectedRows = $this->releaseClaimRowWithBackoff($values);

            return true;
        }

        if (
            stripos($this->sql, 'SELECT attempts FROM ') === 0
        ) {
            $this->affectedRows = 0;
            $this->lastSelectAttemptsId = isset($values[0]) ? (int) $values[0] : 0;

            return true;
        }

        if (stripos($this->sql, 'SHOW COLUMNS FROM ') === 0) {
            $this->affectedRows = count($this->connection->queueSchemaColumns);

            return true;
        }

        if (stripos($this->sql, 'ALTER TABLE ') === 0) {
            $this->applyQueueSchemaAlter();
            $this->affectedRows = 1;

            return true;
        }

        if (stripos($this->sql, 'UPDATE ') === 0) {
            // Fail loudly on unrecognized claim/release shapes instead of
            // falling through to the generic bulk-insert path, which would
            // silently mis-simulate the statement (#284).
            throw new RuntimeException('FakePdoStatement: unrecognized UPDATE shape: ' . $this->sql);
        }

        $rowCount = (int) (count($values) / 4);
        $this->affectedRows = $rowCount;
        for ($i = 0; $i < $rowCount; $i++) {
            $offset = $i * 4;
            $subscriber = new sxSubscriber($this->modx);
            $subscriber->fromArray(array(
                'id'            => count($this->modx->subscribers) + 1,
                'newsletter_id' => (int) $values[$offset],
                'user_id'       => (int) $values[$offset + 1],
                'email'         => (string) $values[$offset + 2],
                'code'          => (string) $values[$offset + 3],
            ));
            $this->modx->subscribers[] = $subscriber;
        }

        return true;
    }

    /**
     * @return int
     */
    public function rowCount()
    {
        return $this->affectedRows;
    }

    /**
     * @return array
     */
    public function errorInfo()
    {
        return $this->lastErrorInfo;
    }

    /**
     * @return array
     */
    public function fetchAll()
    {
        if (stripos($this->sql, 'SHOW COLUMNS FROM ') !== 0) {
            return array();
        }

        $rows = array();
        foreach ($this->connection->queueSchemaColumns as $field) {
            $rows[] = array('Field' => $field);
        }

        return $rows;
    }

    /**
     * @return array|false
     */
    public function fetch()
    {
        if (stripos($this->sql, 'SELECT attempts FROM ') === 0) {
            foreach ($this->modx->queues as $queue) {
                if ((int) $queue->get('id') === $this->lastSelectAttemptsId) {
                    return array('attempts' => (int) $queue->get('attempts'));
                }
            }

            return false;
        }

        return false;
    }


    /**
     * @param array $values
     * @return int
     */
    private function pinClaimRowByToken(array $values)
    {
        $id = isset($values[0]) ? (int) $values[0] : 0;
        $token = isset($values[1]) ? (string) $values[1] : '';
        if ($id <= 0) {
            return 0;
        }

        foreach ($this->modx->queues as $queue) {
            if ((int) $queue->get('id') !== $id) {
                continue;
            }
            $current = (string) $queue->get('claimed_by');
            if ($token !== '' && $current !== '' && $current !== $token) {
                return 0;
            }
            $queue->set('expires_at', null);
            $this->syncStorageRow($queue);
            return 1;
        }

        return 0;
    }
    /**
     * @return void
     */
    private function applyQueueSchemaAlter()
    {
        if (strpos($this->sql, '`claimed_at`') !== false && !in_array('claimed_at', $this->connection->queueSchemaColumns, true)) {
            $this->connection->queueSchemaColumns[] = 'claimed_at';
        }
        if (strpos($this->sql, '`claimed_by`') !== false && !in_array('claimed_by', $this->connection->queueSchemaColumns, true)) {
            $this->connection->queueSchemaColumns[] = 'claimed_by';
        }
        if (strpos($this->sql, '`attempts`') !== false && !in_array('attempts', $this->connection->queueSchemaColumns, true)) {
            $this->connection->queueSchemaColumns[] = 'attempts';
        }
        if (strpos($this->sql, '`expires_at`') !== false && !in_array('expires_at', $this->connection->queueSchemaColumns, true)) {
            $this->connection->queueSchemaColumns[] = 'expires_at';
        }
    }

    /**
     * @param array $values
     * @return int
     */
    private function deleteQueueRow(array $values)
    {
        $id = isset($values[0]) ? (int) $values[0] : 0;
        $token = (strpos($this->sql, 'claimed_by = ?') !== false && isset($values[1])) ? (string) $values[1] : '';
        if ($id <= 0) {
            return 0;
        }

        foreach ($this->modx->queues as $index => $queue) {
            if ((int) $queue->get('id') !== $id) {
                continue;
            }
            if ($token !== '') {
                $current = (string) $queue->get('claimed_by');
                if ($current !== '' && $current !== $token) {
                    return 0;
                }
            }

            unset($this->modx->queues[$index]);
            $this->modx->queues = array_values($this->modx->queues);

            return 1;
        }

        return 0;
    }

    /**
     * @param array $values
     * @return int
     */
    private function claimQueueRow(array $values)
    {
        $hasToken = strpos($this->sql, 'claimed_by = ?') !== false;
        $id = $hasToken ? (isset($values[1]) ? (int) $values[1] : 0) : (isset($values[0]) ? (int) $values[0] : 0);
        $token = $hasToken ? (isset($values[0]) ? (string) $values[0] : '') : '';
        if ($id <= 0) {
            return 0;
        }

        foreach ($this->modx->queues as $queue) {
            if ((int) $queue->get('id') !== $id) {
                continue;
            }
            $claimedAt = $queue->get('claimed_at');
            $expiresAt = $queue->get('expires_at');
            $hasClaim = $claimedAt !== null && $claimedAt !== '';
            $hasExpiry = $expiresAt !== null && $expiresAt !== '';
            $isExpired = $hasExpiry && strtotime((string) $expiresAt) < time();
            if ($hasClaim && !$isExpired) {
                return 0;
            }
            // Unclaimed row still waiting for backoff (#254).
            if (!$hasClaim && $hasExpiry && !$isExpired) {
                return 0;
            }

            $queue->set('claimed_at', date('Y-m-d H:i:s'));
            if ($hasToken) {
                $queue->set('claimed_by', $token);
            }
            $queue->set('attempts', ((int) $queue->get('attempts')) + 1);
            // Derive the lease TTL from the production SQL instead of
            // duplicating the constant here (#284).
            if (!preg_match('/INTERVAL (\d+) SECOND/', $this->sql, $matches)) {
                throw new RuntimeException('FakePdoStatement: claim SQL without INTERVAL TTL: ' . $this->sql);
            }
            $ttl = (int) $matches[1];
            $queue->set('expires_at', date('Y-m-d H:i:s', time() + $ttl));
            $this->syncStorageRow($queue);

            return 1;
        }

        return 0;
    }

    /**
     * @param array $values
     * @return int
     */
    private function releaseClaimRow(array $values)
    {
        $id = isset($values[0]) ? (int) $values[0] : 0;
        $token = (strpos($this->sql, 'claimed_by = ?') !== false && isset($values[1])) ? (string) $values[1] : '';
        if ($id <= 0) {
            return 0;
        }

        foreach ($this->modx->queues as $queue) {
            if ((int) $queue->get('id') !== $id) {
                continue;
            }
            if ($token !== '') {
                $current = (string) $queue->get('claimed_by');
                if ($current !== '' && $current !== $token) {
                    return 0;
                }
            }

            $queue->set('claimed_at', null);
            $queue->set('claimed_by', null);
            $queue->set('expires_at', null);
            $this->syncStorageRow($queue);

            return 1;
        }

        return 0;
    }

    /**
     * @param array $values
     * @return int
     */
    private function releaseClaimRowWithBackoff(array $values)
    {
        $delay = isset($values[0]) ? max(0, (int) $values[0]) : 0;
        $id = isset($values[1]) ? (int) $values[1] : 0;
        $token = (strpos($this->sql, 'claimed_by = ?') !== false && isset($values[2])) ? (string) $values[2] : '';
        if ($id <= 0) {
            return 0;
        }

        foreach ($this->modx->queues as $queue) {
            if ((int) $queue->get('id') !== $id) {
                continue;
            }
            if ($token !== '') {
                $current = (string) $queue->get('claimed_by');
                if ($current !== '' && $current !== $token) {
                    return 0;
                }
            }

            $queue->set('claimed_at', null);
            $queue->set('claimed_by', null);
            // The real SQL computes this with the database clock; PHP time is
            // close enough for the stub.
            $queue->set('expires_at', date('Y-m-d H:i:s', time() + $delay));
            $this->syncStorageRow($queue);

            return 1;
        }

        return 0;
    }

    /**
     * @param object $queue
     */
    private function syncStorageRow($queue)
    {
        if (!isset($this->modx->storageRows) || !is_array($this->modx->storageRows)) {
            return;
        }

        $id = (int) $queue->get('id');
        if ($id > 0 && isset($this->modx->storageRows[$id])) {
            $this->modx->storageRows[$id]['claimed_at'] = $queue->get('claimed_at');
            $this->modx->storageRows[$id]['expires_at'] = $queue->get('expires_at');
            $this->modx->storageRows[$id]['attempts'] = $queue->get('attempts');
        }
    }
}
