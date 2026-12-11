<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxnewsletterlistquery.class.php';
require_once __DIR__ . '/../Stubs/modObjectGetListProcessor.php';
require_once __DIR__ . '/../Stubs/xPDOObject.php';
require_once dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/getlist.class.php';
require_once dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/queue/getlist.class.php';

class NewsletterGetListQueryTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testApplyFiltersDoesNotJoinOrGroup()
    {
        $query = new FakeQuery('sxNewsletter');

        sxNewsletterListQuery::applyFilters($query, array(
            'query' => 'weekly',
            'combo' => 1,
        ));

        $this->assertSame(array(), $query->joins);
        $this->assertNull($query->groupby);
        $this->assertArrayHasKey('name:LIKE', $query->where);
        $this->assertSame(1, $query->where['active']);
    }

    public function testApplyFiltersEscapesLikeWildcards()
    {
        $query = new FakeQuery('sxNewsletter');

        sxNewsletterListQuery::applyFilters($query, array(
            'query' => '100%_sale',
        ));

        $this->assertSame('%100\\%\\_sale%', $query->where['name:LIKE']);
        $this->assertSame('%100\\%\\_sale%', $query->where['OR:description:LIKE']);
    }

    public function testApplyFiltersIgnoresEmptyQuery()
    {
        $query = new FakeQuery('sxNewsletter');

        sxNewsletterListQuery::applyFilters($query, array(
            'query' => '   ',
        ));

        $this->assertArrayNotHasKey('name:LIKE', $query->where);
        $this->assertArrayNotHasKey('OR:description:LIKE', $query->where);
    }

    public function testEnrichRowAddsSubscriberCountAndTemplateName()
    {
        $this->modx->newsletters[] = new sxNewsletter($this->modx);
        $this->modx->newsletters[0]->fromArray(array(
            'id'       => 5,
            'name'     => 'Weekly',
            'template' => 2,
        ));

        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array('id' => 1, 'newsletter_id' => 5));
        $this->modx->subscribers[] = $subscriber;

        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array('id' => 2, 'newsletter_id' => 5));
        $this->modx->subscribers[] = $subscriber;

        $template = new class {
            /** @var array<string,string> */
            private $data = array('templatename' => 'Mail layout');

            /**
             * @param string $key
             * @return string|null
             */
            public function get($key)
            {
                return isset($this->data[$key]) ? $this->data[$key] : null;
            }
        };
        $this->modx->templates[2] = $template;

        $row = sxNewsletterListQuery::enrichRow($this->modx, array(
            'id'       => 5,
            'template' => 2,
        ));

        $this->assertSame(2, $row['subscribers']);
        $this->assertSame('Mail layout', $row['templatename']);
    }

    public function testGetListProcessorUsesFiltersOnlyBeforeCount()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/getlist.class.php'
        );

        $this->assertStringContainsString('sxNewsletterListQuery::applyFilters', $source);
        $this->assertStringContainsString('sxNewsletterListQuery::enrichRow', $source);
        $this->assertStringNotContainsString('prepareQueryAfterCount', $source);
        $this->assertStringNotContainsString('groupby', $this->beforeCountBody($source));
    }

    public function testGetListProcessorAllowsViewSendexPermission()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/getlist.class.php'
        );

        $this->assertStringContainsString('sxSendexAcl::allows', $source);
        $this->assertStringContainsString("array('view_sendex', 'view_document')", $source);
    }

    public function testPrepareRowHidesManageAndSendActionsFromViewOnlyManager()
    {
        // Row actions mirror the processor gates (#283): a view-only manager
        // must not see edit/send/remove buttons that would only fail.
        $this->modx->permissions = array('sendex_view' => true);
        $processor = new sxNewsletterGetListProcessor($this->modx, array());
        $row = $processor->prepareRow($this->newsletterObject());

        $this->assertSame(array(), $row['actions']);
    }

    public function testPrepareRowShowsAllActionsToPoweredManager()
    {
        $this->modx->permissions = array(
            'sendex_view'   => true,
            'sendex_manage' => true,
            'sendex_send'   => true,
            'sendex_export' => true,
        );
        $processor = new sxNewsletterGetListProcessor($this->modx, array());
        $row = $processor->prepareRow($this->newsletterObject());

        $types = array();
        foreach ($row['actions'] as $action) {
            $types[] = $action['type'];
        }
        $this->assertSame(
            array('updateNewsletter', 'disableNewsletter', 'sendNewsletter', 'removeNewsletter'),
            $types
        );
    }

    public function testQueuePrepareRowHidesSendAndRemoveFromViewOnlyManager()
    {
        $this->modx->permissions = array('sendex_view' => true);
        $processor = new sxQueueGetListProcessor($this->modx, array());
        $row = $processor->prepareRow($this->queueObject());

        $this->assertSame(array(), $row['actions']);
    }

    public function testQueuePrepareRowShowsSendAndRemoveToPoweredManager()
    {
        $this->modx->permissions = array(
            'sendex_view'   => true,
            'sendex_manage' => true,
            'sendex_send'   => true,
        );
        $processor = new sxQueueGetListProcessor($this->modx, array());
        $row = $processor->prepareRow($this->queueObject());

        $types = array();
        foreach ($row['actions'] as $action) {
            $types[] = $action['type'];
        }
        $this->assertSame(array('sendQueue', 'removeQueue'), $types);
    }

    /**
     * @return xPDOObject
     */
    private function queueObject()
    {
        return new class extends xPDOObject {
            /**
             * @return array
             */
            public function toArray()
            {
                return array('id' => 9, 'newsletter_id' => 5);
            }
        };
    }

    /**
     * @return xPDOObject
     */
    private function newsletterObject()
    {
        // prepareRow() type-hints xPDOObject and only calls toArray().
        return new class extends xPDOObject {
            /**
             * @return array
             */
            public function toArray()
            {
                return array(
                    'id'       => 5,
                    'name'     => 'Weekly',
                    'template' => 2,
                    'active'   => 1,
                );
            }
        };
    }

    /**
     * @param string $source
     * @return string
     */
    private function beforeCountBody($source)
    {
        if (!preg_match('/function prepareQueryBeforeCount\\([^)]*\\)\\s*\\{(.*?)\\n\\s*\\}/s', $source, $matches)) {
            return $source;
        }

        return $matches[1];
    }
}
