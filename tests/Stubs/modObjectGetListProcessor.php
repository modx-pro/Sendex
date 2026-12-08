<?php

/**
 * Minimal modObjectGetListProcessor stub: exposes the limit the processor
 * would send to the query (#170).
 */
class modObjectGetListProcessor extends modProcessor
{
    /** @var string */
    public $classKey;

    /** @var string */
    public $permission;

    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return true;
    }

    /**
     * @return array
     */
    public function getData()
    {
        return array(
            'limit' => (int) $this->getProperty('limit'),
            'start' => (int) $this->getProperty('start'),
        );
    }
}
