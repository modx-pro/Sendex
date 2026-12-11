<?php

use PHPUnit\Framework\TestCase;

/**
 * Contract tests for mgr grid selection mixin (#68 / #60).
 */
class MgrGridSelectionContractTest extends TestCase
{
    public function testUtilsExposeSelectionHelpers()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/misc/utils.js'
        );

        $this->assertStringContainsString('Sendex.utils.getSelectedIds', $source);
        $this->assertStringContainsString('Sendex.utils.requireSelectedIds', $source);
        $this->assertStringContainsString('Sendex.grid.SelectionMixin', $source);
        $this->assertStringContainsString('return ids.length > 0 ? ids : null', $source);
        $this->assertStringContainsString('grid.menu.record', $source);
        $this->assertStringContainsString("e.getTarget('button')", $source);
        $this->assertStringContainsString("getAttribute('data-action')", $source);
        $this->assertStringContainsString('findRowIndex', $source);
        $this->assertStringContainsString('data-action="', $source);
    }

    public function testOnAjaxDetachesOnCompleteAndException()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/misc/utils.js'
        );

        $this->assertStringContainsString("Ext.Ajax.on('requestexception'", $source);
        $this->assertStringContainsString("Ext.Ajax.un('beforerequest'", $source);
        $this->assertStringContainsString("Ext.Ajax.un('requestcomplete'", $source);
        $this->assertStringContainsString("Ext.Ajax.un('requestexception'", $source);
        $this->assertStringContainsString('Sendex.utils.confirmAjax', $source);
        $this->assertStringContainsString('Sendex.utils.confirmAjax(this.getEl()', $source);
        $this->assertStringNotContainsString('Sendex.utils.beforerequest', $source);
        $this->assertStringNotContainsString('Sendex.utils.requestcomplete', $source);

        // confirmWithSelection must arm mask only after Yes via confirmAjax (#162).
        if (
            !preg_match(
                '/confirmWithSelection:\s*function\s*\([^)]*\)\s*\{(.*?)\}(?=\s*,\s*ajaxWithSelection)/s',
                $source,
                $match
            )
        ) {
            $this->fail('confirmWithSelection body not found');
        }
        $this->assertStringContainsString('confirmAjax', $match[1]);
        $this->assertStringNotContainsString('onAjax', $match[1]);
        $this->assertStringNotContainsString('MODx.msg.confirm', $match[1]);
    }

    public function testConfirmDialogsUseConfirmAjaxNotPreArmedOnAjax()
    {
        $base = dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/';
        $files = array(
            'queues.grid.js' => array('removeAll', 'confirmCreateQueues'),
        );

        foreach ($files as $file => $methods) {
            $source = file_get_contents($base . $file);
            $this->assertStringNotContainsString('MODx.msg.confirm', $source, $file);
            foreach ($methods as $method) {
                $this->assertMatchesRegularExpression(
                    '/' . preg_quote($method, '/') . '\s*:\s*function[\s\S]*?confirmAjax/',
                    $source,
                    $file . '::' . $method
                );
            }
        }
    }

    public function testBatchedSendConfirmsBeforeStartingLoop()
    {
        $base = dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/';
        $files = array(
            'queues.grid.js' => array('sendAll'),
            'newsletters.grid.js' => array('sendNewsletter', 'sendToSubscribers'),
        );

        foreach ($files as $file => $methods) {
            $source = file_get_contents($base . $file);
            foreach ($methods as $method) {
                $this->assertMatchesRegularExpression(
                    '/' . preg_quote($method, '/') . '\s*:\s*function[\s\S]*?confirmBatches/',
                    $source,
                    $file . '::' . $method
                );
            }
        }
    }

    public function testGridsUseSelectionMixinAndDropLocalCopyPaste()
    {
        $base = dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/';
        $files = array(
            'newsletters.grid.js',
            'queues.grid.js',
        );

        foreach ($files as $file) {
            $source = file_get_contents($base . $file);
            $this->assertStringContainsString('Sendex.grid.SelectionMixin', $source, $file);
            $this->assertStringNotContainsString('_getSelectedIds', $source, $file);
            $this->assertStringContainsString('confirmWithSelection', $source, $file);
            $this->assertStringNotContainsString('elem.nodeName == \'BUTTON\'', $source, $file);
            $this->assertStringNotContainsString(
                '}, Sendex.grid.SelectionMixin);',
                $source,
                $file . ' must close Ext.extend(Ext.apply(...)) with ));'
            );
            $this->assertGreaterThan(
                0,
                preg_match_all('/}, Sendex\.grid\.SelectionMixin\)\);/', $source),
                $file
            );
        }
    }

    public function testBatchProcessorsRejectEmptyIds()
    {
        $base = dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/';
        $files = array(
            'newsletter/remove.class.php',
            'newsletter/enable.class.php',
            'newsletter/disable.class.php',
            'newsletter/subscriber/remove.class.php',
            'queue/remove.class.php',
            'queue/send.class.php',
        );

        foreach ($files as $file) {
            $source = file_get_contents($base . $file);
            $this->assertStringContainsString('requireIds(', $source, $file);
        }
    }

    public function testSelectionEmptyLexiconExists()
    {
        $en = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/lexicon/en/default.inc.php'
        );
        $ru = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/lexicon/ru/default.inc.php'
        );

        $this->assertStringContainsString('sendex_selection_err_ns', $en);
        $this->assertStringContainsString('sendex_selection_err_ns', $ru);
    }

    public function testNewsletterGridRenderersEscapeImageAndCloseSpanTags()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );

        $this->assertStringContainsString("'</span>'", $source);
        $this->assertStringContainsString(
            "return '<img src=\"' + Sendex.utils.escapeHtmlAttr(val) + '\" alt=\"\" height=\"50\" />';",
            $source
        );

        $utils = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/misc/utils.js'
        );
        $this->assertStringContainsString('Sendex.utils.escapeHtmlAttr = function(value)', $utils);
        $this->assertStringContainsString(".replace(/\"/g, '&quot;')", $utils);
    }

    public function testNewsletterGridTemplateRendererEscapesHtml()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );

        $this->assertStringContainsString('Ext.util.Format.htmlEncode(String(val))', $source);
        $this->assertStringContainsString("Ext.util.Format.htmlEncode(String(row.data['templatename']))", $source);
        $this->assertStringNotContainsString("val = '<sup>(' + val + ')</sup> ' + row.data['templatename'];", $source);
        $this->assertStringContainsString("return name ? '<sup>(' + id + ')</sup> ' + name : id;", $source);
    }

    public function testRunBatchesFailureMergesBatchAndFinishes()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/misc/utils.js'
        );

        // Extract the failure listener body of runBatches.
        if (
            !preg_match(
                '/failure:\s*\{fn:\s*function\(r\)\s*\{(.*?)\}, scope: this\}/s',
                $source,
                $match
            )
        ) {
            $this->fail('runBatches failure listener not found');
        }
        $failureBody = $match[1];

        // A failed batch may already have sent rows: its object must be
        // merged into the totals and the normal finish path (which calls
        // onComplete -> grid refresh) must still run (#268).
        $this->assertStringContainsString('mergeBatch(', $failureBody);
        $this->assertStringContainsString('r.object', $failureBody);
        $this->assertStringContainsString('stopped = true;', $failureBody);
        $this->assertStringContainsString('finish();', $failureBody);
        // Merge must happen before finish so onComplete sees the totals.
        $this->assertLessThan(
            strpos($failureBody, 'finish();'),
            strpos($failureBody, 'mergeBatch(')
        );
        // No second MODx.msg.status here: it would overwrite the totals
        // toast from onComplete; core alerts the error itself.
        $this->assertStringNotContainsString('MODx.msg.status({', $failureBody);
    }
}
