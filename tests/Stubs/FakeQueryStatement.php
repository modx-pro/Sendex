<?php

/**
 * Statement stub for FakeQuery::prepare() (bounded export tests).
 */
class FakeQueryStatement
{
    /** @var array */
    private $rows;

    /** @var int */
    private $index = 0;

    /**
     * @param array $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
    }

    /**
     * @param array $values
     * @return bool
     */
    public function execute(array $values = array())
    {
        return true;
    }

    /**
     * @param int|null $mode
     * @return array|false
     */
    public function fetch($mode = null)
    {
        if (!isset($this->rows[$this->index])) {
            return false;
        }

        return $this->rows[$this->index++];
    }
}
