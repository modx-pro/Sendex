<?php

/**
 * Marker stub: production code checks `$xpdo instanceof modX`.
 *
 * Placeholder store mirrors modX::toPlaceholders()/unsetPlaceholders() closely
 * enough to reproduce cross-render leakage (#156).
 */
class modX
{
    public const LOG_LEVEL_ERROR = 1;
    public const LOG_LEVEL_WARN = 2;
    public const LOG_LEVEL_INFO = 3;

    /** @var array<string,mixed> */
    public $placeholders = array();

    /** @var string|null */
    public $initializedContext;

    /**
     * @param string $permission
     * @return bool
     */
    public function hasPermission($permission)
    {
        return true;
    }

    /**
     * @param string $contextKey
     * @param array|null $options
     * @return bool
     */
    public function initialize($contextKey = 'web', $options = null)
    {
        $this->initializedContext = $contextKey;

        return true;
    }

    /**
     * @param array|object $subject
     * @param string $prefix
     * @param string $separator
     * @param bool $restore
     * @return array{keys:array<int,string>,restore?:array<string,mixed>}
     */
    public function toPlaceholders($subject, $prefix = '', $separator = '.', $restore = false)
    {
        if (is_object($subject)) {
            $subject = method_exists($subject, 'toArray')
                ? $subject->toArray()
                : get_object_vars($subject);
        }
        if (!is_array($subject)) {
            return array('keys' => array());
        }

        $keys = array();
        $restored = array();
        foreach ($subject as $key => $value) {
            $placeholder = $prefix === '' ? (string) $key : $prefix . $separator . $key;
            if (is_array($value) || is_object($value)) {
                $nested = $this->toPlaceholders($value, $placeholder, $separator, $restore);
                $keys = array_merge($keys, $nested['keys']);
                if ($restore) {
                    $restored = array_merge($restored, $nested['restore']);
                }
            } elseif (is_scalar($value)) {
                $keys[] = $placeholder;
                if ($restore && array_key_exists($placeholder, $this->placeholders)) {
                    $restored[$placeholder] = $this->placeholders[$placeholder];
                }
                $this->placeholders[$placeholder] = $value;
            }
        }

        $result = array('keys' => $keys);
        if ($restore) {
            $result['restore'] = $restored;
        }

        return $result;
    }

    /**
     * @param string|array $keys
     */
    public function unsetPlaceholders($keys)
    {
        if (is_array($keys)) {
            foreach ($keys as $key) {
                if (is_string($key)) {
                    $this->unsetPlaceholder($key);
                } elseif (is_array($key)) {
                    $this->unsetPlaceholders($key);
                }
            }

            return;
        }
        if (!is_string($keys)) {
            return;
        }

        foreach (array_keys($this->placeholders) as $key) {
            if (strpos($key, $keys) === 0) {
                unset($this->placeholders[$key]);
            }
        }
    }

    /**
     * @param string $key
     */
    public function unsetPlaceholder($key)
    {
        unset($this->placeholders[$key]);
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getPlaceholder($key, $default = null)
    {
        return array_key_exists($key, $this->placeholders) ? $this->placeholders[$key] : $default;
    }
}
