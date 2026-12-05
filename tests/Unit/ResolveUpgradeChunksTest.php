<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/XpdoTransportStub.php';

class ResolveUpgradeChunksTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testUpgradeReplacesStockChunkAndEnablesCsrf()
    {
        $repo = dirname(__DIR__, 2);
        $tmp = sys_get_temp_dir() . '/sendex-upgrade-chunks-' . uniqid('', true);
        $componentPath = $tmp . '/components/sendex/';
        mkdir($componentPath . 'vendor', 0777, true);
        mkdir($componentPath . 'migrations', 0777, true);
        mkdir($componentPath . 'elements/chunks', 0777, true);
        mkdir($componentPath . 'model/sendex', 0777, true);
        file_put_contents($componentPath . 'vendor/autoload.php', "<?php\n");
        file_put_contents(
            $componentPath . 'phinx.php',
            "<?php\nreturn array('paths'=>array('migrations'=>'migrations'),'environments'=>array('default_migration_table'=>'migrations','production'=>array()));\n"
        );
        copy(
            $repo . '/core/components/sendex/model/sendex/sxstockchunkupgrade.class.php',
            $componentPath . 'model/sendex/sxstockchunkupgrade.class.php'
        );
        foreach (array('subscribe.auth', 'subscribe.guest', 'unsubscribe') as $file) {
            copy(
                $repo . '/core/components/sendex/elements/chunks/chunk.' . $file . '.tpl',
                $componentPath . 'elements/chunks/chunk.' . $file . '.tpl'
            );
        }

        if (!defined('MODX_CORE_PATH')) {
            define('MODX_CORE_PATH', $tmp . '/');
        }

        require_once __DIR__ . '/Support/ResolverMigrationsPhinxStubs.php';
        \Phinx\Migration\Manager::$failMigration = false;
        require_once $componentPath . 'model/sendex/sxstockchunkupgrade.class.php';
        require_once __DIR__ . '/../Support/StockChunkFixtures.php';

        $legacy = StockChunkFixtures::legacy();

        $modx = new FakeModX();
        $modx->cacheManager = new FakeCacheManager();
        $name = 'tpl.Sendex.subscribe.guest';
        $ajaxVariant = null;
        foreach ($legacy[$name] as $variant) {
            if (strpos($variant, 'data-sendex-newsletter-id') !== false) {
                $ajaxVariant = $variant;
                break;
            }
        }
        $this->assertNotNull($ajaxVariant);
        $chunk = new modChunk($modx);
        $chunk->set('name', $name);
        $chunk->set('snippet', $ajaxVariant);
        $modx->chunks[$name] = $chunk;

        $setting = new class {
            public $value = '0';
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
                return true;
            }
        };
        $modx->systemSettings['sendex_csrf_protect'] = $setting;

        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(xPDOTransport::PACKAGE_ACTION => xPDOTransport::ACTION_UPGRADE);

        $result = require $repo . '/_build/resolvers/resolve.migrations.php';

        $this->assertTrue($result);
        $this->assertTrue($chunk->saved);
        $this->assertStringContainsString('sendex_csrf', (string) $chunk->get('snippet'));
        $this->assertSame('1', $setting->value);
    }
}
