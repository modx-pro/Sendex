<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxunsubscribeflow.class.php';

class UnsubscribeFlowTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    /** @var TestableNewsletter */
    private $newsletter;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $this->newsletter = new TestableNewsletter($this->modx);
        $this->newsletter->set('id', 10);
    }

    /**
     * @param array $fields
     * @return sxSubscriber
     */
    private function addSubscriber(array $fields)
    {
        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray($fields);
        $this->modx->subscribers[] = $subscriber;

        return $subscriber;
    }

    public function testConfirmModeKeepsSubscriberAndShowsForm()
    {
        $this->addSubscriber(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'email'         => 'user@example.com',
            'code'          => 'abc123',
        ));

        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'abc123',
            sxUnsubscribeRequest::MODE_CONFIRM
        );

        $this->assertTrue($result['confirm']);
        $this->assertFalse($result['unsubscribed']);
        $this->assertSame('', $result['message']);
        $this->assertSame(0, $result['error']);
        $this->assertCount(1, $this->modx->subscribers);
        $this->assertSame(array(), $this->modx->invoked);
    }

    public function testOneClickModeRemovesSubscriber()
    {
        $this->addSubscriber(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'email'         => 'user@example.com',
            'code'          => 'abc123',
        ));

        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'abc123',
            sxUnsubscribeRequest::MODE_ONE_CLICK,
            'ajax'
        );

        $this->assertFalse($result['confirm']);
        $this->assertTrue($result['unsubscribed']);
        $this->assertSame('sendex_subscribe_email_unsubscribed', $result['message']);
        $this->assertCount(0, $this->modx->subscribers);
        $this->assertSame('sxOnBeforeUnsubscribe', $this->modx->invoked[0][0]);
        $this->assertSame('ajax', $this->modx->invoked[0][1]['source']);
    }

    public function testExecuteModeRemovesSubscriber()
    {
        $this->addSubscriber(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'email'         => 'user@example.com',
            'code'          => 'abc123',
        ));

        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'abc123',
            sxUnsubscribeRequest::MODE_EXECUTE
        );

        $this->assertTrue($result['unsubscribed']);
        $this->assertCount(0, $this->modx->subscribers);
    }

    public function testConfirmModeWithUnknownCodeReportsError()
    {
        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'missing',
            sxUnsubscribeRequest::MODE_CONFIRM
        );

        $this->assertTrue($result['confirm']);
        $this->assertSame(1, $result['error']);
        $this->assertSame('sendex_subscriber_err_remove', $result['message']);
        $this->assertCount(0, $this->modx->subscribers);
    }

    public function testExecuteModeWithUnknownCodeReportsError()
    {
        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'missing',
            sxUnsubscribeRequest::MODE_EXECUTE
        );

        $this->assertFalse($result['unsubscribed']);
        $this->assertSame(1, $result['error']);
    }

    public function testConfirmModeResolvesOwnerNewsletter()
    {
        $owner = new TestableNewsletter($this->modx);
        $owner->set('id', 22);
        $this->modx->newsletters[22] = $owner;

        $this->addSubscriber(array(
            'id'            => 1,
            'newsletter_id' => 22,
            'email'         => 'user@example.com',
            'code'          => 'cross',
        ));

        $result = sxUnsubscribeFlow::handle(
            $this->modx,
            $this->newsletter,
            'cross',
            sxUnsubscribeRequest::MODE_CONFIRM
        );

        $this->assertSame(22, (int) $result['newsletter']->get('id'));
    }
}
