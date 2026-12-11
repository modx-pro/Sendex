<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/create.class.php';
require_once dirname(__DIR__, 2) . '/core/components/sendex/processors/mgr/newsletter/update.class.php';

/**
 * Server-side validation of newsletter create/update (#185).
 */
class NewsletterValidationProcessorTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $this->modx->templates[7] = new modTemplate();
    }

    /**
     * @param array $properties
     * @return sxNewsletterCreateProcessor
     */
    private function createProcessor(array $properties)
    {
        return new sxNewsletterCreateProcessor($this->modx, $properties);
    }

    /**
     * @param array $properties
     * @return sxNewsletterUpdateProcessor
     */
    private function updateProcessor(array $properties)
    {
        return new sxNewsletterUpdateProcessor($this->modx, $properties);
    }

    public function testCreateRejectsNameLongerThanSchemaLimit()
    {
        $processor = $this->createProcessor(array(
            'name'     => str_repeat('a', 101),
            'template' => 7,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame('sendex_newsletter_err_name_long:max=100', $processor->errors['name']);
    }

    public function testCreateAcceptsNameAtSchemaLimit()
    {
        $processor = $this->createProcessor(array(
            'name'     => str_repeat('a', 100),
            'template' => 7,
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame(array(), $processor->errors);
    }

    public function testCreateRejectsMissingTemplate()
    {
        $processor = $this->createProcessor(array(
            'name'     => 'Newsletter',
            'template' => 999,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame('sendex_newsletter_err_template_nf', $processor->errors['template']);
    }

    public function testCreateAcceptsExistingTemplate()
    {
        $processor = $this->createProcessor(array(
            'name'     => 'Newsletter',
            'template' => 7,
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertArrayNotHasKey('template', $processor->errors);
    }

    public function testCreateRejectsInvalidSenderEmails()
    {
        $processor = $this->createProcessor(array(
            'name'        => 'Newsletter',
            'template'    => 7,
            'email_from'  => 'not-an-email',
            'email_reply' => 'reply@',
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame(
            'sendex_newsletter_err_email_invalid:field=sendex_newsletter_email_from',
            $processor->errors['email_from']
        );
        $this->assertSame(
            'sendex_newsletter_err_email_invalid:field=sendex_newsletter_email_reply',
            $processor->errors['email_reply']
        );
    }

    public function testCreateAllowsEmptySenderEmails()
    {
        $processor = $this->createProcessor(array(
            'name'        => 'Newsletter',
            'template'    => 7,
            'email_from'  => '',
            'email_reply' => '',
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertArrayNotHasKey('email_from', $processor->errors);
        $this->assertArrayNotHasKey('email_reply', $processor->errors);
    }

    public function testCreateTrimsSenderEmails()
    {
        $processor = $this->createProcessor(array(
            'name'        => 'Newsletter',
            'template'    => 7,
            'email_from'  => ' from@example.com ',
            'email_reply' => ' reply@example.com ',
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame('from@example.com', $processor->getProperty('email_from'));
        $this->assertSame('reply@example.com', $processor->getProperty('email_reply'));
    }

    public function testUpdateRejectsNameLongerThanSchemaLimit()
    {
        $processor = $this->updateProcessor(array(
            'id'       => 3,
            'name'     => str_repeat('b', 101),
            'template' => 7,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame('sendex_newsletter_err_name_long:max=100', $processor->errors['name']);
    }

    public function testUpdateAcceptsNameAtSchemaLimit()
    {
        $processor = $this->updateProcessor(array(
            'id'       => 3,
            'name'     => str_repeat('b', 100),
            'template' => 7,
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame(array(), $processor->errors);
    }

    public function testUpdateRejectsMissingTemplate()
    {
        $processor = $this->updateProcessor(array(
            'id'       => 3,
            'name'     => 'Newsletter',
            'template' => 999,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame('sendex_newsletter_err_template_nf', $processor->errors['template']);
    }

    public function testUpdateRejectsInvalidSenderEmails()
    {
        $processor = $this->updateProcessor(array(
            'id'          => 3,
            'name'        => 'Newsletter',
            'template'    => 7,
            'email_from'  => 'from@',
            'email_reply' => 'not-an-email',
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertArrayHasKey('email_from', $processor->errors);
        $this->assertArrayHasKey('email_reply', $processor->errors);
    }

    public function testUpdateAcceptsValidSenderEmails()
    {
        $processor = $this->updateProcessor(array(
            'id'          => 3,
            'name'        => 'Newsletter',
            'template'    => 7,
            'email_from'  => 'from@example.com',
            'email_reply' => 'reply@example.com',
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame(array(), $processor->errors);
    }

    public function testCreateRejectsTypeConfusedTemplateValues()
    {
        // Values that used to pass through a bare (int) cast as template 0/7 (#280).
        foreach (array(-5, 0.5, 7.0, true, '7.5', 'abc', array(7)) as $template) {
            $processor = $this->createProcessor(array(
                'name'     => 'Newsletter',
                'template' => $template,
            ));

            $this->assertFalse($processor->beforeSet(), 'template ' . var_export($template, true));
            $this->assertSame('sendex_newsletter_err_template_nf', $processor->errors['template']);
        }
    }

    public function testCreateAcceptsPaddedTemplateIdAndNormalizesIt()
    {
        $processor = $this->createProcessor(array(
            'name'     => 'Newsletter',
            'template' => ' 7 ',
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame(7, $processor->getProperty('template'));
    }

    public function testCreateRejectsWhitespaceOnlyAndNonStringNames()
    {
        $whitespace = $this->createProcessor(array(
            'name'     => '   ',
            'template' => 7,
        ));
        $this->assertFalse($whitespace->beforeSet());
        $this->assertSame('field_required', $whitespace->errors['name']);

        $arrayName = $this->createProcessor(array(
            'name'     => array(str_repeat('a', 200)),
            'template' => 7,
        ));
        $this->assertFalse($arrayName->beforeSet());
        $this->assertSame('field_required', $arrayName->errors['name']);
    }

    public function testCreateAcceptsNameThatIsZeroString()
    {
        $processor = $this->createProcessor(array(
            'name'     => '0',
            'template' => 7,
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertSame(array(), $processor->errors);
    }

    public function testCreateRejectsSenderLongerThanColumn()
    {
        // Filter-valid (local part at the 64-char limit, long domain labels)
        // but longer than the varchar(191) column: it used to pass validation
        // and fail/truncate at save time (#280).
        $long = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 63) . '.com';
        $this->assertGreaterThan(191, strlen($long));
        $this->assertNotFalse(filter_var($long, FILTER_VALIDATE_EMAIL));

        $processor = $this->createProcessor(array(
            'name'       => 'Newsletter',
            'template'   => 7,
            'email_from' => $long,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertArrayHasKey('email_from', $processor->errors);
    }

    public function testCreateAcceptsSenderAtColumnLimit()
    {
        $exact = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 58) . '.com';
        $this->assertSame(191, strlen($exact));

        $processor = $this->createProcessor(array(
            'name'       => 'Newsletter',
            'template'   => 7,
            'email_from' => $exact,
        ));

        $this->assertTrue($processor->beforeSet());
        $this->assertArrayNotHasKey('email_from', $processor->errors);
    }

    public function testUpdateRejectsTypeConfusedTemplateAndWhitespaceName()
    {
        $processor = $this->updateProcessor(array(
            'id'       => 3,
            'name'     => '   ',
            'template' => -5,
        ));

        $this->assertFalse($processor->beforeSet());
        $this->assertSame('field_required', $processor->errors['name']);
        $this->assertSame('sendex_newsletter_err_template_nf', $processor->errors['template']);
    }

    public function testUpdateKeepsActiveWhenPropertyOmitted()
    {
        $processor = $this->updateProcessor(array(
            'id'       => 3,
            'name'     => 'Newsletter',
            'template' => 7,
        ));

        $processor->beforeSet();
        $this->assertArrayNotHasKey('active', $processor->getProperties());
    }
}
