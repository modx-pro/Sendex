<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/XpdoTransportStub.php';

class ResolveMigrationsContractTest extends TestCase
{
    public function testResolverReturnsFalseOnMigrationFailure()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php'
        );

        $this->assertStringContainsString('$success = true;', $source);
        $this->assertStringContainsString('$success = false;', $source);
        $this->assertStringContainsString('return $success;', $source);
        $this->assertStringNotContainsString("return true;\n", $source);
        $this->assertStringContainsString('[Sendex] Database migrations FAILED; package installation/upgrade is incomplete.', $source);
    }

    public function testResolverMarksEarlyFailuresAsUnsuccessful()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php'
        );

        $this->assertStringContainsString("Phinx vendor/autoload.php not found", $source);
        $this->assertStringContainsString("Phinx config not found", $source);
        $this->assertStringContainsString("Invalid Phinx config: missing migrations path", $source);

        // Each early failure path should mark resolver unsuccessful.
        preg_match_all('/\$success = false;\s+break;/', $source, $matches);
        $this->assertSame(3, count($matches[0]));
    }

    public function testResolverUpgradesStockChunksBeforeCsrfFlip()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php'
        );

        $this->assertStringContainsString('sxstockchunkupgrade.class.php', $source);
        $this->assertStringContainsString('sxStockChunkUpgrade::run($modx, $componentPath)', $source);

        $chunkPos = strpos($source, 'sxStockChunkUpgrade::run');
        $csrfPos = strpos($source, "getObject('modSystemSetting', array('key' => 'sendex_csrf_protect'))");
        $this->assertNotFalse($chunkPos);
        $this->assertNotFalse($csrfPos);
        $this->assertLessThan($csrfPos, $chunkPos);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseWhenAutoloadMissing()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-missing-' . uniqid('', true);
        @mkdir($tmp . '/components/sendex', 0777, true);
        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $messages = array_column($modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'vendor/autoload.php not found') !== false;
        }));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseWhenMigrationThrows()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-throw-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        @mkdir($componentPath . 'vendor', 0777, true);
        @mkdir($componentPath . 'migrations', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");
        file_put_contents(
            $componentPath . 'phinx.php',
            "<?php\nreturn array('paths'=>array('migrations'=>'migrations'),'environments'=>array('default_migration_table'=>'migrations','production'=>array()));\n"
        );

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        require_once __DIR__ . '/Support/ResolverMigrationsPhinxStubs.php';

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $messages = array_column($modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Migration execution failed') !== false;
        }));
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Database migrations FAILED; package installation/upgrade is incomplete.') !== false;
        }));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseWhenPhinxConfigMissing()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-noconfig-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        @mkdir($componentPath . 'vendor', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $messages = array_column($modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Phinx config not found') !== false;
        }));
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Database migrations FAILED; package installation/upgrade is incomplete.') !== false;
        }));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseWhenPhinxConfigInvalid()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-badconfig-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        @mkdir($componentPath . 'vendor', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");
        file_put_contents($componentPath . 'phinx.php', "<?php\nreturn array();\n");

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        require_once __DIR__ . '/Support/ResolverMigrationsPhinxStubs.php';

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $messages = array_column($modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Invalid Phinx config: missing migrations path') !== false;
        }));
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Database migrations FAILED; package installation/upgrade is incomplete.') !== false;
        }));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseOnInstallWhenAutoloadMissing()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-install-' . uniqid('', true);
        @mkdir($tmp . '/components/sendex', 0777, true);
        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_INSTALL);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverSkipsCsrfFlipWhenMigrationFails()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-csrf-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        @mkdir($componentPath . 'vendor', 0777, true);
        @mkdir($componentPath . 'migrations', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");
        file_put_contents(
            $componentPath . 'phinx.php',
            "<?php\nreturn array('paths'=>array('migrations'=>'migrations'),'environments'=>array('default_migration_table'=>'migrations','production'=>array()));\n"
        );

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        require_once __DIR__ . '/Support/ResolverMigrationsPhinxStubs.php';

        $modx = new FakeModX();
        $setting = new class {
            public $value = '0';
            public $saved = false;
            public function get($k)
            {
                return $k === 'value' ? $this->value : null;
            }
            public function set($k, $v)
            {
                if ($k === 'value') {
                    $this->value = $v;
                }
            }
            public function save()
            {
                $this->saved = true;
                return true;
            }
        };
        $modx->systemSettings['sendex_csrf_protect'] = $setting;

        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $this->assertSame('0', $setting->value);
        $this->assertFalse($setting->saved);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testResolverReturnsFalseWhenMigrationThrowsError()
    {
        $tmp = sys_get_temp_dir() . '/sendex-migrations-error-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        @mkdir($componentPath . 'vendor', 0777, true);
        @mkdir($componentPath . 'migrations', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");
        file_put_contents(
            $componentPath . 'phinx.php',
            "<?php\nreturn array('paths'=>array('migrations'=>'migrations'),'environments'=>array('default_migration_table'=>'migrations','production'=>array()));\n"
        );

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        require_once __DIR__ . '/Support/ResolverMigrationsPhinxStubsError.php';

        $modx = new FakeModX();
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require dirname(__DIR__, 2) . '/_build/resolvers/resolve.migrations.php';

        $this->assertFalse($result);
        $messages = array_column($modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Migration execution failed') !== false;
        }));
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Database migrations FAILED; package installation/upgrade is incomplete.') !== false;
        }));
    }
}
