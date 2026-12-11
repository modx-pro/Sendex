<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/TestableSubscribeCsrf.php';

class SubscribeCsrfTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $this->modx->options['site_id'] = 'test-site-id';
        TestableSubscribeCsrf::reset();
    }

    protected function tearDown(): void
    {
        TestableSubscribeCsrf::reset();
        $_COOKIE = array();
    }

    public function testIsRequiredUsesSnippetOverrideAndSetting()
    {
        $this->modx->options['sendex_csrf_protect'] = false;

        $this->assertTrue(TestableSubscribeCsrf::isRequired($this->modx, array('csrfProtect' => '1')));
        $this->assertFalse(TestableSubscribeCsrf::isRequired($this->modx, array('csrfProtect' => '0')));
        $this->assertFalse(TestableSubscribeCsrf::isRequired($this->modx, array()));
    }

    public function testIsRequiredDefaultsToTrueWhenSettingMissing()
    {
        unset($this->modx->options['sendex_csrf_protect']);

        $this->assertTrue(TestableSubscribeCsrf::isRequired($this->modx, array()));
    }

    public function testEmptySnippetOverrideFallsBackToSetting()
    {
        $this->modx->options['sendex_csrf_protect'] = false;

        $this->assertFalse(TestableSubscribeCsrf::isRequired($this->modx, array('csrfProtect' => '')));
        $this->assertFalse(TestableSubscribeCsrf::isRequired($this->modx, array('csrfProtect' => '0')));
        $this->assertTrue(TestableSubscribeCsrf::isRequired($this->modx, array('csrfProtect' => '1')));
    }

    public function testSessionTokenRoundTrip()
    {
        TestableSubscribeCsrf::$sessionActive = true;

        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);
        $this->assertSame($token, $_SESSION[TestableSubscribeCsrf::SESSION_KEY]);
        $this->assertArrayNotHasKey(TestableSubscribeCsrf::COOKIE_KEY, TestableSubscribeCsrf::$writtenCookies);
        $this->assertTrue(TestableSubscribeCsrf::isValid($token, $this->modx));
        $this->assertFalse(TestableSubscribeCsrf::isValid('wrong', $this->modx));
        $this->assertFalse(TestableSubscribeCsrf::isValid('', $this->modx));
        $this->assertFalse(TestableSubscribeCsrf::isValid(null, $this->modx));
    }

    public function testNoSessionFallsBackToSignedCookie()
    {
        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $token);
        $this->assertSame(
            $token,
            TestableSubscribeCsrf::$writtenCookies[TestableSubscribeCsrf::COOKIE_KEY]
        );
        $this->assertTrue(TestableSubscribeCsrf::isValid($token, $this->modx));
        $this->assertFalse(TestableSubscribeCsrf::isValid('wrong', $this->modx));
    }

    public function testSignedCookieUsesSiteIdPropertyWhenOptionMissing()
    {
        unset($this->modx->options['site_id']);
        $this->modx->site_id = 'property-site-id';

        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $token);
        $this->assertTrue(TestableSubscribeCsrf::isValid($token, $this->modx));
    }

    public function testNullSiteIdPropertyFallsBackToOption()
    {
        $this->assertNull($this->modx->site_id);

        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $token);
        $this->assertTrue(TestableSubscribeCsrf::isValid($token, $this->modx));
    }

    public function testSiteIdPropertyWinsOverOptionForCookieSignature()
    {
        $this->modx->site_id = 'property-site-id';
        $token = TestableSubscribeCsrf::token($this->modx);

        $optionOnly = new FakeModX();
        $optionOnly->options['site_id'] = 'test-site-id';

        $this->assertFalse(TestableSubscribeCsrf::isValid($token, $optionOnly));
    }

    public function testNoSessionReusesCookieToken()
    {
        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertSame($token, TestableSubscribeCsrf::token($this->modx));
        $this->assertCount(1, TestableSubscribeCsrf::$writtenCookies);
    }

    public function testNoSessionReusesCookieTokenWithoutWriteBack()
    {
        // Real setcookie() semantics: writing a cookie does not update the
        // read-side map within the same request. A second widget must still
        // get the first widget's token from the per-request cache, or the
        // first widget's form can never pass CSRF on the first visit (#270).
        TestableSubscribeCsrf::$populateCookiesOnWrite = false;

        $first = TestableSubscribeCsrf::token($this->modx);
        $second = TestableSubscribeCsrf::token($this->modx);

        $this->assertNotSame('', $first);
        $this->assertSame($first, $second);
        $this->assertCount(1, TestableSubscribeCsrf::$writtenCookies);
        $this->assertSame(
            $first,
            TestableSubscribeCsrf::$writtenCookies[TestableSubscribeCsrf::COOKIE_KEY]
        );

        // Once the browser stores the cookie, the token validates.
        TestableSubscribeCsrf::$cookies[TestableSubscribeCsrf::COOKIE_KEY] = $first;
        $this->assertTrue(TestableSubscribeCsrf::isValid($first, $this->modx));
    }

    public function testNoSessionRejectsTamperedOrMissingCookie()
    {
        $token = TestableSubscribeCsrf::token($this->modx);

        TestableSubscribeCsrf::$cookies[TestableSubscribeCsrf::COOKIE_KEY] =
            'deadbeef.' . str_repeat('0', 64);
        $this->assertFalse(TestableSubscribeCsrf::isValid($token, $this->modx));

        unset(TestableSubscribeCsrf::$cookies[TestableSubscribeCsrf::COOKIE_KEY]);
        $this->assertFalse(TestableSubscribeCsrf::isValid($token, $this->modx));
    }

    public function testNoSessionRejectsSubmittedValueThatDiffersFromCookie()
    {
        TestableSubscribeCsrf::token($this->modx);

        $this->assertFalse(TestableSubscribeCsrf::isValid('nonce.signature', $this->modx));
    }

    public function testNoSessionLogsWarningOnce()
    {
        TestableSubscribeCsrf::token($this->modx);
        TestableSubscribeCsrf::token($this->modx);

        $warnings = $this->logMessages(modX::LOG_LEVEL_WARN);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('PHP session is not active', $warnings[0]);
    }

    public function testMissingSiteIdFailsClosedAndLogsError()
    {
        unset($this->modx->options['site_id']);

        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertSame('', $token);
        $this->assertArrayNotHasKey(TestableSubscribeCsrf::COOKIE_KEY, TestableSubscribeCsrf::$writtenCookies);
        $this->assertFalse(TestableSubscribeCsrf::isValid('nonce.signature', $this->modx));

        $errors = $this->logMessages(modX::LOG_LEVEL_ERROR);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('site_id is empty', $errors[0]);
    }

    public function testUnwritableCookieLogsErrorAndFailsClosed()
    {
        TestableSubscribeCsrf::$writeCookies = false;

        $token = TestableSubscribeCsrf::token($this->modx);

        $this->assertNotSame('', $token);
        $this->assertArrayNotHasKey(TestableSubscribeCsrf::COOKIE_KEY, TestableSubscribeCsrf::$writtenCookies);
        $this->assertFalse(TestableSubscribeCsrf::isValid($token, $this->modx));

        // Without a delivered cookie no token can validate: fail closed
        // on every issuance attempt in the same request too (#270).
        $again = TestableSubscribeCsrf::token($this->modx);
        $this->assertNotSame('', $again);
        $this->assertFalse(TestableSubscribeCsrf::isValid($again, $this->modx));

        $errors = $this->logMessages(modX::LOG_LEVEL_ERROR);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Could not write the CSRF cookie', $errors[0]);
    }

    public function testCookieTokenRemainsValidWhenSessionStarts()
    {
        $token = TestableSubscribeCsrf::token($this->modx);
        TestableSubscribeCsrf::$sessionActive = true;

        $this->assertTrue(TestableSubscribeCsrf::isValid($token, $this->modx));
    }

    public function testSecureFlagDetectsHttpsFromServerProxyAndSiteUrl()
    {
        $keys = array('HTTPS', 'HTTP_X_FORWARDED_PROTO');
        $had = array();
        $old = array();
        foreach ($keys as $key) {
            $had[$key] = array_key_exists($key, $_SERVER);
            $old[$key] = $had[$key] ? $_SERVER[$key] : null;
            unset($_SERVER[$key]);
        }

        try {
            $this->assertFalse(TestableSubscribeCsrf::isHttpsRequest($this->modx));

            $_SERVER['HTTPS'] = 'on';
            $this->assertTrue(TestableSubscribeCsrf::isHttpsRequest($this->modx));

            $_SERVER['HTTPS'] = 'off';
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
            $this->assertTrue(TestableSubscribeCsrf::isHttpsRequest($this->modx));

            unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
            $this->modx->options['site_url'] = 'https://example.com/';
            $this->assertTrue(TestableSubscribeCsrf::isHttpsRequest($this->modx));

            $this->modx->options['site_url'] = 'http://example.com/';
            $this->assertFalse(TestableSubscribeCsrf::isHttpsRequest($this->modx));
        } finally {
            foreach ($keys as $key) {
                if ($had[$key]) {
                    $_SERVER[$key] = $old[$key];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    /**
     * @param int $level
     * @return string[]
     */
    private function logMessages($level)
    {
        $messages = array();
        foreach ($this->modx->logs as $row) {
            if ($row[0] === $level) {
                $messages[] = $row[1];
            }
        }

        return $messages;
    }
}
