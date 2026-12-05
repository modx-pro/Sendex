<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TestableGroupSubscribe.php';

/**
 * Stored XSS guard: HTML/JS payloads must be rejected as emails (#155).
 */
class GuestEmailValidationTest extends TestCase
{
    /** @var string */
    private const PAYLOAD = '"><img src=x onerror=alert(document.cookie)>@a.io';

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

    public function testIsValidEmailRejectsHtmlPayload()
    {
        $this->assertFalse(sxSubscriberMatch::isValidEmail(self::PAYLOAD));
        $this->assertFalse(sxSubscriberMatch::isValidEmail('bad'));
        $this->assertTrue(sxSubscriberMatch::isValidEmail(' user+tag@example.com '));
    }

    public function testSubscribeRejectsHtmlPayload()
    {
        $this->assertFalse($this->newsletter->subscribe(0, self::PAYLOAD));
        $this->assertCount(0, $this->modx->subscribers);
    }

    public function testCheckEmailRejectsHtmlPayload()
    {
        $this->assertFalse($this->newsletter->checkEmail(self::PAYLOAD));
        $this->assertSame(array(), $this->modx->registryEntries);
    }

    public function testGuestSubscribeRejectsHtmlPayloadWithoutConfirm()
    {
        $result = $this->newsletter->subscribeGuest(self::PAYLOAD, 0, 1800, false);

        $this->assertSame('invalid', $result['status']);
        $this->assertCount(0, $this->modx->subscribers);
    }

    public function testGuestSubscribeRejectsHtmlPayloadWithConfirm()
    {
        $result = $this->newsletter->subscribeGuest(self::PAYLOAD, 0, 1800, true);

        $this->assertSame('invalid', $result['status']);
        $this->assertSame(array(), $this->modx->registryEntries);
    }

    public function testGuestSubscribeRejectsHtmlProfileEmail()
    {
        $this->modx->profiles[5] = self::PAYLOAD;

        $result = $this->newsletter->subscribeGuest('', 5, 1800, true);

        $this->assertSame('invalid', $result['status']);
        $this->assertSame(array(), $this->modx->registryEntries);
    }

    public function testGroupPlanRejectsHtmlEmail()
    {
        $plan = sxNewsletterGroupSubscribe::plan(
            array($this->member('member', self::PAYLOAD)),
            10,
            array(),
            $this->modx
        );

        $this->assertSame(array(), $plan['insert']);
        $this->assertSame(array(), $plan['promote']);
        $this->assertCount(1, $plan['errors']);
        $this->assertStringContainsString('sendex_subscriber_err_email', $plan['errors'][0]);
    }

    public function testGroupPlanStillAcceptsValidEmail()
    {
        $plan = sxNewsletterGroupSubscribe::plan(
            array($this->member('member', 'member@example.com')),
            10,
            array(),
            $this->modx
        );

        $this->assertCount(1, $plan['insert']);
        $this->assertSame(array(), $plan['errors']);
    }

    /**
     * @param string $username
     * @param string $email
     * @return array{user_id:int,username:string,email:string}
     */
    private function member($username, $email)
    {
        return array(
            'user_id'  => 7,
            'username' => $username,
            'email'    => $email,
        );
    }
}
