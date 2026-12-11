<?php

use PHPUnit\Framework\TestCase;

class SnippetSubscribeConfirmContractTest extends TestCase
{
    public function testSnippetUsesSubscribeGuestAndConfirmHelper()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString('sxSubscribeConfirm::isRequired', $source);
        $this->assertStringContainsString('sxSubscribeConfirm::rateLimitSeconds', $source);
        $this->assertStringContainsString('sxSubscribeCsrf::isRequired', $source);
        $this->assertStringContainsString('sxSubscribeCsrf::isValid', $source);
        $this->assertStringContainsString('sxSubscribeCsrf::token($modx)', $source);
        $this->assertStringContainsString("array('subscribe', 'unsubscribe')", $source);
        $this->assertStringContainsString('$isCodeUnsubscribeRequest', $source);
        $this->assertStringNotContainsString("&& \$method === 'POST'", $source);
        $this->assertStringContainsString('subscribeGuest(', $source);
        $this->assertStringContainsString(
            '$isAuthenticated ? (int) $modx->user->id : 0',
            $source
        );
        $this->assertStringNotContainsString(
            "subscribeGuest(\n                        \$email,\n                        \$modx->user->id,",
            $source
        );
        $this->assertStringNotContainsString('->checkEmail(', $source);
        $this->assertStringNotContainsString("urldecode(\$_REQUEST['email'])", $source);
        $this->assertStringNotContainsString("htmlentities(strip_tags(", $source);
        $this->assertStringContainsString("trim((string) \$modx->getOption('email', \$_REQUEST, ''))", $source);
    }

    public function testSnippetRejectsSubscribeWithoutValidCsrfRegardlessOfMethod()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString('$mustValidateCsrf = $csrfRequired', $source);
        $this->assertStringContainsString("array('subscribe', 'unsubscribe')", $source);
        $this->assertStringContainsString('!$isCodeUnsubscribeRequest', $source);
        $this->assertStringContainsString("!sxSubscribeCsrf::isValid(\$modx->getOption('sendex_csrf', \$_REQUEST, ''), \$modx)", $source);
        $this->assertStringContainsString("sendex_subscribe_err_csrf", $source);
    }

    public function testSnippetRejectsPostSubscribeOrUnsubscribeWithoutValidToken()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString('$mustValidateCsrf = $csrfRequired', $source);
        $this->assertStringContainsString("array('subscribe', 'unsubscribe')", $source);
        $this->assertStringContainsString("!sxSubscribeCsrf::isValid(\$modx->getOption('sendex_csrf', \$_REQUEST, ''), \$modx)", $source);
        $this->assertStringContainsString("\$placeholders['message'] = \$modx->lexicon('sendex_subscribe_err_csrf');", $source);
        $this->assertStringContainsString("\$placeholders['error'] = 1;", $source);
    }

    public function testSnippetClaimsConfirmRateLimitWithNewsletterAndIp()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        // The unlocked destructive pre-check was removed (#181): the locked claim owns the decision.
        $this->assertStringNotContainsString('$isConfirmRateLimited = $requireConfirm', $source);
        $this->assertStringContainsString('sxSubscribeRegistry::claimConfirmRateLimit(', $source);
        $this->assertStringContainsString('$confirmRateLimit,', $source);
        $this->assertStringContainsString('$newsletterId,', $source);
        $this->assertStringContainsString('$clientIp', $source);
        $this->assertStringContainsString(
            "sxSubscribeRegistry::releaseConfirmRateLimit(\$modx, \$email, \$newsletterId, \$clientIp, \$claimOwner)",
            $source
        );
        // Anonymous guests claim before subscribeGuest() stores any hash,
        // so a denied claim leaves no orphan confirm-hash behind (#271).
        $claimPos = strpos($source, 'sxSubscribeRegistry::claimConfirmRateLimit(');
        $guestPos = strpos($source, '$guestResult = $newsletter->subscribeGuest(');
        $this->assertNotFalse($claimPos);
        $this->assertNotFalse($guestPos);
        $this->assertLessThan($guestPos, $claimPos);
    }

    public function testSnippetDoesNotRevealAlreadySubscribedToGuests()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString('sxSubscribeConfirm::alreadySubscribedOutcome(', $source);
        $this->assertStringContainsString('$clientIp,', $source);
        $this->assertStringContainsString('$isAuthenticated', $source);
        $this->assertStringContainsString("\$alreadyOutcome['subscribed']", $source);

        $start = strpos($source, "\$guestResult['status'] === 'already'");
        $end = strpos($source, "\$guestResult['status'] === 'invalid'");
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $branch = substr($source, $start, $end - $start);

        // The guest branch must not hardcode the membership hint or send mail:
        // the model helper owns the uniform response and the rate limit.
        $this->assertStringNotContainsString('sendex_subscribe_err_already', $branch);
        $this->assertStringNotContainsString('sendEmail', $branch);
    }

    public function testGuestPathPadsTimingAndHidesSmtpFailure()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        // Timing equalization (#273): anonymous confirm-mode responses are
        // padded to a common minimum with jitter, so the already-subscribed
        // branch (no mail render/send) is not distinguishable by TTFB.
        $this->assertStringContainsString('$guestStartedAt = microtime(true);', $source);
        $this->assertStringContainsString('random_int(0, $maxJitterMs)', $source);
        $this->assertStringContainsString('usleep(', $source);
        $this->assertStringContainsString('if ($requireConfirm && !$isAuthenticated) {', $source);

        // A failed confirmation send must not produce a distinct guest-facing
        // error (it would reveal the address was not subscribed yet): the
        // reason goes to the server log, guests get the uniform answer.
        // A broken activation link must be treated as a failed send, not
        // mailed out as success (#308).
        $this->assertStringContainsString('could not build confirmation link', $source);
        // guestSubscribe() never returns rate_limited: the branch was dead.
        $this->assertStringNotContainsString("\$guestResult['status'] === 'rate_limited'", $source);
        $this->assertStringContainsString('confirmation email send failed for newsletter', $source);
        $this->assertStringContainsString('sendex_subscribe_err_email_send', $source);
    }

    public function testConfirmLinkIsPrefetchSafe()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        // GET/HEAD confirm links (mail scanners prefetch them at delivery)
        // must only render the confirmation form; the hash is consumed
        // solely by POST (#274), mirroring the unsubscribe flow (#180).
        $this->assertStringContainsString("if (\$method !== 'POST')", $source);
        $this->assertStringContainsString('$showConfirmForm = true;', $source);
        $this->assertStringContainsString('tpl.Sendex.confirm', $source);
        $this->assertStringContainsString("htmlspecialchars((string) \$_REQUEST['hash'], ENT_QUOTES, 'UTF-8')", $source);

        $confirmCase = strpos($source, "case 'confirm':");
        $executePos = strpos($source, '$newsletter->confirmEmail($_REQUEST', $confirmCase);
        $gatePos = strpos($source, "if (\$method !== 'POST')", $confirmCase);
        $this->assertNotFalse($confirmCase);
        $this->assertNotFalse($executePos);
        $this->assertNotFalse($gatePos);
        $this->assertLessThan($executePos, $gatePos, 'the POST gate must precede confirmEmail execution');

        // The packaged chunk posts the hash back as sx_action=confirm.
        $chunk = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/chunks/chunk.confirm.tpl'
        );
        $this->assertStringContainsString('name="sx_action" value="confirm"', $chunk);
        $this->assertStringContainsString('name="hash" value="[[+hash]]"', $chunk);
        $this->assertStringContainsString('method="post"', $chunk);

        $transport = file_get_contents(
            dirname(__DIR__, 2) . '/_build/data/transport.chunks.php'
        );
        $this->assertStringContainsString("'tpl.Sendex.confirm'", $transport);
    }

    public function testSnippetExemptsCodeUnsubscribeFromCsrf()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString(
            'sxSubscribeAjaxResponse::isCodeUnsubscribeRequest',
            $source
        );
        $this->assertStringContainsString('&& !$isCodeUnsubscribeRequest;', $source);
    }

    public function testGuestEmailExtractionFormulaDoesNotCorruptPlusOrEncodedInput()
    {
        $modx = new FakeModX();
        $previousEmail = array_key_exists('email', $_REQUEST) ? $_REQUEST['email'] : null;
        $hadEmail = array_key_exists('email', $_REQUEST);

        try {
            $_REQUEST['email'] = 'user+tag@example.com';
            $email = trim((string) $modx->getOption('email', $_REQUEST, ''));
            $this->assertSame('user+tag@example.com', $email);

            $_REQUEST['email'] = 'user%2Btag%40example.com';
            $email = trim((string) $modx->getOption('email', $_REQUEST, ''));
            $this->assertSame('user%2Btag%40example.com', $email);

            $_REQUEST['email'] = '  user+tag@example.com  ';
            $email = trim((string) $modx->getOption('email', $_REQUEST, ''));
            $this->assertSame('user+tag@example.com', $email);
        } finally {
            if ($hadEmail) {
                $_REQUEST['email'] = $previousEmail;
            } else {
                unset($_REQUEST['email']);
            }
        }
    }
}
