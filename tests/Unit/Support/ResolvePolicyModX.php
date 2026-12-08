<?php

require_once __DIR__ . '/ResolvePolicyRecord.php';

/**
 * Minimal modX stub for the Sendex policy resolver (#170).
 */
class ResolvePolicyModX
{
    /** @var array<string,ResolvePolicyRecord[]> */
    public $objects = array();

    /** @var array<string,ResolvePolicyRecord[]> */
    public $collections = array();

    /** @var array<int,array{0:mixed,1:string}> */
    public $logs = array();

    /** @var string[] Classes for which newObject() must fail */
    public $failNewObjectFor = array();

    /** @var int */
    private $nextId = 100;

    /**
     * @param string $class
     * @param array|int|string|null $criteria
     * @return ResolvePolicyRecord|null
     */
    public function getObject($class, $criteria = null)
    {
        foreach (isset($this->objects[$class]) ? $this->objects[$class] : array() as $record) {
            if ($this->matches($record, $criteria)) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @param string $class
     * @param array|null $criteria
     * @return ResolvePolicyRecord[]
     */
    public function getCollection($class, $criteria = null)
    {
        $out = array();
        foreach (isset($this->collections[$class]) ? $this->collections[$class] : array() as $record) {
            if ($this->matches($record, $criteria)) {
                $out[] = $record;
            }
        }

        return $out;
    }

    /**
     * @param string $class
     * @return ResolvePolicyRecord
     */
    public function newObject($class)
    {
        if (in_array($class, $this->failNewObjectFor, true)) {
            return null;
        }

        $record = new ResolvePolicyRecord(array('id' => ++$this->nextId));
        if (!isset($this->objects[$class])) {
            $this->objects[$class] = array();
        }
        $this->objects[$class][] = $record;

        return $record;
    }

    /**
     * @param string $json
     * @return array|null
     */
    public function fromJSON($json)
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array $data
     * @return string
     */
    public function toJSON(array $data)
    {
        return json_encode($data);
    }

    /**
     * @param mixed $level
     * @param string $message
     */
    public function log($level, $message)
    {
        $this->logs[] = array($level, (string) $message);
    }

    /**
     * @param ResolvePolicyRecord $record
     * @param mixed $criteria
     * @return bool
     */
    private function matches(ResolvePolicyRecord $record, $criteria)
    {
        if ($criteria === null) {
            return true;
        }
        if (is_array($criteria)) {
            foreach ($criteria as $key => $value) {
                if ((string) $record->get($key) !== (string) $value) {
                    return false;
                }
            }

            return true;
        }

        return (string) $record->get('id') === (string) $criteria;
    }
}
