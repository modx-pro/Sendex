<?php

/**
 * Minimal xPDOObject stub: exists so processor prepareRow() type hints
 * resolve in unit tests without a MODX install.
 */
class xPDOObject extends xPDOSimpleObject
{
    /**
     * @param null $cacheFlag
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        return true;
    }
}
