<?php

/**
 * Minimal $modx stub for including _build transport data files in tests (#171).
 */
class PackageBuildModX
{
    /** @var PackageBuildRecord[] */
    public $records = array();

    /**
     * @param string $class
     * @return PackageBuildRecord
     */
    public function newObject($class)
    {
        $record = new PackageBuildRecord($class);
        $this->records[] = $record;

        return $record;
    }
}
