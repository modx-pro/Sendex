<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TestableGroupSubscribeNewsletter.php';

/**
 * Contract tests for mgr escaping of user-controlled values (#155).
 */
class MgrXssEscapeContractTest extends TestCase
{
    /**
     * @param string $file
     * @param string[] $fields
     */
    private function assertTextColumnsAreEncoded($file, array $fields)
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/' . $file
        );

        foreach ($fields as $field) {
            $this->assertMatchesRegularExpression(
                '/dataIndex: \'' . preg_quote($field, '/') . '\'[^}]*renderer: Ext\.util\.Format\.htmlEncode/',
                $source,
                $file . ': column ' . $field . ' must HTML-encode its value'
            );
        }
    }

    public function testNewsletterGridTextColumnsAreEncoded()
    {
        $this->assertTextColumnsAreEncoded('newsletters.grid.js', array(
            'name',
            'email_subject',
            'email_from',
            'email_from_name',
            'email_reply',
        ));
    }

    public function testSubscriberGridTextColumnsAreEncoded()
    {
        $this->assertTextColumnsAreEncoded('newsletters.grid.js', array(
            'username',
            'fullname',
            'email',
        ));
    }

    public function testQueueGridTextColumnsAreEncoded()
    {
        $this->assertTextColumnsAreEncoded('queues.grid.js', array(
            'newsletter',
            'email_to',
            'email_subject',
            'email_from_name',
            'email_reply',
            'email_from',
        ));
    }

    public function testComboTemplatesEncodeTextFields()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/misc/sendex.combo.js'
        );

        foreach (array('username', 'fullname', 'name', 'description') as $field) {
            $this->assertStringContainsString(
                '{' . $field . ':htmlEncode}',
                $source,
                'combo template field ' . $field . ' must be encoded'
            );
        }
    }

    public function testAddGroupProcessorEscapesUsernamesInErrors()
    {
        $modx = new FakeModX();
        $newsletter = new TestableGroupSubscribeNewsletter($modx);
        $newsletter->members = array(
            array(
                'user_id'  => 7,
                'username' => '<img src=x onerror=alert(1)>',
                'email'    => 'bad',
            ),
            array(
                'user_id'  => 8,
                'username' => '<b>second</b>',
                'email'    => 'also-bad',
            ),
        );
        $newsletter->set('id', 10);
        $modx->newsletters[10] = $newsletter;

        $processor = new sxSubscriberAddGroupProcessor($modx);
        $processor->properties = array(
            'group_id'      => 3,
            'newsletter_id' => 10,
        );
        $result = $processor->process();

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $result['message']);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $result['message']);
        $this->assertStringContainsString('<br/>', $result['message']);
    }
}
