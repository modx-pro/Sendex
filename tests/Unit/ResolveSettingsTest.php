<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/XpdoTransportStub.php';
require_once __DIR__ . '/Support/ResolveSettingsModX.php';

/**
 * The settings resolver adopts new defaults without overwriting configured values (#247).
 */
class ResolveSettingsTest extends TestCase
{
    /** @var ResolveSettingsModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new ResolveSettingsModX();
    }

    public function testUpgradeAdoptsNewConfirmRateLimitDefault()
    {
        $setting = $this->addSetting('0');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame('60', $setting->get('value'));
        $this->assertSame(1, $setting->saves);
    }

    public function testUpgradeKeepsConfiguredConfirmRateLimit()
    {
        $setting = $this->addSetting('30');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame('30', $setting->get('value'));
        $this->assertSame(0, $setting->saves);
    }

    public function testMissingSettingIsLeftToTheVehicle()
    {
        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));
        $this->assertArrayNotHasKey('modSystemSetting', $this->modx->objects);
    }

    public function testSaveFailureIsReported()
    {
        $setting = $this->addSetting('0');
        $setting->saveResult = false;

        $this->assertFalse($this->runResolver(xPDOTransport::ACTION_UPGRADE));
        $this->assertNotEmpty($this->modx->logs);
    }

    public function testUninstallLeavesTheSettingUntouched()
    {
        $setting = $this->addSetting('0');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UNINSTALL));

        $this->assertSame('0', $setting->get('value'));
        $this->assertSame(0, $setting->saves);
    }

    /**
     * @param string $value
     * @return ResolvePolicyRecord
     */
    private function addSetting($value)
    {
        $setting = new ResolvePolicyRecord(array(
            'id' => 1,
            'key' => 'sendex_confirm_rate_limit',
            'value' => $value,
        ));
        if (!isset($this->modx->objects['modSystemSetting'])) {
            $this->modx->objects['modSystemSetting'] = array();
        }
        $this->modx->objects['modSystemSetting'][] = $setting;

        return $setting;
    }

    /**
     * @param string $packageAction
     * @return bool
     */
    private function runResolver($packageAction)
    {
        $object = new stdClass();
        $object->xpdo = $this->modx;
        $options = array(
            xPDOTransport::PACKAGE_ACTION => $packageAction,
        );

        return require dirname(__DIR__, 2) . '/_build/resolvers/resolve.settings.php';
    }
}
