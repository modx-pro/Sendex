<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2)
    . '/core/components/sendex/model/sendex/sxsubscribeflash.class.php';

class SubscribeFlashTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $this->modx->options['site_id'] = 'test-site-id';
    }

    /**
     * @return array
     */
    private function payload()
    {
        return array(
            'message'      => 'Подписка оформлена',
            'class'        => 'active',
            'error'        => 0,
            'subscribed'   => true,
            'confirmed'    => false,
            'unsubscribed' => false,
        );
    }

    public function testRoundTripRestoresSignedFlash()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');
        $this->assertNotSame('', $token);

        $flash = sxSubscribeFlash::restore(
            $this->modx,
            array('sx_flash' => $token),
            5,
            'instant'
        );

        $this->assertIsArray($flash);
        $this->assertSame('Подписка оформлена', $flash['message']);
        $this->assertSame('active', $flash['class']);
        $this->assertSame(0, $flash['error']);
        $this->assertSame(1, $flash['subscribed']);
        $this->assertSame(0, $flash['confirmed']);
        $this->assertSame(0, $flash['unsubscribed']);
    }

    public function testRoundTripUsesSiteIdPropertyWhenOptionMissing()
    {
        unset($this->modx->options['site_id']);
        $this->modx->site_id = 'property-site-id';

        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');
        $this->assertNotSame('', $token);

        $flash = sxSubscribeFlash::restore(
            $this->modx,
            array('sx_flash' => $token),
            5,
            'instant'
        );

        $this->assertIsArray($flash);
        $this->assertSame('Подписка оформлена', $flash['message']);
    }

    public function testNullSiteIdPropertyFallsBackToOption()
    {
        $this->assertNull($this->modx->site_id);

        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');

        $this->assertNotSame('', $token);
        $this->assertNotNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testSiteIdPropertyWinsOverOption()
    {
        $this->modx->site_id = 'property-site-id';
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');

        $optionOnly = new FakeModX();
        $optionOnly->options['site_id'] = 'test-site-id';

        $this->assertNull(
            sxSubscribeFlash::restore($optionOnly, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testFlashIsScopedToNewsletterAndWidget()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');

        $this->assertNotNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant')
        );
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 6, 'instant')
        );
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'confirm')
        );
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, '')
        );
    }

    public function testEmptyWidgetKeyRoundTrips()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, '');

        $this->assertNotNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, '')
        );
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testRawMessageQueryIsIgnored()
    {
        $request = array(
            'sx_message'        => 'Forged message',
            'sx_class'          => 'active',
            'sx_error'          => '0',
            'sx_subscribed'     => '1',
            'newsletter_id'     => '5',
            'sendex_widget_key' => 'instant',
        );

        $this->assertNull(sxSubscribeFlash::restore($this->modx, $request, 5, 'instant'));
    }

    public function testTamperedPayloadIsRejected()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');
        $parts = explode('.', $token, 2);
        $data = $this->tokenPayload($token);
        $data['message'] = 'Forged message';
        $forged = $this->encodePayload($data) . '.' . $parts[1];

        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $forged), 5, 'instant')
        );
    }

    public function testTokenSignedForAnotherSiteIsRejected()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');

        $otherSite = new FakeModX();
        $otherSite->options['site_id'] = 'another-site-id';

        $this->assertNull(
            sxSubscribeFlash::restore($otherSite, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testMissingSiteIdFailsClosed()
    {
        unset($this->modx->options['site_id']);

        $this->assertSame(
            '',
            sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant')
        );

        $signed = new FakeModX();
        $signed->options['site_id'] = 'test-site-id';
        $token = sxSubscribeFlash::encode($signed, $this->payload(), 5, 'instant');

        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testExpiredAndFutureTokensAreRejected()
    {
        $issuedAt = 1000000;
        // Each token is single-use, so every case gets a fresh one.
        $token = function () use ($issuedAt) {
            return sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant', $issuedAt);
        };

        $this->assertNotNull(
            sxSubscribeFlash::restore(
                $this->modx,
                array('sx_flash' => $token()),
                5,
                'instant',
                $issuedAt + sxSubscribeFlash::TTL
            )
        );
        $this->assertNull(
            sxSubscribeFlash::restore(
                $this->modx,
                array('sx_flash' => $token()),
                5,
                'instant',
                $issuedAt + sxSubscribeFlash::TTL + 1
            )
        );
        $this->assertNotNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token()), 5, 'instant', $issuedAt - 60)
        );
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token()), 5, 'instant', $issuedAt - 61)
        );
    }

    public function testFlashTokenIsSingleUse()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');
        $request = array('sx_flash' => $token);

        $this->assertNotNull(sxSubscribeFlash::restore($this->modx, $request, 5, 'instant'));
        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, $request, 5, 'instant'),
            'A replayed flash URL must not show the message again'
        );
    }

    public function testEncodeFailsWhenRegistrySendFails()
    {
        // storeFlash must propagate the registry failure: issuing a token
        // whose nonce was never persisted would be rejected on restore
        // with no trace anywhere (#272).
        $this->modx->failRegisterSend = true;

        $this->assertFalse(sxSubscribeRegistry::storeFlash($this->modx, 'any-nonce', 60));
        $this->assertSame(
            '',
            sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant')
        );
    }

    public function testFlashWithoutServerSideNonceIsRejected()
    {
        $token = sxSubscribeFlash::encode($this->modx, $this->payload(), 5, 'instant');
        $data = $this->tokenPayload($token);

        // Simulate a token whose registry entry expired or was already consumed.
        sxSubscribeRegistry::consumeFlash($this->modx, $data['nonce']);

        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant')
        );
    }

    public function testMalformedTokensAreRejected()
    {
        $tokens = array(
            '',
            'abc',
            'abc.def',
            '.signature',
            'payload.',
            str_repeat('a', sxSubscribeFlash::MAX_TOKEN_LENGTH + 1),
        );

        foreach ($tokens as $token) {
            $this->assertNull(
                sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant'),
                $token
            );
        }

        $this->assertNull(
            sxSubscribeFlash::restore($this->modx, array('sx_flash' => array('nested')), 5, 'instant')
        );
    }

    public function testLongMessageIsTruncated()
    {
        $token = sxSubscribeFlash::encode(
            $this->modx,
            array('message' => str_repeat('x', sxSubscribeFlash::MAX_MESSAGE_LENGTH + 100)),
            5,
            'instant'
        );

        $flash = sxSubscribeFlash::restore($this->modx, array('sx_flash' => $token), 5, 'instant');

        $this->assertIsArray($flash);
        $this->assertSame(sxSubscribeFlash::MAX_MESSAGE_LENGTH, strlen($flash['message']));
    }

    /**
     * @param string $token
     * @return array
     */
    private function tokenPayload($token)
    {
        $parts = explode('.', $token, 2);
        $padded = strtr($parts[0], '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        return json_decode(base64_decode($padded), true);
    }

    /**
     * @param array $data
     * @return string
     */
    private function encodePayload(array $data)
    {
        return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
    }
}
