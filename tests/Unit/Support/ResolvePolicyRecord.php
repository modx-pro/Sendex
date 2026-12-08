<?php

/**
 * xPDO record stub for the Sendex policy resolver (#170).
 */
class ResolvePolicyRecord
{
    /** @var array<string,mixed> */
    public $fields;

    /** @var int */
    public $saves = 0;

    /** @var bool */
    public $saveResult = true;

    /**
     * @param array<string,mixed> $fields
     */
    public function __construct(array $fields = array())
    {
        $this->fields = $fields;
    }

    /**
     * @param string $key
     * @return mixed
     */
    public function get($key)
    {
        return array_key_exists($key, $this->fields) ? $this->fields[$key] : null;
    }

    /**
     * @param string $key
     * @param mixed $value
     * @return bool
     */
    public function set($key, $value)
    {
        $this->fields[$key] = $value;

        return true;
    }

    /**
     * @param array $array
     * @param string $keyPrefix
     * @param bool $setPrimaryKeys
     * @param bool $rawValues
     * @return bool
     */
    public function fromArray($array, $keyPrefix = '', $setPrimaryKeys = false, $rawValues = false)
    {
        foreach ($array as $key => $value) {
            $this->fields[$key] = $value;
        }

        return true;
    }

    /**
     * @param bool|null $cacheFlag
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        $this->saves++;

        return $this->saveResult;
    }
}
