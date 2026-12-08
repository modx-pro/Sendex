<?php

use PHPUnit\Framework\TestCase;

/**
 * Contract test for PRG (Post/Redirect/Get) after non-AJAX subscribe actions
 * (issue #128).
 *
 * The snippet source is asserted rather than executed, because executing it
 * requires a full MODX context (newsletter object, chunks, placeholders, etc.).
 * Contract:
 * - non-AJAX handled request -> sendRedirect with a signed sx_flash token
 * - flash restore only trusts the signed token for the matching newsletter/widget
 * - AJAX handled request -> no redirect (JSON via sxSubscribeAjaxResponse::send)
 */
class SnippetPrgRedirectContractTest extends TestCase
{
    private $source;

    protected function setUp(): void
    {
        $this->source = file_get_contents(
            dirname(__DIR__, 2)
            . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );
    }

    public function testSnippetRedirectsNonAjaxHandledRequest()
    {
        $isAjax = true; // ensures the searched snippet expression ! $isAjax is defined
        $notAjax = '!' . '$isAjax';
        $this->assertStringContainsString('sendRedirect(', $this->source);
        $this->assertStringContainsString('$modx->makeUrl(', $this->source);
        $this->assertStringContainsString($notAjax, $this->source);
        $this->assertStringContainsString('$handlesRequest', $this->source);
        $this->assertStringContainsString('sxSubscribeFlash::encode', $this->source);
        $this->assertStringContainsString("unset(\$params['sx_action'])", $this->source);
    }

    public function testRedirectCarriesSignedFlashInsteadOfRawParams()
    {
        $this->assertStringContainsString('$params[' . "'sx_flash'" . '] = $flashToken', $this->source);
        $this->assertStringNotContainsString('$params[' . "'sx_message'" . '] =', $this->source);
        $this->assertStringNotContainsString('$params[' . "'sx_class'" . '] =', $this->source);
        $this->assertStringNotContainsString('$params[' . "'sx_error'" . '] =', $this->source);
        $this->assertStringContainsString('$params[' . "'sx_subscribed'" . '],', $this->source);
        $this->assertStringContainsString('$params[' . "'sx_confirmed'" . '],', $this->source);
        $this->assertStringContainsString('$params[' . "'sx_unsubscribed'" . '],', $this->source);
    }

    public function testSnippetRestoresSignedFlashOnlyForMatchingInstance()
    {
        $this->assertStringContainsString(
            'sxSubscribeFlash::restore($modx, $_GET, $newsletterId, $widgetKey)',
            $this->source
        );
        $this->assertStringNotContainsString("sx_message', \$_GET", $this->source);
        $this->assertStringNotContainsString("sx_class', \$_GET", $this->source);
        $this->assertStringNotContainsString("\$_GET['sx_error']", $this->source);
        $this->assertStringNotContainsString("\$_GET['sx_subscribed']", $this->source);
        $this->assertStringNotContainsString("\$_GET['sx_confirmed']", $this->source);
        $this->assertStringNotContainsString("\$_GET['sx_unsubscribed']", $this->source);
        $this->assertStringContainsString('htmlspecialchars(', $this->source);
        $this->assertStringContainsString('$allowedClasses', $this->source);
    }

    public function testSnippetKeepsAjaxResponseForAjaxRequests()
    {
        $isAjax = true; // ensures the searched snippet expression ! $isAjax is defined
        $notAjax = '!' . '$isAjax';
        $this->assertStringContainsString($notAjax, $this->source);
        $this->assertStringContainsString('sxSubscribeAjaxResponse::send', $this->source);
    }

    public function testSnippetConfirmsUnsubscribeOnGetInsteadOfRemoving()
    {
        $this->assertStringContainsString('sxUnsubscribeRequest::mode', $this->source);
        $this->assertStringContainsString('sxUnsubscribeFlow::handle', $this->source);
        $this->assertStringContainsString("unsubscribeResult['confirm']", $this->source);
        $this->assertStringContainsString('sendex_unsubscribe_require_confirm', $this->source);
        $this->assertStringContainsString('$showUnsubscribeConfirm', $this->source);
        $this->assertStringContainsString('!$showUnsubscribeConfirm', $this->source);
    }

    public function testSnippetReturnsStringWhenResourceMissing()
    {
        $this->assertStringContainsString('Cannot redirect: $modx->resource is null', $this->source);
        $this->assertMatchesRegularExpression(
            '/Cannot redirect: \$modx->resource is null\'\s*\);\s*}\s*else\s*\{/',
            $this->source
        );
        $this->assertStringNotContainsString('return $output ?? $placeholders;', $this->source);
    }
}
