<?php

use PHPUnit\Framework\TestCase;

/**
 * Guard the real integration job added for #175 from regressing back to a stub.
 */
class CiIntegrationWorkflowTest extends TestCase
{
    /** @var string */
    private $workflow;

    protected function setUp(): void
    {
        $this->workflow = (string) file_get_contents(
            dirname(__DIR__, 2) . '/.github/workflows/php.yml'
        );
    }

    public function testIntegrationJobInstallsRealModxMatrix()
    {
        $this->assertStringContainsString("modx: '2.8'", $this->workflow);
        $this->assertStringContainsString("modx_version: '2.8.8'", $this->workflow);
        $this->assertStringContainsString("modx: '3.x'", $this->workflow);
        $this->assertStringContainsString("modx_version: '3.2.4'", $this->workflow);
        $this->assertStringContainsString('mysql:8.0', $this->workflow);
        $this->assertStringContainsString('.github/scripts/integration.sh', $this->workflow);
    }

    public function testIntegrationJobUsesMatrixVersion()
    {
        $this->assertStringContainsString('MODX_VERSION: ${{ matrix.modx_version }}', $this->workflow);
        $this->assertStringNotContainsString('continue-on-error: true', $this->workflow);
    }

    public function testIntegrationJobNoLongerRunsOnlyStubSmokeTests()
    {
        $this->assertStringNotContainsString(
            'composer test -- --filter "ModxCompatTest|BuildTransportModx3ContractTest|QueueClaimTest"',
            $this->workflow
        );
        $this->assertStringNotContainsString('Integration smoke (MODX', $this->workflow);
    }

    public function testReleaseWorkflowReusesTheSharedModxInstaller()
    {
        $release = (string) file_get_contents(
            dirname(__DIR__, 2) . '/.github/workflows/release.yml'
        );

        $this->assertStringContainsString('.github/scripts/install-modx.sh', $release);
        $this->assertStringContainsString('MODX_VERSION: 2.8.8', $release);
        $this->assertStringNotContainsString('Download MODX 2.8.8-pl', $release);
    }

    public function testIntegrationScriptCoversTheIssueScenarios()
    {
        $script = (string) file_get_contents(
            dirname(__DIR__, 2) . '/.github/scripts/integration.sh'
        );

        $this->assertStringContainsString('scenario_fresh', $script);
        $this->assertStringContainsString('scenario_upgrade_legacy', $script);
        $this->assertStringContainsString('scenario_upgrade_202', $script);
        $this->assertStringContainsString('install-modx.sh', $script);
    }

    public function testIntegrationHelpersExist()
    {
        $root = dirname(__DIR__, 2);
        $files = array(
            '.github/scripts/install-modx.sh',
            '.github/scripts/integration.sh',
            'tests/Integration/lib.php',
            'tests/Integration/connector-smoke.php',
            'tests/Integration/assert-cron.php',
            'tests/Integration/assert-schema.php',
            'tests/Integration/assert-logs.php',
            'tests/Integration/fixtures/legacy-1.1.3.php',
        );

        foreach ($files as $file) {
            $this->assertFileExists($root . '/' . $file);
        }
    }
}
