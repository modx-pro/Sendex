<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/XpdoTransportStub.php';
require_once __DIR__ . '/Support/ResolveMenuRecord.php';
require_once __DIR__ . '/Support/ResolveMenuModX.php';

/**
 * The menu resolver reconciles only the package-owned menu fields (#178).
 */
class ResolveMenuTest extends TestCase
{
    public function testModx3ReconcilesMenuAndKeepsUserOrdering()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '3';
        $menu = new ResolveMenuRecord(array(
            'id' => 1,
            'text' => 'sendex',
            'action' => 'home',
            'namespace' => 'sendex',
            'permissions' => 'custom_permission',
            'parent' => 'tools',
            'menuindex' => 5,
            'description' => 'custom menu',
            'icon' => 'custom.png',
        ));
        $modx->menus[] = $menu;

        $this->assertTrue($this->runResolver($modx));

        $this->assertSame('index', $menu->get('action'));
        $this->assertSame('sendex', $menu->get('namespace'));
        $this->assertSame('sendex_view', $menu->get('permissions'));
        $this->assertSame('tools', $menu->get('parent'));
        $this->assertSame(5, $menu->get('menuindex'));
        $this->assertSame('custom menu', $menu->get('description'));
        $this->assertSame('custom.png', $menu->get('icon'));
        $this->assertCount(1, $modx->menus);
    }

    public function testModx2ReusesCurrentActionAndKeepsUserOrdering()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '2';
        $legacyAction = new ResolveMenuRecord(array(
            'id' => 42,
            'namespace' => 'sendex',
            'controller' => 'home',
            'parent' => 0,
            'haslayout' => 0,
            'lang_topics' => '',
            'assets' => '',
        ));
        $modx->actions[] = $legacyAction;
        $menu = new ResolveMenuRecord(array(
            'id' => 1,
            'text' => 'sendex',
            'action' => 42,
            'permissions' => '',
            'parent' => 'components',
            'menuindex' => 3,
        ));
        $modx->menus[] = $menu;

        $this->assertTrue($this->runResolver($modx));

        $this->assertSame('sendex', $legacyAction->get('namespace'));
        $this->assertSame('index', $legacyAction->get('controller'));
        $this->assertSame(1, $legacyAction->get('haslayout'));
        $this->assertSame('sendex:default', $legacyAction->get('lang_topics'));
        $this->assertSame(42, $menu->get('action'));
        $this->assertSame('sendex_view', $menu->get('permissions'));
        $this->assertSame('components', $menu->get('parent'));
        $this->assertSame(3, $menu->get('menuindex'));
        $this->assertCount(1, $modx->actions);
        $this->assertCount(1, $modx->menus);
    }

    public function testModx2CreatesNewActionInsteadOfRewritingAnotherNamespace()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '2';
        $foreignAction = new ResolveMenuRecord(array(
            'id' => 42,
            'namespace' => 'other',
            'controller' => 'home',
            'parent' => 0,
            'haslayout' => 0,
            'lang_topics' => '',
            'assets' => '',
        ));
        $modx->actions[] = $foreignAction;
        $menu = new ResolveMenuRecord(array(
            'id' => 1,
            'text' => 'sendex',
            'action' => 42,
            'permissions' => '',
        ));
        $modx->menus[] = $menu;

        $this->assertTrue($this->runResolver($modx));

        // The other namespace's action is untouched; Sendex got its own.
        $this->assertSame('other', $foreignAction->get('namespace'));
        $this->assertSame('home', $foreignAction->get('controller'));
        $this->assertCount(2, $modx->actions);

        $sendexAction = $modx->getObject('modAction', array(
            'namespace' => 'sendex',
            'controller' => 'index',
        ));
        $this->assertNotNull($sendexAction);
        $this->assertNotSame(42, (int) $sendexAction->get('id'));
        $this->assertSame((int) $sendexAction->get('id'), (int) $menu->get('action'));
    }

    public function testModx2DoesNotRewriteActionSharedWithAnotherMenu()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '2';
        $sharedAction = new ResolveMenuRecord(array(
            'id' => 42,
            'namespace' => 'sendex',
            'controller' => 'home',
            'parent' => 0,
            'haslayout' => 0,
            'lang_topics' => '',
            'assets' => '',
        ));
        $modx->actions[] = $sharedAction;
        $menu = new ResolveMenuRecord(array(
            'id' => 1,
            'text' => 'sendex',
            'action' => 42,
            'permissions' => '',
        ));
        $modx->menus[] = $menu;
        // A second menu entry references the same sendex-namespace action:
        // rewriting its controller would break that entry (#279).
        $modx->menus[] = new ResolveMenuRecord(array(
            'id' => 2,
            'text' => 'othertool',
            'action' => 42,
            'permissions' => '',
        ));

        $this->assertTrue($this->runResolver($modx));

        $this->assertSame('home', $sharedAction->get('controller'));
        $this->assertCount(2, $modx->actions);
        $sendexAction = $modx->getObject('modAction', array(
            'namespace' => 'sendex',
            'controller' => 'index',
        ));
        $this->assertNotNull($sendexAction);
        $this->assertSame((int) $sendexAction->get('id'), (int) $menu->get('action'));
    }

    public function testModx3CreatesMissingMenuOnceAndIsIdempotent()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '3';

        $this->assertTrue($this->runResolver($modx));
        $this->assertCount(1, $modx->menus);
        $menu = $modx->menus[0];
        $this->assertSame('sendex', $menu->get('text'));
        $this->assertSame('index', $menu->get('action'));
        $this->assertSame('sendex', $menu->get('namespace'));
        $this->assertSame('sendex_view', $menu->get('permissions'));
        $this->assertSame('components', $menu->get('parent'));

        $this->assertTrue($this->runResolver($modx));
        $this->assertCount(1, $modx->menus);
        $this->assertSame($menu, $modx->menus[0]);
        $this->assertSame('index', $menu->get('action'));
        $this->assertSame('sendex_view', $menu->get('permissions'));
    }

    public function testModx2CreatesMenuAndActionWhenMissing()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '2';

        $this->assertTrue($this->runResolver($modx));

        $this->assertCount(1, $modx->menus);
        $this->assertCount(1, $modx->actions);
        $menu = $modx->menus[0];
        $action = $modx->actions[0];
        $this->assertSame('sendex', $action->get('namespace'));
        $this->assertSame('index', $action->get('controller'));
        $this->assertSame((int) $action->get('id'), (int) $menu->get('action'));
        $this->assertSame('sendex_view', $menu->get('permissions'));
    }

    public function testUninstallLeavesTheMenuUntouched()
    {
        $modx = new ResolveMenuModX();
        $modx->modxVersion = '3';
        $menu = new ResolveMenuRecord(array(
            'id' => 1,
            'text' => 'sendex',
            'action' => 'home',
            'namespace' => 'sendex',
            'permissions' => '',
        ));
        $modx->menus[] = $menu;

        $this->assertTrue($this->runResolver($modx, xPDOTransport::ACTION_UNINSTALL));

        $this->assertSame('home', $menu->get('action'));
        $this->assertSame('', $menu->get('permissions'));
        $this->assertSame(0, $menu->saves);
    }

    /**
     * @param ResolveMenuModX $modx
     * @param string|null $packageAction
     * @return bool
     */
    private function runResolver(ResolveMenuModX $modx, $packageAction = null)
    {
        $object = new stdClass();
        $object->xpdo = $modx;
        $options = array(
            xPDOTransport::PACKAGE_ACTION => $packageAction === null
                ? xPDOTransport::ACTION_UPGRADE
                : $packageAction,
        );

        return require dirname(__DIR__, 2) . '/_build/resolvers/resolve.menu.php';
    }
}
