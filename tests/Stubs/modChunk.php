<?php

class modChunk extends xPDOSimpleObject
{
    /** @var bool */
    public $saved = false;

    /** @var bool */
    public $saveResult = true;

    /**
     * @param bool|null $cacheFlag
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        $this->saved = true;

        return $this->saveResult;
    }
}
