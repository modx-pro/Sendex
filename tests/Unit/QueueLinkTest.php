<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueuelink.class.php';

class QueueLinkTest extends TestCase
{
    public function testSubscriberIdFromSubscriberUsesPrimaryKey()
    {
        $modx = new FakeModX();
        $subscriber = new sxSubscriber($modx);
        $subscriber->fromArray(array(
            'id'      => 42,
            'user_id' => 7,
            'email'   => 'a@example.com',
        ));

        $this->assertSame(42, sxQueueLink::subscriberIdFromSubscriber($subscriber));
    }

    public function testRemapKeepsValidSubscriberPrimaryKey()
    {
        $byId = function ($id, $newsletterId) {
            if ($id === 42 && $newsletterId === 3) {
                return $this->subscriber(42, 7, 'a@example.com');
            }

            return null;
        };

        $resolved = sxQueueLink::remapStoredSubscriberId(
            42,
            3,
            'a@example.com',
            $byId,
            function () {
                return null;
            },
            function () {
                return null;
            }
        );

        $this->assertSame(42, $resolved);
    }

    public function testRemapLegacyUserIdToSubscriberId()
    {
        $resolved = sxQueueLink::remapStoredSubscriberId(
            7,
            3,
            'a@example.com',
            function () {
                return null;
            },
            function ($userId, $newsletterId) {
                if ($userId === 7 && $newsletterId === 3) {
                    return $this->subscriber(42, 7, 'a@example.com');
                }

                return null;
            },
            function () {
                return null;
            }
        );

        $this->assertSame(42, $resolved);
    }

    public function testRemapZeroUsesEmail()
    {
        $resolved = sxQueueLink::remapStoredSubscriberId(
            0,
            3,
            'guest@example.com',
            function () {
                return null;
            },
            function () {
                return null;
            },
            function ($email, $newsletterId) {
                if ($email === 'guest@example.com' && $newsletterId === 3) {
                    return $this->subscriber(9, 0, 'guest@example.com');
                }

                return null;
            }
        );

        $this->assertSame(9, $resolved);
    }

    public function testRemapUnknownPositiveStoredLeftUnchanged()
    {
        $resolved = sxQueueLink::remapStoredSubscriberId(
            99,
            3,
            'x@example.com',
            function () {
                return null;
            },
            function () {
                return null;
            },
            function () {
                return null;
            }
        );

        $this->assertSame(99, $resolved);
    }

    public function testSubscriberForQueueResolvesStoredSubscriberId()
    {
        $modx = new FakeModX();
        $subscriber = new sxSubscriber($modx);
        $subscriber->fromArray(array('id' => 5, 'newsletter_id' => 3, 'email' => 'a@example.com'));
        $modx->subscribers[] = $subscriber;

        $queue = new sxQueue($modx);
        $queue->fromArray(array('subscriber_id' => 5, 'newsletter_id' => 3, 'email_to' => 'a@example.com'));

        $this->assertSame($subscriber, sxQueueLink::subscriberForQueue($modx, $queue, 3));
    }

    public function testSubscriberForQueueMissingRowReturnsNull()
    {
        $modx = new FakeModX();
        $queue = new sxQueue($modx);
        $queue->fromArray(array('subscriber_id' => 99, 'newsletter_id' => 3, 'email_to' => 'x@example.com'));

        $this->assertNull(sxQueueLink::subscriberForQueue($modx, $queue, 3));
    }

    public function testSubscriberForQueueGuestRowUsesEmailAndNewsletter()
    {
        $modx = new FakeModX();
        $queue = new sxQueue($modx);
        $queue->fromArray(array('subscriber_id' => 0, 'newsletter_id' => 3, 'email_to' => 'guest@example.com'));

        $guest = sxQueueLink::subscriberForQueue($modx, $queue, 3);

        $this->assertSame('guest@example.com', $guest->get('email'));
        $this->assertSame(3, (int) $guest->get('newsletter_id'));
        $this->assertSame(0, (int) $guest->get('user_id'));
    }

    public function testSubscriberForQueueGuestRowWithoutEmailReturnsNull()
    {
        $modx = new FakeModX();
        $queue = new sxQueue($modx);
        $queue->fromArray(array('subscriber_id' => 0, 'newsletter_id' => 3, 'email_to' => ''));

        $this->assertNull(sxQueueLink::subscriberForQueue($modx, $queue, 3));
    }

    /**
     * @param int $id
     * @param int $userId
     * @param string $email
     * @return sxSubscriber
     */
    private function subscriber($id, $userId, $email)
    {
        $modx = new FakeModX();
        $subscriber = new sxSubscriber($modx);
        $subscriber->fromArray(array(
            'id'      => $id,
            'user_id' => $userId,
            'email'   => $email,
        ));

        return $subscriber;
    }
}
