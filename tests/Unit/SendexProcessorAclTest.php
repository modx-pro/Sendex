<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/PackageBuildRecord.php';
require_once __DIR__ . '/Support/PackageBuildModX.php';
require_once __DIR__ . '/../Stubs/modObjectGetListProcessor.php';
require_once __DIR__ . '/../Support/TestSendexIdsProcessor.php';
require_once dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/subscriber/getlist.class.php';

class SendexProcessorAclTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testRequireIdsUsesSameFailureForEmptyInput()
    {
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => ','));
        $result = $processor->process();

        $this->assertFalse($result['success']);
        $this->assertSame('sendex_queue_err_ns', $result['message']);
    }

    public function testFailureWhenPermissionMissing()
    {
        $this->modx->permissions['edit_document'] = false;
        $this->modx->permissions['sendex_manage'] = false;
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => '1'));
        $result = $processor->process();

        $this->assertFalse($result['success']);
        $this->assertSame('access_denied', $result['message']);
    }

    public function testManagePermissionAllowsMutation()
    {
        $this->modx->permissions['sendex_manage'] = true;
        $this->modx->permissions['edit_document'] = false;
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => '1'));
        $result = $processor->process();

        $this->assertTrue($result['success']);
    }

    public function testLegacyPermissionWorksBeforeTheAclIsInstalled()
    {
        $this->modx->permissions['sendex_manage'] = false;
        $this->modx->permissions['edit_document'] = true;
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => '1'));
        $result = $processor->process();

        $this->assertTrue($result['success']);
    }

    public function testLegacyPermissionIsIgnoredWhenTheUserPolicyHasASendexPermission()
    {
        $this->modx->permissions['sendex_manage'] = false;
        $this->modx->permissions['sendex_view'] = true;
        $this->modx->permissions['edit_document'] = true;
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => '1'));
        $result = $processor->process();

        $this->assertFalse($result['success']);
        $this->assertSame('access_denied', $result['message']);
    }

    public function testLegacyPermissionWorksWhenTheInstalledAclDoesNotApplyToTheUser()
    {
        // The permission row exists globally, but this user's policy has no
        // Sendex permission, so the fallback must stay active (#244).
        $this->modx->permissions['sendex_manage'] = false;
        $this->modx->permissions['edit_document'] = true;
        $this->modx->accessPermissions['sendex_manage'] = new stdClass();
        $processor = new TestSendexIdsProcessor($this->modx, array('ids' => '1'));
        $result = $processor->process();

        $this->assertTrue($result['success']);
    }

    public function testIsInstalledChecksTheUserPolicyNotTheGlobalPermissionRow()
    {
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/model/sendex/sxsendexacl.class.php';

        $this->modx->accessPermissions['sendex_manage'] = new stdClass();
        $this->assertFalse(sxSendexAcl::isInstalled($this->modx));

        $this->modx->permissions['sendex_view'] = true;
        $this->assertTrue(sxSendexAcl::isInstalled($this->modx));
    }

    public function testMgrProcessorsExtendSendexProcessor()
    {
        $base = dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/';
        $files = array(
            'newsletter/remove.class.php',
            'newsletter/enable.class.php',
            'newsletter/disable.class.php',
            'newsletter/send.class.php',
            'queue/remove.class.php',
            'queue/remove_all.class.php',
            'queue/add.class.php',
            'queue/send.class.php',
            'queue/send_all.class.php',
            'newsletter/subscriber/create.class.php',
            'newsletter/subscriber/remove.class.php',
            'newsletter/subscriber/add_group.class.php',
        );

        foreach ($files as $file) {
            $source = file_get_contents($base . $file);
            $this->assertStringContainsString('extends sxSendexProcessor', $source, $file);
            $this->assertStringContainsString('failureIfNoPermission', $source, $file);
        }
    }

    public function testMutatingProcessorsDeclareManagePermission()
    {
        $base = dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/';
        $files = array(
            'newsletter/remove.class.php',
            'newsletter/enable.class.php',
            'newsletter/disable.class.php',
            'queue/remove.class.php',
            'queue/remove_all.class.php',
            'queue/add.class.php',
            'newsletter/subscriber/create.class.php',
            'newsletter/subscriber/remove.class.php',
            'newsletter/subscriber/add_group.class.php',
        );

        foreach ($files as $file) {
            $this->assertStringContainsString("'sendex_manage'", file_get_contents($base . $file), $file);
        }

        foreach (array('newsletter/create.class.php', 'newsletter/update.class.php') as $file) {
            $source = file_get_contents($base . $file);
            $this->assertStringContainsString("'sendex_manage'", $source, $file);
            $this->assertStringContainsString('checkPermissions', $source, $file);
        }
    }

    public function testSendingProcessorsDeclareSendPermission()
    {
        $base = dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/';
        $files = array(
            'newsletter/send.class.php',
            'queue/send.class.php',
            'queue/send_all.class.php',
        );

        foreach ($files as $file) {
            $this->assertStringContainsString("'sendex_send'", file_get_contents($base . $file), $file);
        }
    }

    public function testExportProcessorDeclaresExportPermission()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2)
            . '/core/components/sendex/processors/mgr/newsletter/subscriber/export.class.php'
        );

        $this->assertStringContainsString("'sendex_export'", $source);
        $this->assertStringContainsString('checkPermissions', $source);
    }

    public function testGetListProcessorsDeclareViewPermission()
    {
        $base = dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/';
        $files = array(
            'newsletter/getlist.class.php',
            'newsletter/get.class.php',
            'newsletter/subscriber/getlist.class.php',
            'queue/getlist.class.php',
        );

        foreach ($files as $file) {
            $source = file_get_contents($base . $file);
            $this->assertStringContainsString("'sendex_view'", $source, $file);
            $this->assertStringContainsString('public function checkPermissions()', $source, $file);
            $this->assertStringContainsString('sxSendexAcl::allows', $source, $file);
        }
    }

    public function testManagerControllerChecksViewPermission()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/sendexmaincontroller.class.php'
        );

        $this->assertStringContainsString('sxSendexAcl::allows', $source);
        $this->assertStringContainsString('sxSendexAcl::VIEW', $source);
        $this->assertStringContainsString("array('view_sendex', 'view_document')", $source);
    }

    public function testTransportMenuDeclaresPermission()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/_build/data/transport.menu.php'
        );

        $this->assertStringContainsString("'permissions' => 'sendex_view'", $source);
    }

    public function testMenuResolverReconcilesTheNewPermission()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/_build/resolvers/resolve.menu.php'
        );

        $this->assertStringContainsString("\$expectedPermission = 'sendex_view';", $source);
    }

    public function testPolicyTemplateDeclaresDedicatedPermissions()
    {
        if (!defined('PKG_NAME_LOWER')) {
            define('PKG_NAME_LOWER', 'sendex');
        }
        require_once dirname(__DIR__, 2) . '/_build/includes/functions.php';

        $modx = new PackageBuildModX();
        $templates = include dirname(__DIR__, 2) . '/_build/data/transport.policytemplates.php';

        $this->assertCount(1, $templates);
        $template = $templates[0];
        $this->assertSame('SendexPolicyTemplate', $template->get('name'));
        $this->assertSame('sendex:permissions', $template->get('lexicon'));

        $names = array();
        foreach ($template->related as $permission) {
            $names[] = $permission->get('name');
        }
        sort($names);
        $this->assertSame(
            array('sendex_export', 'sendex_manage', 'sendex_send', 'sendex_view'),
            $names
        );
    }

    public function testPolicyGrantsEveryDedicatedPermission()
    {
        if (!defined('PKG_NAME_LOWER')) {
            define('PKG_NAME_LOWER', 'sendex');
        }
        require_once dirname(__DIR__, 2) . '/_build/includes/functions.php';

        $modx = new PackageBuildModX();
        $policies = include dirname(__DIR__, 2) . '/_build/data/transport.policies.php';

        $this->assertCount(1, $policies);
        $policy = $policies[0];
        $this->assertSame('SendexPolicy', $policy->get('name'));
        $this->assertSame('sendex:permissions', $policy->get('lexicon'));
        foreach (array('sendex_view', 'sendex_manage', 'sendex_send', 'sendex_export') as $permission) {
            $this->assertArrayHasKey($permission, $policy->get('data'));
            $this->assertTrue($policy->get('data')[$permission]);
        }
    }

    public function testPermissionLexiconsExistInBothLanguages()
    {
        $keys = array(
            'sendex_permission_view',
            'sendex_permission_manage',
            'sendex_permission_send',
            'sendex_permission_export',
        );

        $expected = null;
        foreach (array('en', 'ru') as $language) {
            $source = file_get_contents(
                dirname(__DIR__, 2) . '/core/components/sendex/lexicon/' . $language . '/permissions.inc.php'
            );
            preg_match_all('/\$_lang\[\'([^\']+)\'\]/', $source, $matches);
            $found = $matches[1];
            sort($found);
            foreach ($keys as $key) {
                $this->assertContains($key, $found, $language . ' misses ' . $key);
            }
            if ($expected !== null) {
                $this->assertSame($expected, $found, 'en/ru permission lexicon keys differ');
            }
            $expected = $found;
        }
    }

    public function testBuildConfigPackagesThePolicyAndRunsItsResolver()
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/_build/build.config.php');

        $this->assertStringContainsString("define('BUILD_POLICY_UPDATE', false);", $source);
        // Install-only (#275): updating the template vehicle would reset a
        // deliberately chosen template_group before the resolver runs.
        $this->assertStringContainsString("define('BUILD_POLICY_TEMPLATE_UPDATE', false);", $source);
        $this->assertStringContainsString("define('BUILD_PERMISSION_UPDATE', true);", $source);
        $this->assertStringContainsString("'policy',", $source);
    }

    public function testSubscriberGetListCapsUnboundedLimitWithoutExportPermission()
    {
        $this->modx->permissions['edit_document'] = false;

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 0));
        $this->assertSame(20, $processor->getData()['limit']);

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => -1));
        $this->assertSame(20, $processor->getData()['limit']);

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 10));
        $this->assertSame(10, $processor->getData()['limit']);

        // Once the user's policy carries a Sendex permission, edit_document no
        // longer unlocks export.
        $this->modx->permissions['edit_document'] = true;
        $this->modx->permissions['sendex_manage'] = true;
        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 0));
        $this->assertSame(20, $processor->getData()['limit']);

        $this->modx->permissions['sendex_export'] = true;
        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 0));
        $this->assertSame(0, $processor->getData()['limit']);
    }

    public function testSubscriberGetListClampsPositiveLimitWithoutExportPermission()
    {
        $this->modx->permissions['edit_document'] = false;

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 100000));
        $this->assertSame(200, $processor->getData()['limit']);

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 201));
        $this->assertSame(200, $processor->getData()['limit']);

        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 200));
        $this->assertSame(200, $processor->getData()['limit']);

        // The grid's own page size is below the cap and stays untouched.
        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 20));
        $this->assertSame(20, $processor->getData()['limit']);

        // Export users may still request large pages.
        $this->modx->permissions['sendex_export'] = true;
        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 100000));
        $this->assertSame(100000, $processor->getData()['limit']);

        // Before the ACL is installed, the legacy permission still unlocks it.
        $this->modx->permissions['sendex_export'] = false;
        $this->modx->permissions['edit_document'] = true;
        $processor = new sxSubscriberGetListProcessor($this->modx, array('limit' => 100000));
        $this->assertSame(100000, $processor->getData()['limit']);
    }
}
