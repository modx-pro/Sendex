<?php

require_once dirname(__DIR__) . '/Stubs/modTemplate.php';

/**
 * Template double that exposes MODX placeholder leakage between renders (#156).
 */
class PlaceholderLeakTemplate extends modTemplate
{
    /** @var FakeModX */
    public $xpdo;

    /**
     * @param FakeModX $xpdo
     */
    public function __construct($xpdo)
    {
        $this->xpdo = $xpdo;
    }

    /**
     * @param array $properties
     * @return string
     */
    public function process(array $properties = array())
    {
        $this->xpdo->toPlaceholders($properties);

        return 'To ' . $properties['subscriber']['email']
            . ' profile=' . (string) $this->xpdo->getPlaceholder('profile.fullname')
            . ' user=' . (string) $this->xpdo->getPlaceholder('user.username')
            . ' password=' . (string) $this->xpdo->getPlaceholder('user.password')
            . ' salt=' . (string) $this->xpdo->getPlaceholder('user.salt')
            . ' hash_class=' . (string) $this->xpdo->getPlaceholder('user.hash_class');
    }
}
