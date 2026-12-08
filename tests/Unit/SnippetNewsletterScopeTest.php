<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2)
    . '/core/components/sendex/model/sendex/sxsubscribeajaxresponse.class.php';

class SnippetNewsletterScopeTest extends TestCase
{
    protected function setUp(): void
    {
        sxSubscribeAjaxResponse::resetCodeUnsubscribeHandlingClaim();
    }

    public function testMatchesNewsletterWhenHiddenFieldMissing()
    {
        $this->assertTrue(sxSubscribeAjaxResponse::matchesNewsletter(1, array(
            'sx_action' => 'subscribe',
        )));
    }

    public function testMatchesNewsletterWhenHiddenFieldMatches()
    {
        $this->assertTrue(sxSubscribeAjaxResponse::matchesNewsletter(5, array(
            'newsletter_id' => '5',
            'sx_action' => 'subscribe',
        )));
    }

    public function testSkipsWhenHiddenFieldTargetsAnotherNewsletter()
    {
        $this->assertFalse(sxSubscribeAjaxResponse::matchesNewsletter(1, array(
            'newsletter_id' => '2',
            'sx_action' => 'subscribe',
        )));
    }

    public function testMatchesRequestRequiresWidgetKeyWhenSet()
    {
        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, 'instant', array(
            'newsletter_id' => '1',
            'sendex_widget_key' => 'instant',
        )));
        $this->assertFalse(sxSubscribeAjaxResponse::matchesRequest(1, 'instant', array(
            'newsletter_id' => '1',
            'sendex_widget_key' => 'confirm',
        )));
        $this->assertFalse(sxSubscribeAjaxResponse::matchesRequest(1, 'instant', array(
            'newsletter_id' => '1',
            'sx_action' => 'subscribe',
        )));
    }

    public function testEmailLinkWithoutWidgetKeyHandledByAnyInstance()
    {
        $request = array(
            'newsletter_id' => '1',
            'sx_action' => 'unsubscribe',
            'code' => 'abc',
        );

        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, '', $request));
        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, 'unsubscribe', $request));
    }

    public function testCodeUnsubscribeWithWidgetKeyStillMatchesThatWidget()
    {
        $request = array(
            'newsletter_id' => '1',
            'sx_action' => 'unsubscribe',
            'code' => 'abc',
            'sendex_widget_key' => 'unsubscribe',
        );

        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, 'unsubscribe', $request));
        $this->assertFalse(sxSubscribeAjaxResponse::matchesRequest(1, 'instant', $request));
    }

    public function testMatchesRequestUsesNewsletterIdNotSubscriberId()
    {
        $request = array(
            'newsletter_id' => '5',
            'sx_action' => 'subscribe',
        );

        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(5, '', $request));
        $this->assertFalse(sxSubscribeAjaxResponse::matchesRequest(42, '', $request));
    }

    public function testCodeUnsubscribeIgnoresSnippetNewsletterId()
    {
        $request = array(
            'newsletter_id' => '2',
            'sx_action' => 'unsubscribe',
            'code' => 'abc123',
        );

        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, '', $request));
        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(1, 'widget', $request));
    }

    public function testFormUnsubscribeWithoutCodeStillRequiresNewsletterMatch()
    {
        $request = array(
            'newsletter_id' => '2',
            'sx_action' => 'unsubscribe',
        );

        $this->assertFalse(sxSubscribeAjaxResponse::matchesRequest(1, '', $request));
        $this->assertTrue(sxSubscribeAjaxResponse::matchesRequest(2, '', $request));
    }

    public function testSnippetBypassesInactiveCheckForCodeUnsubscribe()
    {
        $snippet = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );

        $this->assertStringContainsString(
            'sxSubscribeAjaxResponse::isCodeUnsubscribeRequest',
            $snippet
        );
        $this->assertStringContainsString(
            '&& !$isCodeUnsubscribeRequest) {',
            $snippet
        );
        $this->assertStringContainsString(
            'claimCodeUnsubscribeHandling',
            $snippet
        );
        $this->assertStringContainsString("sendex_newsletter_err_disabled", $snippet);
    }

    public function testCodeUnsubscribeHandlingClaimedOncePerRequest()
    {
        $this->assertTrue(sxSubscribeAjaxResponse::claimCodeUnsubscribeHandling());
        $this->assertFalse(sxSubscribeAjaxResponse::claimCodeUnsubscribeHandling());
        sxSubscribeAjaxResponse::resetCodeUnsubscribeHandlingClaim();
        $this->assertTrue(sxSubscribeAjaxResponse::claimCodeUnsubscribeHandling());
    }
}
