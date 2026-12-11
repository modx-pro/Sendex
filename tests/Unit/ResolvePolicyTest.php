<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/XpdoTransportStub.php';
require_once __DIR__ . '/Support/ResolvePolicyRecord.php';
require_once __DIR__ . '/Support/ResolvePolicyModX.php';

/**
 * The policy resolver installs Sendex ACL and preserves existing access (#170).
 */
class ResolvePolicyTest extends TestCase
{
    /** @var ResolvePolicyModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new ResolvePolicyModX();
    }

    public function testInstallGrantsAdministratorAndKeepsManagerCapabilities()
    {
        $administrator = $this->addPolicy(1, 'Administrator', array(
            'view_document' => true,
            'edit_document' => true,
        ));
        $editor = $this->addPolicy(2, 'Editor', array('edit_document' => true));
        $viewer = $this->addPolicy(3, 'Viewer', array('view_document' => true));
        $unrelated = $this->addPolicy(4, 'Unrelated', array('some_other_permission' => true));
        $this->addContextAccess(1, $administrator);
        $this->addContextAccess(2, $editor);
        $this->addContextAccess(3, $viewer);
        $this->addContextAccess(4, $unrelated);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_INSTALL));

        $this->assertTrue($administrator->get('data')['sendex_view']);
        $this->assertTrue($administrator->get('data')['sendex_manage']);
        $this->assertTrue($administrator->get('data')['sendex_send']);
        $this->assertTrue($administrator->get('data')['sendex_export']);

        $this->assertTrue($editor->get('data')['sendex_view']);
        $this->assertTrue($editor->get('data')['sendex_manage']);
        $this->assertTrue($editor->get('data')['sendex_send']);
        $this->assertTrue($editor->get('data')['sendex_export']);

        $this->assertTrue($viewer->get('data')['sendex_view']);
        $this->assertArrayNotHasKey('sendex_manage', $viewer->get('data'));
        $this->assertArrayNotHasKey('sendex_send', $viewer->get('data'));
        $this->assertArrayNotHasKey('sendex_export', $viewer->get('data'));

        $this->assertArrayNotHasKey('sendex_view', $unrelated->get('data'));
    }

    public function testUpgradePreservesExistingCapabilities()
    {
        $administrator = $this->addPolicy(1, 'Administrator', array('view_document' => true));
        $viewer = $this->addPolicy(2, 'Viewer', array('view_document' => true));
        $editor = $this->addPolicy(3, 'Editor', array('edit_document' => true));
        $unrelated = $this->addPolicy(4, 'Unrelated', array('some_other_permission' => true));
        $this->addContextAccess(1, $administrator);
        $this->addContextAccess(2, $viewer);
        $this->addContextAccess(3, $editor);
        $this->addContextAccess(4, $unrelated);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertTrue($administrator->get('data')['sendex_send']);
        $this->assertTrue($administrator->get('data')['sendex_export']);

        $this->assertTrue($viewer->get('data')['sendex_view']);
        $this->assertArrayNotHasKey('sendex_manage', $viewer->get('data'));
        $this->assertArrayNotHasKey('sendex_send', $viewer->get('data'));
        $this->assertArrayNotHasKey('sendex_export', $viewer->get('data'));

        $this->assertTrue($editor->get('data')['sendex_view']);
        $this->assertTrue($editor->get('data')['sendex_manage']);
        $this->assertTrue($editor->get('data')['sendex_send']);
        $this->assertTrue($editor->get('data')['sendex_export']);

        $this->assertArrayNotHasKey('sendex_view', $unrelated->get('data'));
    }

    public function testGrantedPermissionsAreAddedToThePolicyTemplate()
    {
        $editorTemplate = new ResolvePolicyRecord(array(
            'id' => 50,
            'name' => 'ContentEditorTemplate',
        ));
        $this->modx->objects['modAccessPolicyTemplate'] = array($editorTemplate);
        $editor = $this->addPolicy(3, 'Editor', array('edit_document' => true), 50);
        $this->addContextAccess(3, $editor);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $permissions = array();
        foreach ($this->modx->objects['modAccessPermission'] as $permission) {
            if ((int) $permission->get('template') === 50) {
                $permissions[] = $permission->get('name');
            }
        }
        sort($permissions);
        $this->assertSame(
            array('sendex_export', 'sendex_manage', 'sendex_send', 'sendex_view'),
            $permissions
        );
    }

    public function testUpgradeDoesNotOverrideExplicitlyRevokedPermission()
    {
        $editor = $this->addPolicy(3, 'Editor', array(
            'edit_document' => true,
            'sendex_send' => false,
        ));
        $this->addContextAccess(3, $editor);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertFalse($editor->get('data')['sendex_send']);
        $this->assertTrue($editor->get('data')['sendex_manage']);
    }

    public function testUpgradeKeepsRevokedPermissionsOnTheSendexPolicy()
    {
        $sendexPolicy = $this->addPolicy(10, 'SendexPolicy', array(
            'sendex_view' => true,
            'sendex_manage' => true,
            'sendex_send' => false,
            'sendex_export' => false,
        ));

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $data = $sendexPolicy->get('data');
        $this->assertTrue($data['sendex_view']);
        $this->assertTrue($data['sendex_manage']);
        $this->assertFalse($data['sendex_send']);
        $this->assertFalse($data['sendex_export']);
        $this->assertGreaterThan(0, (int) $sendexPolicy->get('template'));
    }

    public function testUpgradeDoesNotAddMissingDefaultsToTheSendexPolicy()
    {
        $sendexPolicy = $this->addPolicy(10, 'SendexPolicy', array('sendex_view' => true));

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $data = $sendexPolicy->get('data');
        $this->assertTrue($data['sendex_view']);
        $this->assertArrayNotHasKey('sendex_manage', $data);
        $this->assertArrayNotHasKey('sendex_send', $data);
        $this->assertArrayNotHasKey('sendex_export', $data);
    }

    public function testTemplatePolicyAndPermissionsAreCreatedAndLinked()
    {
        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_INSTALL));

        $templates = $this->modx->objects['modAccessPolicyTemplate'];
        $this->assertCount(1, $templates);
        $this->assertSame('SendexPolicyTemplate', $templates[0]->get('name'));

        $permissions = $this->modx->objects['modAccessPermission'];
        $this->assertCount(4, $permissions);
        $names = array();
        foreach ($permissions as $permission) {
            $names[] = $permission->get('name');
            $this->assertSame((int) $templates[0]->get('id'), (int) $permission->get('template'));
        }
        sort($names);
        $this->assertSame(
            array('sendex_export', 'sendex_manage', 'sendex_send', 'sendex_view'),
            $names
        );

        $policies = $this->modx->objects['modAccessPolicy'];
        $this->assertCount(1, $policies);
        $this->assertSame('SendexPolicy', $policies[0]->get('name'));
        $this->assertSame((int) $templates[0]->get('id'), (int) $policies[0]->get('template'));
        $this->assertTrue($policies[0]->get('data')['sendex_send']);
    }

    public function testUpgradeMovesTemplateFromHardcodedGroupToAdministratorGroup()
    {
        $this->modx->objects['modAccessPolicyTemplateGroup'] = array(
            new ResolvePolicyRecord(array('id' => 7, 'name' => 'Administrator')),
        );
        $template = new ResolvePolicyRecord(array(
            'id' => 50,
            'name' => 'SendexPolicyTemplate',
            'template_group' => 1,
        ));
        $this->modx->objects['modAccessPolicyTemplate'] = array($template);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame(7, (int) $template->get('template_group'));
    }

    public function testUpgradeKeepsDeliberatelyChosenTemplateGroup()
    {
        $this->modx->objects['modAccessPolicyTemplateGroup'] = array(
            new ResolvePolicyRecord(array('id' => 7, 'name' => 'Administrator')),
        );
        $template = new ResolvePolicyRecord(array(
            'id' => 50,
            'name' => 'SendexPolicyTemplate',
            'template_group' => 5,
        ));
        $this->modx->objects['modAccessPolicyTemplate'] = array($template);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertSame(5, (int) $template->get('template_group'));
    }

    public function testAdministratorKeepsAccessWhenThePolicyTemplateCannotBeCreated()
    {
        $this->modx->failNewObjectFor[] = 'modAccessPolicyTemplate';
        $administrator = $this->addPolicy(1, 'Administrator', array('edit_document' => true));
        $this->addContextAccess(1, $administrator);

        $this->assertFalse($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertTrue($administrator->get('data')['sendex_view']);
        $this->assertTrue($administrator->get('data')['sendex_send']);
        $this->assertSame(1, $administrator->saves);
    }

    public function testUpgradeIsIdempotent()
    {
        $editor = $this->addPolicy(3, 'Editor', array('edit_document' => true));
        $this->addContextAccess(3, $editor);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));
        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UPGRADE));

        $this->assertCount(1, $this->modx->objects['modAccessPolicyTemplate']);
        $this->assertCount(4, $this->modx->objects['modAccessPermission']);

        $sendexPolicies = 0;
        foreach ($this->modx->objects['modAccessPolicy'] as $policy) {
            if ($policy->get('name') === 'SendexPolicy') {
                $sendexPolicies++;
            }
        }
        $this->assertSame(1, $sendexPolicies);
    }

    public function testUninstallLeavesAclUntouched()
    {
        $editor = $this->addPolicy(3, 'Editor', array('edit_document' => true));
        $this->addContextAccess(3, $editor);

        $this->assertTrue($this->runResolver(xPDOTransport::ACTION_UNINSTALL));

        $this->assertSame(array('edit_document' => true), $editor->get('data'));
        $this->assertSame(0, $editor->saves);
        $this->assertArrayNotHasKey('modAccessPolicyTemplate', $this->modx->objects);
    }

    /**
     * @param int $id
     * @param string $name
     * @param array $data
     * @param int $template
     * @return ResolvePolicyRecord
     */
    private function addPolicy($id, $name, array $data, $template = 0)
    {
        $policy = new ResolvePolicyRecord(array(
            'id' => $id,
            'name' => $name,
            'data' => $data,
            'template' => $template,
        ));
        if (!isset($this->modx->objects['modAccessPolicy'])) {
            $this->modx->objects['modAccessPolicy'] = array();
        }
        $this->modx->objects['modAccessPolicy'][] = $policy;

        return $policy;
    }

    /**
     * @param int $id
     * @param ResolvePolicyRecord $policy
     */
    private function addContextAccess($id, ResolvePolicyRecord $policy)
    {
        if (!isset($this->modx->collections['modAccessContext'])) {
            $this->modx->collections['modAccessContext'] = array();
        }
        $this->modx->collections['modAccessContext'][] = new ResolvePolicyRecord(array(
            'id' => $id,
            'target' => 'mgr',
            'policy' => $policy->get('id'),
        ));
    }

    public function testPolicyTemplateVehicleIsInstallOnly()
    {
        // The template vehicle hardcodes template_group=1; with UPDATE_OBJECT
        // it would reset a deliberately chosen group on every upgrade before
        // the resolver's preserve-logic runs (#275). The vehicle must stay
        // install-only like the policy vehicle (#251); the resolver repairs
        // the template (permissions, default group) itself.
        $config = file_get_contents(dirname(__DIR__, 2) . '/_build/build.config.php');

        $this->assertStringContainsString("define('BUILD_POLICY_TEMPLATE_UPDATE', false);", $config);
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

        return require dirname(__DIR__, 2) . '/_build/resolvers/resolve.policy.php';
    }
}
