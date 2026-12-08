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
