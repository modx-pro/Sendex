<?php

/**
 * Minimal modRequest stub for static analysis of manager controllers.
 */
class modRequest
{
    /** @var modX */
    public $modx;

    /**
     * @param modX $modx
     */
    public function __construct(modX &$modx)
    {
        $this->modx = &$modx;
    }

    /**
     * @return bool
     */
    public function handleRequest()
    {
        return false;
    }

    /**
     * @return void
     */
    public function loadErrorHandler()
    {
    }
}
