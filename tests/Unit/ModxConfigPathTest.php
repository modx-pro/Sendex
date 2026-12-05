<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxmodxconfigpath.class.php';

class ModxConfigPathTest extends TestCase
{
    /** @var string */
    private $tmpDir;

    /** @var string */
    private $envFile;

    /** @var string */
    private $explicitFile;

    /** @var string */
    private $defaultFile;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/sendex_modx_config_path_' . uniqid('', true);
        mkdir($this->tmpDir);
        $this->envFile = $this->tmpDir . '/env.config.core.php';
        $this->explicitFile = $this->tmpDir . '/arg.config.core.php';
        $this->defaultFile = $this->tmpDir . '/default.config.core.php';
        file_put_contents($this->envFile, "<?php\n");
        file_put_contents($this->explicitFile, "<?php\n");
        file_put_contents($this->defaultFile, "<?php\n");
    }

    protected function tearDown(): void
    {
        foreach (array($this->envFile, $this->explicitFile, $this->defaultFile) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
    }

    public function testEnvWinsOverExplicitAndDefault(): void
    {
        $resolved = sxModxConfigPath::resolveConfigCoreFile(
            $this->explicitFile,
            $this->defaultFile,
            $this->envFile
        );
        $this->assertSame($this->envFile, $resolved);
    }

    public function testExplicitWinsOverDefault(): void
    {
        $resolved = sxModxConfigPath::resolveConfigCoreFile(
            $this->explicitFile,
            $this->defaultFile,
            null
        );
        $this->assertSame($this->explicitFile, $resolved);
    }

    public function testFallsBackToDefault(): void
    {
        $resolved = sxModxConfigPath::resolveConfigCoreFile(
            $this->tmpDir . '/missing-arg.php',
            $this->defaultFile,
            $this->tmpDir . '/missing-env.php'
        );
        $this->assertSame($this->defaultFile, $resolved);
    }

    public function testMissingReturnsNull(): void
    {
        $resolved = sxModxConfigPath::resolveConfigCoreFile(
            $this->tmpDir . '/nope-a.php',
            $this->tmpDir . '/nope-b.php',
            $this->tmpDir . '/nope-c.php'
        );
        $this->assertNull($resolved);
    }

    public function testEmptyStringsAreSkipped(): void
    {
        $resolved = sxModxConfigPath::resolveConfigCoreFile('', $this->defaultFile, '   ');
        $this->assertSame($this->defaultFile, $resolved);
    }

    public function testBootModxChecksCorePathBeforeDefaultConfigLookup(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/migrations/20260724120000_initial_schema.php'
        );
        $methodPos = strpos($source, 'function bootModx');
        $this->assertNotFalse($methodPos);
        $boot = substr($source, $methodPos);

        $coreCheckPos = strpos($boot, 'sxModxConfigPath::corePathDefined');
        $dirnamePos = strpos($boot, "dirname(__FILE__, 5)");
        $this->assertNotFalse($coreCheckPos);
        $this->assertNotFalse($dirnamePos);
        $this->assertLessThan($dirnamePos, $coreCheckPos);
    }

    public function testCronResolvesConfigViaHelperAndDocumentsError(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/cron/send.php'
        );

        $this->assertStringContainsString('sxModxConfigPath', $source);
        $this->assertStringContainsString('MODX_CONFIG_CORE', $source);
        $this->assertStringContainsString('MODX_CONFIG_KEY', $source);
        $this->assertStringContainsString('$argv[1]', $source);
        $this->assertStringContainsString('fwrite', $source);
        $this->assertStringContainsString('STDERR', $source);
        $this->assertStringContainsString('exit(1)', $source);
        $this->assertStringContainsString('config.core.php not found', $source);

        $helperPos = strpos($source, 'resolveConfigCoreFile');
        $requireConfigPos = strpos($source, "MODX_CORE_PATH . 'config/'");
        $this->assertNotFalse($helperPos);
        $this->assertNotFalse($requireConfigPos);
        $this->assertLessThan($requireConfigPos, $helperPos);
    }
}
