<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscribermatch.class.php';

class SubscriberMatchTest extends TestCase
{
    public function testRowMatchesOrWhenBothIdentityPartsSet(): void
    {
        $this->assertTrue(sxSubscriberMatch::rowMatches(
            10,
            5,
            'new@example.com',
            10,
            5,
            'old@example.com'
        ));
        $this->assertTrue(sxSubscriberMatch::rowMatches(
            10,
            9,
            'guest@example.com',
            10,
            0,
            'guest@example.com'
        ));
        $this->assertFalse(sxSubscriberMatch::rowMatches(
            10,
            5,
            'a@example.com',
            10,
            8,
            'b@example.com'
        ));
    }

    public function testWhereClauseBuildsOrGroup(): void
    {
        $where = sxSubscriberMatch::whereClause(3, 4, 'a@example.com');
        $this->assertSame(3, $where['newsletter_id']);
        $this->assertSame(
            array(
                'user_id'    => 4,
                'OR:email:=' => 'a@example.com',
            ),
            $where[0]
        );
    }

    public function testResolveUserIdFromProfileEmail(): void
    {
        $modx = new FakeModX();
        $modx->profiles[12] = 'user@example.com';
        $user = new modUser($modx);
        $user->set('id', 12);
        $user->set('active', 1);
        $modx->users[12] = $user;

        $this->assertSame(12, sxSubscriberMatch::resolveUserId($modx, 0, 'user@example.com'));
        $this->assertSame(7, sxSubscriberMatch::resolveUserId($modx, 7, 'user@example.com'));
        $this->assertSame(0, sxSubscriberMatch::resolveUserId($modx, 0, 'missing@example.com'));
    }

    public function testResolveUserIdSkipsInactiveUser(): void
    {
        $modx = new FakeModX();
        $modx->profiles[12] = 'user@example.com';
        $user = new modUser($modx);
        $user->set('id', 12);
        $user->set('active', 0);
        $modx->users[12] = $user;

        $this->assertSame(0, sxSubscriberMatch::resolveUserId($modx, 0, 'user@example.com'));
    }

    public function testResolveUserIdSkipsBlockedProfile(): void
    {
        $modx = new FakeModX();
        $profile = new modUserProfile($modx);
        $profile->set('internalKey', 12);
        $profile->set('email', 'user@example.com');
        $profile->set('blocked', true);
        $modx->userProfiles[12] = $profile;

        $user = new modUser($modx);
        $user->set('id', 12);
        $user->set('active', 1);
        $modx->users[12] = $user;

        $this->assertSame(0, sxSubscriberMatch::resolveUserId($modx, 0, 'user@example.com'));
    }

    public function testResolveUserIdPicksFirstEligibleAmongProfiles(): void
    {
        $modx = new FakeModX();

        $inactiveProfile = new modUserProfile($modx);
        $inactiveProfile->set('internalKey', 1);
        $inactiveProfile->set('email', 'shared@example.com');
        $inactiveProfile->set('blocked', false);
        $modx->userProfiles[1] = $inactiveProfile;
        $inactive = new modUser($modx);
        $inactive->set('id', 1);
        $inactive->set('active', 0);
        $modx->users[1] = $inactive;

        $activeProfile = new modUserProfile($modx);
        $activeProfile->set('internalKey', 2);
        $activeProfile->set('email', 'shared@example.com');
        $activeProfile->set('blocked', false);
        $modx->userProfiles[2] = $activeProfile;
        $active = new modUser($modx);
        $active->set('id', 2);
        $active->set('active', 1);
        $modx->users[2] = $active;

        $this->assertSame(2, sxSubscriberMatch::resolveUserId($modx, 0, 'shared@example.com'));
    }
}
