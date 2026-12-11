<?php

/**
 * Minimal modX stub for the manager menu resolver (#178).
 */
class ResolveMenuModX
{
    /** @var string MODX major version, "2" or "3" */
    public $modxVersion = '3';

    /** @var ResolveMenuRecord[] */
    public $menus = array();

    /** @var ResolveMenuRecord[] */
    public $actions = array();

    /** @var array<int,array{0:mixed,1:string}> */
    public $logs = array();

    /** @var int */
    private $nextId = 100;

    /**
     * @return array
     */
    public function getVersionData()
    {
        return array(
            'version' => $this->modxVersion,
            'full_version' => $this->modxVersion . '.0.0',
        );
    }

    /**
     * @param string $class
     * @param array|int|string|null $criteria
     * @return ResolveMenuRecord|null
     */
    public function getObject($class, $criteria = null)
    {
        $records = $class === 'modMenu' ? $this->menus : ($class === 'modAction' ? $this->actions : array());
        foreach ($records as $record) {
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
            if ((int) $record->get('id') === (int) $criteria) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @param string $class
     * @param array|null $criteria
     * @return int
     */
    public function getCount($class, $criteria = null)
    {
        $records = $class === 'modMenu' ? $this->menus : ($class === 'modAction' ? $this->actions : array());
        $count = 0;
        foreach ($records as $record) {
            if (is_array($criteria)) {
                $match = true;
                foreach ($criteria as $key => $value) {
                    if ((string) $record->get($key) !== (string) $value) {
                        $match = false;
                        break;
                    }
                }
                if ($match) {
                    $count++;
                }
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * @param string $class
     * @return ResolveMenuRecord|null
     */
    public function newObject($class)
    {
        if ($class !== 'modMenu' && $class !== 'modAction') {
            return null;
        }

        $record = new ResolveMenuRecord(array('id' => ++$this->nextId));
        if ($class === 'modMenu') {
            $this->menus[] = $record;
        } else {
            $this->actions[] = $record;
        }

        return $record;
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
