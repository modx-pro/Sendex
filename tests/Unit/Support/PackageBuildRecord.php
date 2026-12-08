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

    /** @var array */
    public $related = array();

    /**
     * @param string $class
     */
    public function __construct($class)
    {
        $this->class = $class;
    }

    /**
     * @param array $objects
     * @return bool
     */
    public function addMany(array $objects)
    {
        $this->related = array_merge($this->related, $objects);

        return true;
    }

    /**
     * @param string $key
     * @return mixed
     */
    public function get($key)
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : null;
    }

    /**
     * @param bool|null $cacheFlag
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        return true;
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
