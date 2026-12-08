<?php

/**
 * Record returned by the PackageBuildModX stub (#171).
 */
class PackageBuildRecord
{
    /** @var string */
    public $class;

    /** @var array */
    public $data = array();

    /**
     * @param string $class
     */
    public function __construct($class)
    {
        $this->class = $class;
    }

    /**
     * @param array $data
     * @param string $key
     * @param bool $set
     * @param bool $cache
     * @return array
     */
    public function fromArray(array $data, $key = '', $set = true, $cache = true)
    {
        $this->data = array_merge($this->data, $data);

        return $this->data;
    }
}
