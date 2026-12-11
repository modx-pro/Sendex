<?php

require_once __DIR__ . '/ResolvePolicyRecord.php';
require_once __DIR__ . '/ResolveSettingsCacheManager.php';

/**
 * Minimal modX stub for the Sendex settings resolver (#247).
 */
class ResolveSettingsModX
{
    /** @var ResolveSettingsCacheManager */
    public $cacheManager;

    public function __construct()
    {
        $this->cacheManager = new ResolveSettingsCacheManager();
    }

    /**
     * @return ResolveSettingsCacheManager
     */
    public function getCacheManager()
    {
        return $this->cacheManager;
    }
    /** @var array<string,ResolvePolicyRecord[]> */
    public $objects = array();

    /** @var array<int,array{0:mixed,1:string}> */
    public $logs = array();

    /**
     * @param string $class
     * @param array|int|string|null $criteria
     * @return ResolvePolicyRecord|null
     */
    public function getObject($class, $criteria = null)
    {
        foreach (isset($this->objects[$class]) ? $this->objects[$class] : array() as $record) {
            if (is_array($criteria)) {
                $match = true;
                foreach ($criteria as $key => $value) {
                    if ((string) $record->get($key) !== (string) $value) {
                        $match = false;
                        break;
                    }
                }
                if ($match) {
                    return $record;
                }
                continue;
            }
            if ((string) $record->get('id') === (string) $criteria) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @param mixed $level
     * @param string $message
     */
    public function log($level, $message)
    {
        $this->logs[] = array($level, (string) $message);
    }
}
