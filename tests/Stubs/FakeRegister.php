<?php

class FakeRegister
{
    /** @var FakeModX */
    public $modx;

    /** @var array<string,array> */
    public $entries = array();

    public function __construct(FakeModX $modx)
    {
        $this->modx = $modx;
    }

    public function connect()
    {
        return true;
    }

    /**
     * @param string $path
     */
    public function subscribe($path)
    {
        $this->modx->lastRegisterPath = $path;
    }

    /**
     * @param string $path
     * @param array $payload
     * @param array $options
     */
    public function send($path, array $payload, array $options = array())
    {
        if (!empty($this->modx->failRegisterSend)) {
            return false;
        }
        if (!empty($this->modx->failNextRegisterSends)) {
            $this->modx->failNextRegisterSends--;

            return false;
        }
        if (!empty($this->modx->failRegisterSendForKey)) {
            foreach (array_keys($payload) as $key) {
                if (strpos((string) $key, (string) $this->modx->failRegisterSendForKey) !== false) {
                    return false;
                }
            }
        }

        $this->modx->lastRegisterTtl = isset($options['ttl']) ? (int) $options['ttl'] : null;
        foreach ($payload as $hash => $entry) {
            $this->entries[$hash] = $entry;
            $this->modx->registryEntries[$hash] = $entry;
        }

        return true;
    }

    /**
     * @param array $options
     *
     * @return array
     */
    public function read(array $options = array())
    {
        $path = $this->modx->lastRegisterPath;
        $pos = strrpos($path, '/');
        $hash = $pos === false ? '' : substr($path, $pos + 1);
        if ($hash !== '' && isset($this->modx->registryEntries[$hash])) {
            $entry = $this->modx->registryEntries[$hash];
            unset($this->modx->registryEntries[$hash]);

            return array($entry);
        }

        return array();
    }
}
