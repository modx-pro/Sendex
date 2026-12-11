<?php

/**
 * Minimal xPDOQuery stub so processor query type hints resolve under
 * PHPStan/PHPUnit without a MODX install (#285). Chainable methods return
 * $this like the real query builder.
 */
class xPDOQuery
{
    /**
     * @param mixed $criteria
     * @return self
     */
    public function where($criteria)
    {
        return $this;
    }

    /**
     * @param string $class
     * @param string $alias
     * @param mixed $on
     * @return self
     */
    public function innerJoin($class, $alias = '', $on = null)
    {
        return $this;
    }

    /**
     * @param string $class
     * @param string $alias
     * @param mixed $on
     * @return self
     */
    public function leftJoin($class, $alias = '', $on = null)
    {
        return $this;
    }

    /**
     * @param mixed $columns
     * @return self
     */
    public function select($columns)
    {
        return $this;
    }

    /**
     * @param string $expression
     * @return self
     */
    public function groupby($expression)
    {
        return $this;
    }

    /**
     * @param string $field
     * @param string $direction
     * @return self
     */
    public function sortby($field, $direction = 'ASC')
    {
        return $this;
    }

    /**
     * @param int $limit
     * @param int $offset
     * @return self
     */
    public function limit($limit, $offset = 0)
    {
        return $this;
    }
}
