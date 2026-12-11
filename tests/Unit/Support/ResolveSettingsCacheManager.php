<?php

/**
 * Records cache refreshes for the settings resolver tests (#276).
 */
class ResolveSettingsCacheManager
{
    /** @var array<int,array> */
    public $refreshes = array();

    /**
     * @param array $partitions
     * @return bool
     */
    public function refresh(array $partitions)
    {
        $this->refreshes[] = $partitions;

        return true;
    }
}
