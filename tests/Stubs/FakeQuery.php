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
        // Evaluate where/sortby like the DB would (#284): seeded rows must
        // actually match the query instead of being pre-filtered by hand.
        // Raw SQL string criteria and OR: groups stay unevaluated (lax).
        $rows = array_values(array_filter($rows, function ($row) {
            return $this->matchesWhere($row);
        }));
        if (!empty($this->sortby)) {
            $sortby = $this->sortby;
            usort($rows, function ($a, $b) use ($sortby) {
                foreach ($sortby as $sort) {
                    $field = $this->bareField($sort[0]);
                    $direction = isset($sort[1]) ? $sort[1] : 'ASC';
                    $av = $this->rowValue($a, $field);
                    $bv = $this->rowValue($b, $field);
                    if ($av == $bv) {
                        continue;
                    }
                    $cmp = ($av < $bv) ? -1 : 1;

                    return $direction === 'DESC' ? -$cmp : $cmp;
                }

                return 0;
            });
        }
        if ($this->offset > 0) {
            $rows = array_slice($rows, $this->offset);
        }
        if ($this->limit !== null && $this->limit > 0) {
            $rows = array_slice($rows, 0, $this->limit);
        }
        // PDO returns only the selected columns; seed rows may carry extra
        // keys for where/sortby evaluation, so project like the DB (#284).
        $rows = array_map(function ($row) {
            return $this->projectRow($row);
        }, $rows);
        $this->stmt = new FakeQueryStatement($rows);

        return $this->stmt;
    }

    /**
     * Project an array row to the selected columns/aliases.
     *
     * @param mixed $row
     * @return mixed
     */
    private function projectRow($row)
    {
        if (!is_array($row) || empty($this->selects)) {
            return $row;
        }
        $expressions = array();
        foreach ($this->selects as $select) {
            foreach ((array) $select as $expression) {
                // getSelectColumns() may hand back one comma-joined string.
                foreach (explode(',', (string) $expression) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $expressions[] = $part;
                    }
                }
            }
        }

        $projected = array();
        foreach ($expressions as $expression) {
            $parts = preg_split('/\s+AS\s+/i', trim($expression));
            $field = $this->bareField(str_replace('`', '', $parts[0]));
            $alias = isset($parts[1]) ? trim(str_replace('`', '', $parts[1])) : $field;
            if (array_key_exists($field, $row)) {
                $projected[$alias] = $row[$field];
            } elseif (array_key_exists($alias, $row)) {
                $projected[$alias] = $row[$alias];
            } else {
                $projected[$alias] = null;
            }
        }

        return $projected;
    }

    /**
     * Strip a table alias prefix ("sxSubscriber.id" -> "id").
     *
     * @param string $field
     * @return string
     */
    private function bareField($field)
    {
        $field = (string) $field;
        $pos = strrpos($field, '.');

        return $pos === false ? $field : substr($field, $pos + 1);
    }

    /**
     * @param mixed $row array row or object with get()
     * @param string $field
     * @return mixed
     */
    private function rowValue($row, $field)
    {
        if (is_array($row)) {
            return isset($row[$field]) ? $row[$field] : null;
        }
        if (is_object($row) && method_exists($row, 'get')) {
            return $row->get($field);
        }

        return null;
    }

    /**
     * @param mixed $row
     * @return bool
     */
    private function matchesWhere($row)
    {
        foreach ($this->where as $key => $value) {
            if (is_int($key) || strpos((string) $key, 'OR:') === 0) {
                continue;
            }
            $operator = '=';
            $field = (string) $key;
            $colonPos = strrpos($field, ':');
            if ($colonPos !== false) {
                $operator = strtoupper(substr($field, $colonPos + 1));
                $field = substr($field, 0, $colonPos);
            }
            $actual = $this->rowValue($row, $this->bareField($field));
            if (!$this->matchesOperator($actual, $operator, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $actual
     * @param string $operator
     * @param mixed $expected
     * @return bool
     */
    private function matchesOperator($actual, $operator, $expected)
    {
        switch ($operator) {
            case '>':
                return $actual !== null && $actual > $expected;
            case '>=':
                return $actual !== null && $actual >= $expected;
            case '<':
                return $actual !== null && $actual < $expected;
            case '<=':
                return $actual !== null && $actual <= $expected;
            case '!=':
            case '<>':
                return (string) $actual !== (string) $expected;
            case 'IN':
                return in_array((string) $actual, array_map('strval', (array) $expected), true);
            case 'LIKE':
                return preg_match($this->likePattern((string) $expected), (string) $actual) === 1;
            default:
                if (is_bool($actual) || is_bool($expected)) {
                    return (int) $actual === (int) $expected;
                }

                return (string) $actual === (string) $expected;
        }
    }

    /**
     * Build an anchored regex for a SQL LIKE pattern honoring \% and \_
     * escapes (SendexLikeQuery escapes user input that way) (#284 review).
     *
     * @param string $pattern
     * @return string
     */
    private function likePattern($pattern)
    {
        $regex = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $regex .= preg_quote($pattern[$i + 1], '/');
                $i++;
            } elseif ($char === '%') {
                $regex .= '.*';
            } elseif ($char === '_') {
                $regex .= '.';
            } else {
                $regex .= preg_quote($char, '/');
            }
        }

        return '/^' . $regex . '$/i';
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
