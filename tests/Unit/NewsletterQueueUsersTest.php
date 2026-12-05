<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxnewsletterqueueusers.class.php';

class NewsletterQueueUsersTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testLoadContextsReturnsEligibleUsersOnly()
    {
        $active = new modUser($this->modx);
        $active->set('id', 1);
        $active->set('active', 1);
        $this->modx->users[1] = $active;

        $blocked = new modUser($this->modx);
        $blocked->set('id', 2);
        $blocked->set('active', 1);
        $this->modx->users[2] = $blocked;

        $profile1 = new modUserProfile($this->modx);
        $profile1->set('internalKey', 1);
        $profile1->set('blocked', false);
        $profile1->set('email', 'a@example.com');
        $this->modx->userProfiles[1] = $profile1;

        $profile2 = new modUserProfile($this->modx);
        $profile2->set('internalKey', 2);
        $profile2->set('blocked', true);
        $profile2->set('email', 'b@example.com');
        $this->modx->userProfiles[2] = $profile2;

        $contexts = sxNewsletterQueueUsers::loadContexts($this->modx, array(1, 2, 99));

        $this->assertSame(array(1, 2), $contexts['loadedIds']);
        $this->assertArrayHasKey(1, $contexts['eligible']);
        $this->assertArrayNotHasKey(2, $contexts['eligible']);
        $this->assertSame('a@example.com', $contexts['eligible'][1]['profile']['email']);
    }

    public function testLoadContextsWhitelistsSafeUserFields()
    {
        $user = new modUser($this->modx);
        $user->fromArray(array(
            'id'            => 1,
            'username'      => 'ivan',
            'password'      => 'secret-hash',
            'salt'          => 'salt-value',
            'hash_class'    => 'hashing.modPBKDF2',
            'active'        => 1,
            'primary_group' => 2,
        ));
        $this->modx->users[1] = $user;

        $profile = new modUserProfile($this->modx);
        $profile->fromArray(array(
            'internalKey' => 1,
            'blocked'     => false,
            'email'       => 'ivan@example.com',
        ));
        $this->modx->userProfiles[1] = $profile;

        $contexts = sxNewsletterQueueUsers::loadContexts($this->modx, array(1));
        $userData = $contexts['eligible'][1]['user'];

        $this->assertSame(1, $userData['id']);
        $this->assertSame('ivan', $userData['username']);
        $this->assertSame(1, $userData['active']);
        $this->assertSame(2, $userData['primary_group']);
        $this->assertArrayNotHasKey('password', $userData);
        $this->assertArrayNotHasKey('salt', $userData);
        $this->assertArrayNotHasKey('hash_class', $userData);
    }

    public function testLoadContextsUsesTwoBatchQueries()
    {
        for ($i = 1; $i <= 50; $i++) {
            $user = new modUser($this->modx);
            $user->set('id', $i);
            $user->set('active', 1);
            $this->modx->users[$i] = $user;

            $profile = new modUserProfile($this->modx);
            $profile->set('internalKey', $i);
            $profile->set('blocked', false);
            $profile->set('email', 'user' . $i . '@example.com');
            $this->modx->userProfiles[$i] = $profile;
        }

        sxNewsletterQueueUsers::loadContexts($this->modx, range(1, 50));

        $this->assertSame(1, $this->modx->getCollectionCalls['modUser']);
        $this->assertSame(1, $this->modx->getCollectionCalls['modUserProfile']);
        $this->assertSame(0, isset($this->modx->getObjectCalls['modUser']) ? $this->modx->getObjectCalls['modUser'] : 0);
    }
}
