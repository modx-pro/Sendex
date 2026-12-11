<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscriberegistry.class.php';

class SubscribeRegistryTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testRemainingTtlUsesExpiresMeta(): void
    {
        $ttl = sxSubscribeRegistry::remainingTtl(array(
            '_expires' => time() + 90,
        ));
        $this->assertLessThanOrEqual(90, $ttl);
        $this->assertGreaterThanOrEqual(88, $ttl);
    }

    public function testRemainingTtlFallsBackToDefault(): void
    {
        $this->assertSame(
            sxSubscribeRegistry::DEFAULT_TTL,
            sxSubscribeRegistry::remainingTtl(array('email' => 'a@example.com'))
        );
    }

    public function testRemainingTtlMinimumIsOne(): void
    {
        $this->assertSame(
            1,
            sxSubscribeRegistry::remainingTtl(array('_expires' => time() - 10))
        );
    }

    public function testStoreAndConsumeRoundtrip(): void
    {
        $stored = sxSubscribeRegistry::store(
            $this->modx,
            'hash1',
            array('email' => 'a@example.com'),
            120
        );
        $entry = sxSubscribeRegistry::consume($this->modx, 'hash1');

        $this->assertTrue($stored);
        $this->assertIsArray($entry);
        $this->assertSame('a@example.com', $entry['email']);
        $this->assertArrayHasKey('_expires', $entry);
    }

    public function testFlashNonceIsSingleUse(): void
    {
        $this->assertTrue(sxSubscribeRegistry::storeFlash($this->modx, 'nonce1', 60));
        $this->assertNotNull(sxSubscribeRegistry::consumeFlash($this->modx, 'nonce1'));
        $this->assertNull(sxSubscribeRegistry::consumeFlash($this->modx, 'nonce1'));
    }

    public function testConsumeAtSerializesSameKeyConsumers(): void
    {
        // modDbRegister::read() selects before it deletes, so parallel
        // consumers of one hash/nonce must be serialized by a per-key lock
        // or both can replay it (#272). The in-memory stub cannot reproduce
        // the race, so pin the lock in the consume path by contract.
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscriberegistry.class.php'
        );
        $start = strpos($source, 'function consumeAt(');
        $end = strpos($source, 'public static function restore(');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $body = substr($source, $start, $end - $start);

        $this->assertStringContainsString('acquireConsumeLock($path . $hash)', $body);
        $this->assertStringContainsString('finally', $body);
        $this->assertStringContainsString('releaseConsumeLock($lock)', $body);
    }

    public function testConfirmRateLimitTouchAndCheck(): void
    {
        $this->assertFalse(sxSubscribeRegistry::isConfirmRateLimited($this->modx, 'a@example.com', 60));
        sxSubscribeRegistry::touchConfirmRateLimit($this->modx, 'a@example.com', 60);
        $this->assertTrue(sxSubscribeRegistry::isConfirmRateLimited($this->modx, 'a@example.com', 60));
    }

    public function testConfirmRateLimitClaimAndRelease(): void
    {
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
        $owner = sxSubscribeRegistry::lastClaimToken();
        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));

        sxSubscribeRegistry::releaseConfirmRateLimit(
            $this->modx,
            'a@example.com',
            0,
            '',
            $owner
        );

        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
    }

    public function testReleaseWithOwnerTokenOnlyRemovesOwnEntry(): void
    {
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
        $owner = sxSubscribeRegistry::lastClaimToken();
        $this->assertNotSame('', $owner);

        // A foreign/late release with a non-matching owner must not free
        // the window (#271).
        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com', 0, '', 'not-the-owner');
        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));

        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com', 0, '', $owner);
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
    }

    public function testLateReleaseDoesNotDeleteSuccessorEntry(): void
    {
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
        $firstOwner = sxSubscribeRegistry::lastClaimToken();
        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com', 0, '', $firstOwner);

        // Successor claims the freed window; the predecessor's late release
        // (e.g. SMTP slower than the window) must not delete it (#271).
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com', 0, '', $firstOwner);

        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
    }

    public function testEmptyOwnerReleaseDoesNotDeleteOwnedEntry(): void
    {
        // A legacy/empty-owner release (e.g. a window=0 claim in another
        // request) must never delete an entry minted by a real claim (#271).
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));

        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com');

        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));
    }

    public function testClaimRollsBackEmailWindowWhenIpTouchFails(): void
    {
        // Registry send fails only for the IP entry: the claim must deny
        // without leaving the email window burned (#307).
        $this->modx->failRegisterSendForKey = 'ip:';

        $this->assertFalse(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 0, '203.0.113.5')
        );

        $this->modx->failRegisterSendForKey = '';
        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60),
            'email window must have been rolled back, not left claimed by the failed attempt'
        );
    }

    public function testRateLimitRestoreRetriesOnceOnTransientFailure(): void
    {
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60));

        // The consume/restore inside the check hits one transient failure.
        $this->modx->failNextRegisterSends = 1;
        $this->assertTrue(sxSubscribeRegistry::isConfirmRateLimited($this->modx, 'a@example.com', 60));
        $this->assertTrue(
            sxSubscribeRegistry::isConfirmRateLimited($this->modx, 'a@example.com', 60),
            'window entry must survive a single transient restore failure'
        );
    }

    public function testConfirmRateLimitIsPerNewsletter(): void
    {
        $this->assertTrue(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1));
        $this->assertFalse(sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1));
        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 2),
            'Another newsletter must not be blocked by the first one'
        );
    }

    public function testConfirmRateLimitBlocksSecondAddressFromSameIp(): void
    {
        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1, '203.0.113.5')
        );
        $this->assertFalse(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'b@example.com', 60, 1, '203.0.113.5')
        );
        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'b@example.com', 60, 1, '203.0.113.6'),
            'Another IP must not be blocked'
        );
    }

    public function testParallelClaimOnlyOneWins(): void
    {
        $first = sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'race@example.com', 60, 1);
        $second = sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'race@example.com', 60, 1);

        $this->assertTrue($first);
        $this->assertFalse($second);
    }

    public function testConfirmRateLimitIpWindowIsPerNewsletter(): void
    {
        $ip = '203.0.113.5';

        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1, $ip)
        );
        $this->assertFalse(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'b@example.com', 60, 1, $ip),
            'Another address from the same IP must stay limited for the same newsletter'
        );
        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'b@example.com', 60, 2, $ip),
            'The IP window of one newsletter must not block another newsletter'
        );
    }

    public function testReleaseConfirmRateLimitAlsoReleasesIpWindow(): void
    {
        $ip = '203.0.113.5';

        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1, $ip)
        );
        $owner = sxSubscribeRegistry::lastClaimToken();
        $this->assertFalse(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1, $ip)
        );

        sxSubscribeRegistry::releaseConfirmRateLimit($this->modx, 'a@example.com', 1, $ip, $owner);

        $this->assertTrue(
            sxSubscribeRegistry::claimConfirmRateLimit($this->modx, 'a@example.com', 60, 1, $ip),
            'A retry after a failed activation email must be accepted'
        );
    }

    public function testConfirmRateLimitLockIsSharedByIp(): void
    {
        $method = new ReflectionMethod('sxSubscribeRegistry', 'rateLimitLockKeys');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        $first = $method->invoke(null, 'a@example.com', 1, '203.0.113.5');
        $second = $method->invoke(null, 'b@example.com', 1, '203.0.113.5');
        $otherNewsletter = $method->invoke(null, 'b@example.com', 2, '203.0.113.5');
        $otherIp = $method->invoke(null, 'b@example.com', 1, '203.0.113.6');

        $this->assertNotSame($first[0], $second[0], 'The address lock stays per address');
        $this->assertSame(
            $first[1],
            $second[1],
            'Parallel claims from one IP must serialize on the same IP lock'
        );
        $this->assertNotSame($first[1], $otherNewsletter[1], 'Another newsletter must not serialize');
        $this->assertNotSame($first[1], $otherIp[1], 'Another IP must not serialize');
    }
}
