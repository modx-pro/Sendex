<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TestableNewsletter.php';

class SubscriberImportProcessorTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    /** @var sxSubscriberImportProcessor */
    private $processor;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $newsletter = new TestableNewsletter($this->modx);
        $newsletter->set('id', 10);
        $this->modx->newsletters[10] = $newsletter;
        $this->processor = new sxSubscriberImportProcessor($this->modx);
    }

    public function testRequiresEmailsAndNewsletter()
    {
        $this->processor->properties = array(
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();
        $this->assertFalse($result['success']);
        $this->assertSame('sendex_subscribers_import_empty', $result['message']);
    }

    public function testRequiresPermission()
    {
        $this->modx->permissions['edit_document'] = false;
        $this->processor->properties = array(
            'emails'        => 'a@example.com',
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();
        $this->assertFalse($result['success']);
        $this->assertSame('access_denied', $result['message']);
    }

    public function testFailsWhenNewsletterMissing()
    {
        $this->processor->properties = array(
            'emails'        => 'a@example.com',
            'newsletter_id' => 99,
        );
        $result = $this->processor->process();
        $this->assertFalse($result['success']);
        $this->assertSame('sendex_newsletter_err_nf', $result['message']);
    }

    public function testImportsEmailAndCreatesSubscriber()
    {
        $this->modx->profiles[7] = 'member@example.com';
        $user = new modUser($this->modx);
        $user->set('id', 7);
        $user->set('username', 'member');
        $user->set('active', 1);
        $this->modx->users[7] = $user;

        $this->processor->properties = array(
            'emails'        => "member@example.com\nnobody@example.com",
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();

        $this->assertTrue($result['success']);
        $this->assertCount(2, $this->modx->subscribers);

        $memberRow = null;
        foreach ($this->modx->subscribers as $subscriber) {
            if ($subscriber->get('email') === 'member@example.com') {
                $memberRow = $subscriber;
            }
        }
        $this->assertNotNull($memberRow);
        $this->assertSame(7, (int) $memberRow->get('user_id'));
    }

    public function testSkipsAlreadySubscribed()
    {
        $sub = new sxSubscriber($this->modx);
        $sub->fromArray(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'user_id'       => 0,
            'email'         => 'dup@example.com',
            'code'          => 'x',
        ));
        $this->modx->subscribers[] = $sub;

        $this->processor->properties = array(
            'emails'        => "dup@example.com",
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();

        $this->assertTrue($result['success']);
        $this->assertCount(1, $this->modx->subscribers);
    }

    public function testEmptyAfterParse()
    {
        $this->processor->properties = array(
            'emails'        => ",,;\n",
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();

        $this->assertFalse($result['success']);
        $this->assertSame('sendex_subscribers_import_empty', $result['message']);
    }

    public function testInvalidEmailReturnsFailure()
    {
        $this->processor->properties = array(
            'emails'        => "not-an-email",
            'newsletter_id' => 10,
        );
        $result = $this->processor->process();

        $this->assertFalse($result['success']);
    }
}
