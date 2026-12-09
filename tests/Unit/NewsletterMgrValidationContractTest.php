<?php

use PHPUnit\Framework\TestCase;

/**
 * Manager-side contract for newsletter validation (#185).
 */
class NewsletterMgrValidationContractTest extends TestCase
{
    /**
     * @return string
     */
    private function gridSource()
    {
        return file_get_contents(
            dirname(__DIR__, 2) . '/assets/components/sendex/js/mgr/widgets/newsletters.grid.js'
        );
    }

    public function testTemplateComboIsNotEditable()
    {
        $source = $this->gridSource();

        $this->assertStringNotContainsString("xtype: 'modx-combo-template',editable:true", $source);
        $this->assertSame(2, substr_count($source, "xtype: 'modx-combo-template',editable:false"));
    }

    public function testSenderFieldsUseEmailVtype()
    {
        $source = $this->gridSource();

        $this->assertSame(
            2,
            substr_count(
                $source,
                "name: 'email_from',id: 'sendex-'+this.ident+'-email_from',anchor: '100%',vtype: 'email'"
            )
        );
        $this->assertSame(
            2,
            substr_count(
                $source,
                "name: 'email_reply',id: 'sendex-'+this.ident+'-email_reply',anchor: '100%',vtype: 'email'"
            )
        );
    }

    public function testNameFieldMatchesSchemaLimit()
    {
        $source = $this->gridSource();

        $this->assertSame(
            2,
            substr_count($source, "name: 'name',id: 'sendex-'+this.ident+'-name',anchor: '100%',maxLength: 100")
        );
    }

    public function testSendFromWindowIsBlockedForUnsavedChanges()
    {
        $source = $this->gridSource();

        $this->assertMatchesRegularExpression(
            '/sendToSubscribers:\s*function\s*\(\)\s*\{\s*if \(this\.fp\.getForm\(\)\.isDirty\(\)\)'
            . '[\s\S]*?sendex_newsletter_save_first[\s\S]*?confirmBatches/',
            $source
        );
        $this->assertMatchesRegularExpression(
            '/trackResetOnLoad = true;[\s\S]*?\.setValues\(r\.object\)/',
            $source
        );
    }

    public function testSaveRebaselinesFormSoSendIsNotBlocked()
    {
        $source = $this->gridSource();

        // The update window's save success listener must re-baseline the form (#253).
        $this->assertMatchesRegularExpression(
            '/success:\s*\{fn:function\(\)\s*\{\s*'
            . 'this\.windows\.updateNewsletter\.syncOriginalValues\(\);\s*'
            . 'this\.refresh\(\);/',
            $source
        );
        // Re-baseline uses trackResetOnLoad so isDirty() turns false after save.
        $this->assertMatchesRegularExpression(
            '/syncOriginalValues:\s*function\s*\(\)\s*\{\s*'
            . 'var form = this\.fp\.getForm\(\);\s*'
            . 'form\.trackResetOnLoad = true;\s*'
            . 'form\.setValues\(form\.getValues\(\)\);/',
            $source
        );
    }

    public function testImageRendererKeepsAbsoluteUrlsAndUsesBaseUrlForRelativeOnes()
    {
        $source = $this->gridSource();

        $this->assertStringContainsString("if (!/^(https?:)?\\/\\//.test(val) && val.substr(0,1) != '/')", $source);
        $this->assertStringContainsString('MODx.config.base_url', $source);
        $this->assertStringNotContainsString("val = '/' + val;", $source);
        $this->assertStringContainsString(
            "return '<img src=\"' + Sendex.utils.escapeHtmlAttr(val) + '\" alt=\"\" height=\"50\" />';",
            $source
        );
    }

    public function testValidationLexiconKeysExistInBothLanguages()
    {
        $keys = array(
            'sendex_newsletter_err_template_nf',
            'sendex_newsletter_err_name_long',
            'sendex_newsletter_err_email_invalid',
            'sendex_newsletter_save_first',
        );
        $lexicons = array(
            'en' => file_get_contents(
                dirname(__DIR__, 2) . '/core/components/sendex/lexicon/en/default.inc.php'
            ),
            'ru' => file_get_contents(
                dirname(__DIR__, 2) . '/core/components/sendex/lexicon/ru/default.inc.php'
            ),
        );

        foreach ($lexicons as $language => $source) {
            foreach ($keys as $key) {
                $this->assertStringContainsString("'$key'", $source, $language . ': ' . $key);
            }
        }
    }
}
