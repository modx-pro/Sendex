<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxmodxboot.class.php';

class ModxBootTest extends TestCase
{
    protected function setUp(): void
    {
        sxModxBoot::reset();
    }

    protected function tearDown(): void
    {
        sxModxBoot::reset();
    }

    public function testBootReturnsExistingInstanceUntouched(): void
    {
        $modx = new FakeModX();

        $this->assertSame($modx, sxModxBoot::boot($modx));
        $this->assertNull($modx->initializedContext, 'existing instance must not be initialized again');
        $this->assertSame($modx, sxModxBoot::boot());
        $this->assertSame($modx, sxModxBoot::get());
    }

    public function testResetForgetsRememberedInstance(): void
    {
        $modx = new FakeModX();
        sxModxBoot::boot($modx);

        sxModxBoot::reset();

        $this->assertNull(sxModxBoot::get());
    }

    public function testPhinxConfigReusesModxFromResolver(): void
    {
        $modx = new FakeModX();
        $modx->options['table_prefix'] = 'modx_';

        $config = (static function () use ($modx) {
            return require dirname(__DIR__, 2) . '/core/components/sendex/phinx.php';
        })();

        $this->assertSame($modx, sxModxBoot::get());
        $this->assertSame('modx_sendex_migrations', $config['environments']['default_migration_table']);
    }

    public function testHelperSupportsModx3AutoloadAndModx2CorePaths(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxmodxboot.class.php'
        );

        $this->assertStringContainsString("'vendor/autoload.php'", $source);
        $this->assertStringContainsString("'model/modx/modx.class.php'", $source);
        $this->assertStringContainsString('MODX\\\\Revolution\\\\modX', $source);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootLoadsConfigurableConfigCoreFile(): void
    {
        putenv('MODX_CONFIG_CORE');

        $tmp = sys_get_temp_dir() . '/sendex-boot-config-' . uniqid('', true);
        mkdir($tmp);
        $configCore = $tmp . '/config.core.php';
        file_put_contents(
            $configCore,
            "<?php\ndefine('MODX_CORE_PATH', " . var_export($tmp . '/', true) . ");\n"
        );

        try {
            $modx = sxModxBoot::boot(null, array(
                'config_core' => $configCore,
                'default_config_core' => $tmp . '/missing.config.core.php',
            ));

            $this->assertInstanceOf('modX', $modx);
            $this->assertSame('mgr', $modx->initializedContext);
        } finally {
            unlink($configCore);
            rmdir($tmp);
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootPrefersModx3AutoloadClass(): void
    {
        $tmp = sys_get_temp_dir() . '/sendex-boot-modx3-' . uniqid('', true);
        mkdir($tmp . '/vendor', 0777, true);
        file_put_contents($tmp . '/vendor/autoload.php', <<<'PHP'
<?php
namespace MODX\Revolution;

class modX
{
    public static $contexts = array();

    public function initialize($contextKey = 'web', $options = null)
    {
        self::$contexts[] = $contextKey;

        return true;
    }
}
PHP
        );
        define('MODX_CORE_PATH', $tmp . '/');

        try {
            $modx = sxModxBoot::boot();

            $this->assertSame('MODX\\Revolution\\modX', get_class($modx));
            $this->assertSame(array('mgr'), \MODX\Revolution\modX::$contexts);
        } finally {
            unlink($tmp . '/vendor/autoload.php');
            rmdir($tmp . '/vendor');
            rmdir($tmp);
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootUsesDefinedCorePathWithoutConfigCore(): void
    {
        $tmp = sys_get_temp_dir() . '/sendex-boot-core-' . uniqid('', true);
        mkdir($tmp);
        define('MODX_CORE_PATH', $tmp . '/');

        try {
            $modx = sxModxBoot::boot(null, array(
                'config_core' => $tmp . '/does-not-exist.php',
                'default_config_core' => $tmp . '/also-missing.php',
            ));

            $this->assertInstanceOf('modX', $modx);
        } finally {
            rmdir($tmp);
        }
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootThrowsWhenConfigCoreMissing(): void
    {
        putenv('MODX_CONFIG_CORE');

        $this->expectException('RuntimeException');
        $this->expectExceptionMessage('config.core.php not found');

        sxModxBoot::boot(null, array(
            'config_core' => sys_get_temp_dir() . '/sendex-missing-explicit.php',
            'default_config_core' => sys_get_temp_dir() . '/sendex-missing-default.php',
        ));
    }
}
