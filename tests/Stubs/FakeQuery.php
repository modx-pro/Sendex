<?php

class FakeQuery
{
    /** @var string */
    public $class;

    /** @var array */
    public $where = array();

    /** @var int|null */
    public $limit;

    /** @var int */
    public $offset = 0;

    /** @var array Rows returned by prepare() for bounded export tests. */
    public $rows = array();

    /** @var FakeQueryStatement|null */
    public $stmt;

    /** @var array<int,array{0:string,1:string,2?:string}> */
    public $joins = array();

    /** @var array<int,string|array> */
    public $selects = array();

    /** @var string|null */
    public $groupby;

    /** @var array<int,array{0:string,1:string}> */
    public $sortby = array();

    /**
     * @param string $class
     * @param array|null $criteria
     */
    public function __construct($class, $criteria = null)
    {
        $this->class = $class;
        if (is_array($criteria)) {
            $this->where = $criteria;
        }
    }

    /**
     * @param int $limit
     * @param int $offset
     *
     * @return self
     */
    public function limit($limit, $offset = 0)
    {
        $this->limit = (int) $limit;
        $this->offset = (int) $offset;

        return $this;
    }

    /**
     * @return FakeQueryStatement
     */
    public function prepare()
    {
        $rows = $this->rows;
        if ($this->offset > 0) {
            $rows = array_slice($rows, $this->offset);
        }
        if ($this->limit !== null && $this->limit > 0) {
            $rows = array_slice($rows, 0, $this->limit);
        }
        $this->stmt = new FakeQueryStatement($rows);

        return $this->stmt;
    }

    /**
     * @param array|string $criteria
     *
     * @return self
     */
    public function where($criteria)
    {
        if (is_string($criteria)) {
            $this->where[] = $criteria;

            return $this;
        }

        foreach ($criteria as $key => $value) {
            if (is_int($key)) {
                $this->where[] = $value;
                continue;
            }
            $this->where[$key] = $value;
        }

        return $this;
    }

    /**
     * @param string $class
     * @param string $alias
     * @param string $on
     *
     * @return self
     */
    public function leftJoin($class, $alias, $on = '')
    {
        $this->joins[] = array($class, $alias, $on);

        return $this;
    }

    /**
     * @param mixed $columns
     *
     * @return self
     */
    public function select($columns)
    {
        $this->selects[] = $columns;

        return $this;
    }

    /**
     * @param string $expression
     *
     * @return self
     */
    public function groupby($expression)
    {
        $this->groupby = $expression;

        return $this;
    }

    /**
     * @param string $field
     * @param string $direction
     *
     * @return self
     */
    public function sortby($field, $direction = 'ASC')
    {
        $this->sortby[] = array((string) $field, strtoupper((string) $direction));

        return $this;
    }
}
