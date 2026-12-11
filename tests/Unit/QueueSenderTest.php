<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueuesender.class.php';

class QueueSenderTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testFlushCronStyleContinuesAfterFailure()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    return 'SMTP down';
                }

                return true;
            },
        ));

        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame('SMTP down', $stats['firstError']);
        $this->assertSame(2, $calls);
    }

    public function testFlushStopOnErrorBreaksEarly()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'sendFn'    => function () use (&$calls) {
                $calls++;

                return 'fail';
            },
        ));

        $this->assertSame(1, $stats['failed']);
        $this->assertSame('fail', $stats['firstError']);
        $this->assertSame(1, $calls);
        // No limit set: exhaustion is still unproven after a stopOnError
        // break, so remaining stays conservative (#266).
        $this->assertSame(1, $stats['remaining']);
    }

    public function testFlushStopOnErrorOnFullBatchReportsMoreWork()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'limit'       => 2,
            'sendFn'      => function () use (&$calls) {
                $calls++;

                return $calls === 2 ? 'fail' : true;
            },
        ));

        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, $stats['failed']);
        // The loop stopped before the limit+1 probe row: a full batch may
        // still have claimable rows, so remaining must stay conservative (#262).
        $this->assertSame(1, $stats['remaining']);
    }

    public function testFlushStopOnErrorEarlyReportsRemaining()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'limit'       => 100,
            'sendFn'      => function () use (&$calls) {
                $calls++;

                return 'SMTP down';
            },
        ));

        $this->assertSame(1, $calls);
        $this->assertSame(1, $stats['failed']);
        // The first row already failed: exhaustion is unproven, so remaining
        // must stay conservative even though the batch is far from full (#266).
        $this->assertSame(1, $stats['remaining']);
    }

    public function testFlushThrowingSendFnCountsAsFailureAndContinues()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    throw new RuntimeException('template exploded');
                }

                return true;
            },
        ));

        $this->assertSame(2, $calls);
        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, $stats['failed']);
        $this->assertStringContainsString('template exploded', (string) $stats['firstError']);
        // Exceptions are logged even without logErrors (unlike mail errors).
        $this->assertStringContainsString('send exception: template exploded', implode(' ', array_map(function ($log) {
            return $log[1];
        }, $this->modx->logs)));
    }

    public function testFlushThrowingSendFnWithStopOnErrorReportsRemaining()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'limit'       => 100,
            'sendFn'      => function () use (&$calls) {
                $calls++;

                throw new RuntimeException('mailer exploded');
            },
        ));

        $this->assertSame(1, $calls);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(1, $stats['remaining']);
    }

    public function testQueueLimitFloorsEmptyAndNonPositiveSettings()
    {
        // A present-but-empty/zero setting must not become unlimited (#278).
        $modx = new FakeModX();
        $this->assertSame(100, sxQueueSender::queueLimit($modx));

        $modx->options['sendex_queue_limit'] = '0';
        $this->assertSame(100, sxQueueSender::queueLimit($modx));

        $modx->options['sendex_queue_limit'] = -5;
        $this->assertSame(100, sxQueueSender::queueLimit($modx));

        $modx->options['sendex_queue_limit'] = 7;
        $this->assertSame(7, sxQueueSender::queueLimit($modx));
    }

    public function testFlushStopOnErrorContinuesAfterPluginSkip()
    {
        $this->addQueue(1);
        $this->addQueue(2);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'sendFn'      => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    return false;
                }

                return true;
            },
        ));

        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(1, $stats['sent']);
        $this->assertNull($stats['firstError']);
        $this->assertSame(2, $calls);
    }

    public function testFlushSkipDoesNotSetFirstErrorWithStopOnError()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'stopOnError' => true,
            'sendFn'      => function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    return false;
                }
                if ($calls === 2) {
                    return true;
                }

                return false;
            },
        ));

        $this->assertSame(1, $stats['sent']);
        $this->assertSame(2, $stats['skipped']);
        $this->assertSame(0, $stats['failed']);
        $this->assertNull($stats['firstError']);
        $this->assertSame(3, $calls);
    }

    public function testFlushRespectsLimitAndCriteria()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $seen = array();
        sxQueueSender::flush($this->modx, array(
            'criteria' => array('id:IN' => array(1, 3)),
            'limit'    => 1,
            'sendFn'   => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');

                return true;
            },
        ));

        $this->assertSame(array(1), $seen);
    }

    public function testFlushReportsRemainingUpperBound()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $modx = $this->modx;
        $stats = sxQueueSender::flush($this->modx, array(
            'limit'  => 2,
            'sendFn' => function ($queue) use ($modx) {
                $modx->removeCollection('sxQueue', array('id' => $queue->get('id')));

                return true;
            },
        ));

        $this->assertSame(2, $stats['sent']);
        $this->assertSame(1, $stats['remaining']);
    }

    public function testFlushDoesNotCountRemainingPerBatch()
    {
        $this->addQueue(1);
        $this->addQueue(2);
        $this->addQueue(3);

        $stats = sxQueueSender::flush($this->modx, array(
            'limit'  => 1,
            'sendFn' => function () {
                return true;
            },
        ));

        $this->assertSame(0, $this->modx->getCountCalls, 'remaining must come from the limit+1 probe, not COUNT');
        $this->assertSame(1, $stats['remaining']);
    }

    public function testFlushFiltersWithClaimableConditionIncludingExpiry()
    {
        $this->addQueue(1);

        sxQueueSender::flush($this->modx, array(
            'sendFn' => function () {
                return true;
            },
        ));

        $this->assertNotNull($this->modx->lastQuery);
        $where = $this->modx->lastQuery->where;
        $this->assertContains(sxQueueClaim::claimableCondition(), $where);
        // The stub reimplements the predicate, so assert the generated query
        // really carries the expiry guard instead of trusting the stub (#262).
        $this->assertStringContainsString(
            'claimed_at IS NULL AND (expires_at IS NULL OR expires_at < CURRENT_TIMESTAMP)',
            implode(' ', array_filter($where, 'is_string'))
        );
    }

    public function testFlushSkipsRowsWaitingForBackoff()
    {
        $backoff = $this->addQueue(1);
        $backoff->set('claimed_at', null);
        $backoff->set('expires_at', date('Y-m-d H:i:s', time() + 600));
        $this->addQueue(2);

        $seen = array();
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');

                return true;
            },
        ));

        $this->assertSame(array(2), $seen);
        $this->assertSame(1, $stats['sent']);
    }

    public function testFlushBackoffOnlyQueueReportsNoRemaining()
    {
        $backoff = $this->addQueue(1);
        $backoff->set('claimed_at', null);
        $backoff->set('expires_at', date('Y-m-d H:i:s', time() + 600));

        $calls = 0;
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function () use (&$calls) {
                $calls++;

                return true;
            },
        ));

        $this->assertSame(0, $calls);
        $this->assertSame(0, $stats['sent']);
        $this->assertSame(0, $stats['remaining']);
    }

    public function testFlushSendsRowAfterBackoffExpires()
    {
        $row = $this->addQueue(1);
        $row->set('claimed_at', null);
        $row->set('expires_at', date('Y-m-d H:i:s', time() - 60));

        $seen = array();
        sxQueueSender::flush($this->modx, array(
            'sendFn' => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');

                return true;
            },
        ));

        $this->assertSame(array(1), $seen);
    }

    public function testFlushMemoizesNewsletterAndTemplatePerBatch()
    {
        $newsletter = new TestableNewsletter($this->modx);
        $newsletter->set('id', 10);
        $newsletter->set('template', 1);
        $this->modx->newsletters[10] = $newsletter;
        $this->modx->templates[1] = new modTemplate();

        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array(
            'id'            => 1,
            'newsletter_id' => 10,
            'user_id'       => 0,
            'email'         => 'a@example.com',
            'code'          => 'abc',
        ));
        $this->modx->subscribers[] = $subscriber;

        foreach (array(1, 2, 3) as $id) {
            $queue = new sxQueue($this->modx);
            $queue->fromArray(array(
                'id'              => $id,
                'newsletter_id'   => 10,
                'subscriber_id'   => 1,
                'email_to'        => 'a@example.com',
                'email_subject'   => 'Subject',
                'email_body'      => '',
                'email_from'      => 'from@example.com',
                'email_from_name' => 'From',
                'email_reply'     => 'from@example.com',
            ));
            $this->modx->queues[] = $queue;
        }

        $stats = sxQueueSender::flush($this->modx);

        $this->assertSame(3, $stats['sent']);
        $this->assertSame(1, $this->modx->getObjectCalls['modTemplate']);
        // One shared memoized lookup for all three rows (#179).
        $this->assertSame(1, $this->modx->getObjectCalls['sxNewsletter']);
    }

    public function testFlushLogsNonTrueResultsWhenRequested()
    {
        $this->addQueue(5);

        sxQueueSender::flush($this->modx, array(
            'logErrors' => true,
            'sendFn'    => function () {
                return false;
            },
        ));

        $this->assertCount(1, $this->modx->logs);
        $this->assertStringContainsString('queue id 5', $this->modx->logs[0][1]);
        $this->assertStringContainsString('sendex_queue_send_skipped', $this->modx->logs[0][1]);
        $this->assertStringNotContainsString('send skipped or failed', $this->modx->logs[0][1]);
    }

    public function testDeliverMailSkipsIneligibleRecipientWithoutRetry()
    {
        $template = new modTemplate();
        $this->modx->templates[1] = $template;

        $newsletter = new sxNewsletter($this->modx);
        $newsletter->fromArray(array('id' => 10, 'template' => 1, 'active' => 1, 'email_subject' => 'S'));
        $this->modx->newsletters[10] = $newsletter;

        $user = new modUser($this->modx);
        $user->fromArray(array('id' => 5, 'username' => 'u', 'active' => 0));
        $this->modx->users[5] = $user;
        $profile = new modUserProfile($this->modx);
        $profile->fromArray(array('internalKey' => 5, 'email' => 'u@example.com', 'blocked' => 0));
        $this->modx->userProfiles[5] = $profile;

        $subscriber = new sxSubscriber($this->modx);
        $subscriber->fromArray(array(
            'id' => 7,
            'newsletter_id' => 10,
            'user_id' => 5,
            'email' => 'u@example.com',
        ));
        $this->modx->subscribers[] = $subscriber;

        $queue = new sxQueue($this->modx);
        $queue->fromArray(array(
            'id' => 100,
            'newsletter_id' => 10,
            'subscriber_id' => 7,
            'email_to' => 'u@example.com',
            'email_subject' => 'S',
            'email_body' => '',
            'email_from' => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply' => 'from@example.com',
        ));
        $this->modx->queues[] = $queue;

        $result = sxQueueSender::deliverMail($queue);

        $this->assertFalse($result);
    }

    public function testFlushSkipsClaimedRowsAndProcessesAvailableOnes()
    {
        $claimed = $this->addQueue(1);
        $claimed->set('claimed_at', date('Y-m-d H:i:s'));
        $claimed->set('expires_at', date('Y-m-d H:i:s', time() + 900));
        $this->addQueue(2);

        $seen = array();
        $stats = sxQueueSender::flush($this->modx, array(
            'limit'  => 2,
            'sendFn' => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');

                return true;
            },
        ));

        $this->assertSame(array(2), $seen);
        $this->assertSame(1, $stats['sent']);
        $this->assertSame(0, $stats['skipped']);
    }

    public function testFlushOrdersById()
    {
        $this->addQueue(3);
        $this->addQueue(1);
        $this->addQueue(2);

        $seen = array();
        sxQueueSender::flush($this->modx, array(
            'sendFn' => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');

                return true;
            },
        ));

        $this->assertSame(array(1, 2, 3), $seen);
    }

    public function testFlushReclaimsExpiredRows()
    {
        $expired = $this->addQueue(1);
        $expired->set('claimed_at', date('Y-m-d H:i:s', time() - 3600));
        $expired->set('expires_at', date('Y-m-d H:i:s', time() - 60));

        $seen = array();
        $stats = sxQueueSender::flush($this->modx, array(
            'sendFn' => function ($queue) use (&$seen) {
                $seen[] = (int) $queue->get('id');
                return true;
            },
        ));

        $this->assertSame(array(1), $seen);
        $this->assertSame(1, $stats['sent']);
    }

    /**
     * @param int $id
     * @return sxQueue
     */
    private function addQueue($id)
    {
        $queue = new sxQueue($this->modx);
        $queue->fromArray(array(
            'id'              => $id,
            'newsletter_id'   => 1,
            'subscriber_id'   => 1,
            'email_to'        => 'user' . $id . '@example.com',
            'email_subject'   => 'Hi',
            'email_body'      => 'Body',
            'email_from'      => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'     => 'from@example.com',
        ));
        $this->modx->queues[] = $queue;

        return $queue;
    }
}
