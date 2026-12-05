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

    /** @var array<int,array> */
    public $refreshes = array();

    /** @var bool */
    public $deleteResult = true;

    /** @var bool */
    public $throwOnDelete = false;

    /**
     * @param array $options
     * @return bool
     */
    public function refresh(array $options = array())
    {
        $this->refreshes[] = $options;

        return true;
    }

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
        if ($this->throwOnDelete) {
            throw new RuntimeException('Simulated cache delete failure');
        }
        if ($this->deleteResult) {
            unset($this->store[$key]);
        }
        return $this->deleteResult;
    }
}
