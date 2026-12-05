<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscriberuniquecollapse.class.php';

class SubscriberUniqueCollapseTest extends TestCase
{
    public function testGuestAndUserKeepsUserAndRemapsGuest(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 1, 'newsletter_id' => 10, 'user_id' => 0, 'email' => 'a@x'),
            array('id' => 2, 'newsletter_id' => 10, 'user_id' => 5, 'email' => 'a@x'),
        ));

        $this->assertSame(array(2), $plan['keep']);
        $this->assertSame(array(1), $plan['delete']);
        $this->assertSame(array(1 => 2), $plan['remap']);
    }

    public function testTwoGuestsKeepMinId(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 7, 'newsletter_id' => 1, 'user_id' => 0, 'email' => 'g@example.com'),
            array('id' => 3, 'newsletter_id' => 1, 'user_id' => 0, 'email' => 'g@example.com'),
        ));

        $this->assertSame(array(3), $plan['keep']);
        $this->assertSame(array(7), $plan['delete']);
        $this->assertSame(array(7 => 3), $plan['remap']);
    }

    public function testTwoUsersKeepMinIdAmongUsers(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 10, 'newsletter_id' => 2, 'user_id' => 8, 'email' => 'u@example.com'),
            array('id' => 4, 'newsletter_id' => 2, 'user_id' => 9, 'email' => 'u@example.com'),
            array('id' => 20, 'newsletter_id' => 2, 'user_id' => 0, 'email' => 'u@example.com'),
        ));

        $this->assertSame(array(4), $plan['keep']);
        $this->assertSame(array(10, 20), $plan['delete']);
        $this->assertSame(array(10 => 4, 20 => 4), $plan['remap']);
    }

    public function testEmailGroupingIsCaseInsensitive(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 1, 'newsletter_id' => 3, 'user_id' => 0, 'email' => 'A@X'),
            array('id' => 2, 'newsletter_id' => 3, 'user_id' => 1, 'email' => 'a@x'),
        ));

        $this->assertSame(array(2), $plan['keep']);
        $this->assertSame(array(1 => 2), $plan['remap']);
    }

    public function testEmptyEmailRowsAreNotCollapsed(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 1, 'newsletter_id' => 4, 'user_id' => 0, 'email' => ''),
            array('id' => 2, 'newsletter_id' => 4, 'user_id' => 0, 'email' => null),
            array('id' => 3, 'newsletter_id' => 4, 'user_id' => 0, 'email' => '   '),
        ));

        $this->assertSame(array(), $plan['keep']);
        $this->assertSame(array(), $plan['delete']);
        $this->assertSame(array(), $plan['remap']);
    }

    public function testSingleRowGroupNeedsNoRemap(): void
    {
        $plan = sxSubscriberUniqueCollapse::plan(array(
            array('id' => 5, 'newsletter_id' => 1, 'user_id' => 2, 'email' => 'solo@example.com'),
            array('id' => 6, 'newsletter_id' => 2, 'user_id' => 0, 'email' => 'solo@example.com'),
        ));

        $this->assertSame(array(5, 6), $plan['keep']);
        $this->assertSame(array(), $plan['delete']);
        $this->assertSame(array(), $plan['remap']);
    }

    public function testMigrationCollapsesBeforeAddIndex(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/migrations/20260724120100_subscriber_unique_email.php'
        );

        $this->assertStringContainsString('sxsubscriberuniquecollapse.class.php', $source);
        $this->assertStringContainsString('collapseDuplicateSubscriberEmails', $source);
        $this->assertStringContainsString('sxSubscriberUniqueCollapse::plan', $source);

        $collapsePos = strpos($source, 'collapseDuplicateSubscriberEmails');
        $addIndexPos = strpos($source, 'addIndex');
        $this->assertNotFalse($collapsePos);
        $this->assertNotFalse($addIndexPos);
        $this->assertLessThan($addIndexPos, $collapsePos);
    }
}
