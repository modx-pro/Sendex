<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/PlaceholderLeakTemplate.php';

/**
 * Recipient placeholders must not leak between queue rows in one flush (#156).
 */
class QueueRecipientIsolationTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();

        $newsletter = new TestableNewsletter($this->modx);
        $newsletter->set('id', 1);
        $newsletter->set('template', 1);
        $this->modx->newsletters[1] = $newsletter;
        $this->modx->templates[1] = new PlaceholderLeakTemplate($this->modx);
    }

    public function testUserPlaceholdersDoNotLeakToGuestOrDeletedUserInSameFlush()
    {
        $user = new modUser($this->modx);
        $user->fromArray(array(
            'id'       => 7,
            'username' => 'ivan',
            'active'   => 1,
        ));
        $this->modx->users[7] = $user;

        $profile = new modUserProfile($this->modx);
        $profile->fromArray(array(
            'internalKey' => 7,
            'blocked'     => false,
            'fullname'    => 'Иван Петров',
            'email'       => 'ivan@example.com',
        ));
        $this->modx->userProfiles[7] = $profile;

        // Profile left behind after the modUser was deleted.
        $orphanProfile = new modUserProfile($this->modx);
        $orphanProfile->fromArray(array(
            'internalKey' => 99,
            'blocked'     => false,
            'fullname'    => 'Удалённый Пользователь',
        ));
        $this->modx->userProfiles[99] = $orphanProfile;

        $this->addSubscriber(1, 7, 'ivan@example.com');
        $this->addSubscriber(2, 99, 'orphan@example.com');
        $this->addSubscriber(3, 0, 'guest@example.com');
        $this->addQueue(1, 1, 'ivan@example.com');
        $this->addQueue(2, 2, 'orphan@example.com');
        $this->addQueue(3, 3, 'guest@example.com');

        $bodies = array();
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function ($queue) use (&$bodies) {
                $message = sxNewsletterMailer::messageFromQueue($queue);
                $bodies[$message['email_to']] = $message['email_body'];

                return true;
            },
        ));

        $this->assertSame(3, $stats['sent']);
        $this->assertStringContainsString('profile=Иван Петров', $bodies['ivan@example.com']);
        $this->assertStringContainsString('user=ivan', $bodies['ivan@example.com']);
        foreach (array('orphan@example.com', 'guest@example.com') as $email) {
            $this->assertStringContainsString('profile=', $bodies[$email]);
            $this->assertStringNotContainsString('Иван Петров', $bodies[$email]);
            $this->assertStringNotContainsString('user=ivan', $bodies[$email]);
            $this->assertStringNotContainsString('Удалённый Пользователь', $bodies[$email]);
        }
        $this->assertNull($this->modx->getPlaceholder('profile.fullname'));
        $this->assertNull($this->modx->getPlaceholder('user.username'));
    }

    /**
     * @param int $id
     * @param int $userId
     * @param string $email
     */
    private function addSubscriber($id, $userId, $email)
    {
        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array(
            'id'            => $id,
            'newsletter_id' => 1,
            'user_id'       => $userId,
            'email'         => $email,
        ));
        $this->modx->subscribers[] = $subscriber;
    }

    /**
     * @param int $id
     * @param int $subscriberId
     * @param string $email
     */
    private function addQueue($id, $subscriberId, $email)
    {
        $queue = new sxQueue($this->modx);
        $queue->fromArray(array(
            'id'              => $id,
            'newsletter_id'   => 1,
            'subscriber_id'   => $subscriberId,
            'email_to'        => $email,
            'email_subject'   => 'Hi',
            'email_body'      => '',
            'email_from'      => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'     => 'from@example.com',
        ));
        $this->modx->queues[] = $queue;
    }
}
