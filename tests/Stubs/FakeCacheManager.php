<?php

class FakeCacheManager
{
    /** @var array<string,mixed> */
    public $store = array();

    /** @var array<int,array{0:string,1:array}> */
    public $gets = array();

    /** @var array<int,array{0:string,1:mixed,2:int,3:array}> */
    public $sets = array();

    /** @var array<int,array{0:string,1:array}> */
    public $deletes = array();

    /**
     * @param string $key
     * @param array $options
     * @return mixed
     */
    public function get($key, $options = array())
    {
        $this->gets[] = array($key, $options);
        return array_key_exists($key, $this->store) ? $this->store[$key] : null;
    }

    /**
     * @param string $key
     * @param mixed $var
     * @param int $lifetime
     * @param array $options
     * @return bool
     */
    public function set($key, $var, $lifetime = 0, $options = array())
    {
        $this->sets[] = array($key, $var, $lifetime, $options);
        $this->store[$key] = $var;
        return true;
    }

    /**
     * @param string $key
     * @param array $options
     * @return bool
     */
    public function delete($key, $options = array())
    {
        $this->deletes[] = array($key, $options);
        unset($this->store[$key]);
        return true;
    }
}
