<?php

class sxQueue extends xPDOSimpleObject
{
    /** @var bool */
    public $saveResult = true;

    /** @var bool */
    public $removeResult = true;

    /**
     * @param null $cacheFlag
     *
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        if (!$this->saveResult) {
            return false;
        }
        if ($this->xpdo instanceof FakeModX && !empty($this->xpdo->queueSaveFail)) {
            return false;
        }
        if (
            $this->xpdo instanceof FakeModX
            && !empty($this->xpdo->queueSaveDuplicateForEmail)
            && (string) $this->get('email_to') === (string) $this->xpdo->queueSaveDuplicateForEmail
        ) {
            if (!empty($this->xpdo->queueSaveDuplicateSilent)) {
                // ERRMODE_SILENT shape: xPDO logs and save() returns false,
                // while the concurrent winner's row is already persisted.
                $winner = clone $this;
                $winner->set('id', 999);
                $this->xpdo->queues[] = $winner;

                return false;
            }
            throw new RuntimeException(
                "Duplicate entry '" . $this->get('email_to') . "' for key 'hash'",
                23000
            );
        }

        if ($this->xpdo instanceof FakeModX) {
            if (!$this->get('id')) {
                $max = 0;
                foreach ($this->xpdo->queues as $queue) {
                    $max = max($max, (int) $queue->get('id'));
                }
                $this->set('id', $max + 1);
            }
            $found = false;
            foreach ($this->xpdo->queues as $index => $queue) {
                if ((int) $queue->get('id') === (int) $this->get('id')) {
                    $this->xpdo->queues[$index] = $this;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $this->xpdo->queues[] = $this;
            }
        }

        return true;
    }

    /**
     * @param array $ancestors
     *
     * @return bool
     */
    public function remove(array $ancestors = array())
    {
        if (!$this->removeResult) {
            return false;
        }

        if ($this->xpdo instanceof FakeModX) {
            foreach ($this->xpdo->queues as $index => $queue) {
                if ($queue === $this || (int) $queue->get('id') === (int) $this->get('id')) {
                    unset($this->xpdo->queues[$index]);
                    $this->xpdo->queues = array_values($this->xpdo->queues);
                    break;
                }
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    public function isNew(): bool
    {
        return !$this->get('id');
    }

    /**
     * @return true|false|string
     */
    public function send()
    {
        return sxQueueSender::sendOne($this);
    }
}
