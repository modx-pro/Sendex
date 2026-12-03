<?php

use PHPUnit\Framework\TestCase;

class NewsletterCheckEmailTest extends TestCase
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

    public function testRejectsInvalidEmail()
    {
        $this->assertFalse($this->newsletter->checkEmail('bad'));
    }

    public function testLoadsEmailFromProfile()
    {
        $this->modx->profiles[3] = 'from-profile@example.com';

        $hash = $this->newsletter->checkEmail('', 3);
        $this->assertIsString($hash);
        $this->assertArrayHasKey($hash, $this->modx->registryEntries);
        $this->assertSame('from-profile@example.com', $this->modx->registryEntries[$hash]['email']);
    }

    public function testReturnsTrueWhenAlreadySubscribed()
    {
        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'user_id'       => 3,
            'email'         => 'a@example.com',
        ));
        $this->modx->subscribers[] = $subscriber;

        $this->assertTrue($this->newsletter->checkEmail('a@example.com', 3));
        $this->assertSame(array(), $this->modx->registryEntries);
    }

    public function testStoresHashInRegistry()
    {
        $before = time();
        $hash = $this->newsletter->checkEmail('new@example.com', 9, 600);
        $this->assertIsString($hash);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        $anotherHash = $this->newsletter->checkEmail('new@example.com', 9, 600);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $anotherHash);
        $this->assertNotSame($hash, $anotherHash);
        $this->assertSame(10, $this->modx->registryEntries[$hash]['newsletter_id']);
        $this->assertSame(9, $this->modx->registryEntries[$hash]['user_id']);
        $this->assertSame(600, $this->modx->lastRegisterTtl);
        $this->assertArrayHasKey('_expires', $this->modx->registryEntries[$hash]);
        $this->assertGreaterThanOrEqual($before + 600, $this->modx->registryEntries[$hash]['_expires']);
        $this->assertLessThanOrEqual(time() + 600, $this->modx->registryEntries[$hash]['_expires']);
    }

    public function testReturnsFalseAndLogsWhenRegistryStoreFails()
    {
        $this->modx->services['registry'] = new class {
            public function getRegister($name, $class)
            {
                return null;
            }
        };

        $result = $this->newsletter->checkEmail('new@example.com', 9, 600);

        $this->assertFalse($result);
        $this->assertSame(array(), $this->modx->registryEntries);
        $messages = array_column($this->modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Failed to store confirm hash in registry') !== false;
        }));
    }

    public function testGuestSubscribeReturnsErrorWhenRegistryStoreFails()
    {
        $this->modx->services['registry'] = new class {
            public function getRegister($name, $class)
            {
                return null;
            }
        };

        $result = sxSubscribeConfirm::guestSubscribe(
            new sxNewsletterSubscription($this->newsletter),
            'new@example.com',
            0,
            1800,
            true
        );

        $this->assertSame('error', $result['status']);
        $this->assertNotSame('', $result['message']);
    }

    public function testGuestSubscribeReturnsErrorWhenRegistryStoreFailsForProfileEmail()
    {
        $this->modx->profiles[5] = 'profile@example.com';
        $this->modx->services['registry'] = new class {
            public function getRegister($name, $class)
            {
                return null;
            }
        };

        $result = sxSubscribeConfirm::guestSubscribe(
            new sxNewsletterSubscription($this->newsletter),
            '',
            5,
            1800,
            true
        );

        $this->assertSame('error', $result['status']);
        $this->assertNotSame('', $result['message']);
    }
}
