<?php

use PHPUnit\Framework\TestCase;

class SubscribeConfirmTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        require_once dirname(__DIR__, 2)
            . '/core/components/sendex/model/sendex/sxsubscribeconfirm.class.php';
    }

    public function testParseBoolRecognizesOffValues()
    {
        $this->assertFalse(sxSubscribeConfirm::parseBool('0'));
        $this->assertFalse(sxSubscribeConfirm::parseBool('false'));
        $this->assertFalse(sxSubscribeConfirm::parseBool('no'));
    }

    public function testParseBoolRecognizesOnValues()
    {
        $this->assertTrue(sxSubscribeConfirm::parseBool('1'));
        $this->assertTrue(sxSubscribeConfirm::parseBool('true'));
        $this->assertTrue(sxSubscribeConfirm::parseBool('yes'));
    }

    public function testSnippetPropertyOverridesSystemSetting()
    {
        $this->modx->options['sendex_confirm_email'] = true;

        $this->assertFalse(sxSubscribeConfirm::isRequired($this->modx, array('confirmEmail' => '0')));
        $this->assertTrue(sxSubscribeConfirm::isRequired($this->modx, array('confirmEmail' => '1')));
    }

    public function testFallsBackToSystemSetting()
    {
        $this->modx->options['sendex_confirm_email'] = false;

        $this->assertFalse(sxSubscribeConfirm::isRequired($this->modx, array()));
    }

    public function testDefaultIsConfirmRequired()
    {
        $this->assertTrue(sxSubscribeConfirm::isRequired($this->modx, array()));
    }

    public function testRateLimitUsesSnippetOverrideThenSetting()
    {
        $this->modx->options['sendex_confirm_rate_limit'] = 30;

        $this->assertSame(15, sxSubscribeConfirm::rateLimitSeconds($this->modx, array('confirmRateLimit' => 15)));
        $this->assertSame(30, sxSubscribeConfirm::rateLimitSeconds($this->modx, array()));
        $this->assertSame(0, sxSubscribeConfirm::rateLimitSeconds($this->modx, array('confirmRateLimit' => -5)));
    }

    public function testEmptySnippetPropertiesFallBackToSystemSettings()
    {
        $this->modx->options['sendex_confirm_email'] = false;
        $this->modx->options['sendex_confirm_rate_limit'] = 30;

        $this->assertFalse(sxSubscribeConfirm::isRequired($this->modx, array('confirmEmail' => '')));
        $this->assertSame(30, sxSubscribeConfirm::rateLimitSeconds($this->modx, array('confirmRateLimit' => '')));
    }

    public function testZeroSnippetPropertyStillOverridesSystemSetting()
    {
        $this->modx->options['sendex_confirm_email'] = true;
        $this->modx->options['sendex_confirm_rate_limit'] = 30;

        $this->assertFalse(sxSubscribeConfirm::isRequired($this->modx, array('confirmEmail' => '0')));
        $this->assertSame(0, sxSubscribeConfirm::rateLimitSeconds($this->modx, array('confirmRateLimit' => '0')));
    }

    public function testAlreadySubscribedGuestGetsSameAnswerAsConfirmRequest()
    {
        $outcome = sxSubscribeConfirm::alreadySubscribedOutcome(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5'
        );

        $this->assertSame('sendex_subscribe_email_subscribed', $outcome['message']);
        $this->assertSame(0, $outcome['error']);
        $this->assertSame(1, $outcome['subscribed']);
    }

    public function testAlreadySubscribedGuestSharesConfirmRateLimit()
    {
        sxSubscribeConfirm::alreadySubscribedOutcome(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5'
        );
        $outcome = sxSubscribeConfirm::alreadySubscribedOutcome(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5'
        );

        // Same rate-limit behavior as a confirmation request, so repeated
        // probes do not reveal whether the address is subscribed.
        $this->assertSame('sendex_subscribe_err_rate_limited', $outcome['message']);
        $this->assertSame(1, $outcome['error']);
        $this->assertSame(0, $outcome['subscribed']);
    }

    public function testAlreadySubscribedOutcomeWithPreClaimDoesNotClaimAgain()
    {
        // The snippet claims before resolving the status (#271): the outcome
        // must reuse that claim instead of touching the window twice.
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5'
        ));

        $outcome = sxSubscribeConfirm::alreadySubscribedOutcome(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5',
            false,
            true
        );

        $this->assertSame('sendex_subscribe_email_subscribed', $outcome['message']);
        $this->assertSame(1, $outcome['subscribed']);
        // The single pre-claim is still in force for the next probe.
        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit(
            $this->modx,
            'guest@example.com',
            60,
            10,
            '203.0.113.5'
        ));
    }

    public function testAlreadySubscribedAuthenticatedUserKeepsExplicitHint()
    {
        $outcome = sxSubscribeConfirm::alreadySubscribedOutcome(
            $this->modx,
            'member@example.com',
            60,
            10,
            '203.0.113.5',
            true
        );

        $this->assertSame('sendex_subscribe_err_already', $outcome['message']);
        $this->assertSame(0, $outcome['error']);
        $this->assertSame(0, $outcome['subscribed']);
        $this->assertSame(array(), $this->modx->registryEntries);
    }
}
