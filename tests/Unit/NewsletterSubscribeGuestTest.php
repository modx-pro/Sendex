<?php

use PHPUnit\Framework\TestCase;

class NewsletterSubscribeGuestTest extends TestCase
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

    public function testImmediateSubscribeWithoutConfirm()
    {
        $result = $this->newsletter->subscribeGuest('guest@example.com', 0, 1800, false);

        $this->assertSame('subscribed', $result['status']);
        $this->assertCount(1, $this->modx->subscribers);
        $this->assertSame(0, (int) $this->modx->subscribers[0]->get('user_id'));
        $this->assertSame(array(), $this->modx->registryEntries);
        $this->assertSame('guest', $this->modx->invoked[0][1]['source']);
        $this->assertSame('guest', $this->modx->invoked[1][1]['source']);
    }

    public function testGuestFlowWithMgrSessionUsesZeroWhenNotWebAuthenticated()
    {
        // Mirrors snippet: mgr user id exists, but web context is not authenticated (#164).
        $mgrUserId = 7;
        $isAuthenticated = false;
        $guestUserId = $isAuthenticated ? (int) $mgrUserId : 0;

        $result = $this->newsletter->subscribeGuest('test@example.com', $guestUserId, 1800, false);

        $this->assertSame('subscribed', $result['status']);
        $this->assertSame(0, $guestUserId);
        $this->assertSame(0, (int) $this->modx->subscribers[0]->get('user_id'));
    }

    public function testSubscribeGuestPersistsNonZeroUserIdWhenPassed()
    {
        $result = $this->newsletter->subscribeGuest('linked@example.com', 5, 1800, false);

        $this->assertSame('subscribed', $result['status']);
        $this->assertSame(5, (int) $this->modx->subscribers[0]->get('user_id'));
    }

    public function testConfirmFlowStoresHashWhenRequired()
    {
        $result = $this->newsletter->subscribeGuest('guest@example.com', 0, 600, true);

        $this->assertSame('confirm', $result['status']);
        $this->assertArrayHasKey('hash', $result);
        $this->assertArrayHasKey($result['hash'], $this->modx->registryEntries);
        $this->assertCount(0, $this->modx->subscribers);
    }

    public function testAlreadySubscribedReturnsAlready()
    {
        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'user_id'       => 0,
            'email'         => 'guest@example.com',
        ));
        $this->modx->subscribers[] = $subscriber;

        $withConfirm = $this->newsletter->subscribeGuest('guest@example.com', 0, 1800, true);
        $withoutConfirm = $this->newsletter->subscribeGuest('guest@example.com', 0, 1800, false);

        $this->assertSame('already', $withConfirm['status']);
        $this->assertArrayNotHasKey('hash', $withConfirm);
        // An existing subscriber must not get a second confirmation hash/email.
        $this->assertSame(array(), $this->modx->registryEntries);
        $this->assertSame('subscribed', $withoutConfirm['status']);
    }

    public function testInvalidEmailReturnsInvalid()
    {
        $result = $this->newsletter->subscribeGuest('bad', 0, 1800, false);

        $this->assertSame('invalid', $result['status']);
    }

    public function testPlusEmailIsAcceptedWithoutCorruption()
    {
        $result = $this->newsletter->subscribeGuest('user+tag@example.com', 0, 1800, false);

        $this->assertSame('subscribed', $result['status']);
        $this->assertCount(1, $this->modx->subscribers);
        $this->assertSame('user+tag@example.com', $this->modx->subscribers[0]->get('email'));
    }

    public function testPluginCancelReturnsErrorStatus()
    {
        $this->modx->invokeResponses['sxOnBeforeSubscribe'] = array('blocked');

        $result = $this->newsletter->subscribeGuest('guest@example.com', 0, 1800, false);

        $this->assertSame('error', $result['status']);
        $this->assertSame('blocked', $result['message']);
    }
}
