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

    public function testDeliberateZeroKeptWhenAdoptionAlreadyMaterialized()
    {
        // Once the marker is set, a deliberately disabled rate limit (0)
        // must survive every later upgrade instead of being re-flipped (#276).
        $setting = $this->addSetting('0');
        $marker = $this->addMarker('1');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame('0', $setting->get('value'));
        $this->assertSame(0, $setting->saves);
        $this->assertSame(0, $marker->saves);
    }

    public function testFreshDefaultMarksAdoptionMaterialized()
    {
        $setting = $this->addSetting('60');
        $marker = $this->addMarker('0');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame('60', $setting->get('value'));
        $this->assertSame(0, $setting->saves);
        $this->assertSame('1', $marker->get('value'));
        $this->assertSame(1, $marker->saves);
    }

    public function testAdoptionRefreshesSystemSettingsCache()
    {
        $this->addSetting('0');
        $this->addMarker('0');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertContains(
            array('system_settings' => array()),
            $this->modx->cacheManager->refreshes,
            'Adoption writes the DB directly and must refresh cached settings (#276)'
        );
    }

    public function testAdoptionIsOneTimeAcrossSequentialUpgrades()
    {
        // Full lifecycle: legacy 0 -> adopt 60 + mark; admin then deliberately
        // disables (0); the next upgrade must keep the deliberate 0 (#276).
        $setting = $this->addSetting('0');
        $marker = $this->addMarker('0');

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));
        $this->assertSame('60', $setting->get('value'));
        $this->assertSame('1', $marker->get('value'));

        $setting->set('value', '0');
        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame('0', $setting->get('value'));
    }

    /**
     * @param string $value
     * @return ResolvePolicyRecord
     */
    private function addMarker($value)
    {
        $marker = new ResolvePolicyRecord(array(
            'id' => 2,
            'key' => 'sendex_confirm_rate_limit_adopted',
            'value' => $value,
        ));
        if (!isset($this->modx->objects['modSystemSetting'])) {
            $this->modx->objects['modSystemSetting'] = array();
        }
        $this->modx->objects['modSystemSetting'][] = $marker;

        return $marker;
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
