<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueueclaim.class.php';
require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueuedeliver.class.php';

class QueueClaimTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
    }

    public function testTryClaimMarksRowOnce()
    {
        $queue = $this->queue(5, 'a@example.com');
        $this->modx->queues[] = $queue;

        $this->assertTrue(sxQueueClaim::tryClaim($this->modx, 5));
        $this->assertCount(1, $this->modx->queues);
        $this->assertNotEmpty($this->modx->queues[0]->get('claimed_at'));
        $this->assertSame(1, (int) $this->modx->queues[0]->get('attempts'));
        $this->assertNotEmpty($this->modx->queues[0]->get('expires_at'));
        $this->assertFalse(sxQueueClaim::tryClaim($this->modx, 5));
    }

    public function testTryClaimReclaimsExpiredLease()
    {
        $queue = $this->queue(6, 'stale@example.com');
        $queue->set('claimed_at', date('Y-m-d H:i:s', time() - 3600));
        $queue->set('expires_at', date('Y-m-d H:i:s', time() - 60));
        $this->modx->queues[] = $queue;

        $this->assertTrue(sxQueueClaim::tryClaim($this->modx, 6));
        $this->assertSame(1, (int) $this->modx->queues[0]->get('attempts'));
        $this->assertNotEmpty($this->modx->queues[0]->get('expires_at'));
    }

    public function testTryClaimSkipsRowWaitingForBackoff()
    {
        $queue = $this->queue(7, 'backoff@example.com');
        $queue->set('claimed_at', null);
        $queue->set('expires_at', date('Y-m-d H:i:s', time() + 600));
        $this->modx->queues[] = $queue;

        $this->assertFalse(sxQueueClaim::tryClaim($this->modx, 7));
        $this->assertSame(0, (int) $this->modx->queues[0]->get('attempts'));
        $this->assertNull($this->modx->queues[0]->get('claimed_at'));
    }

    public function testTryClaimReclaimsExpiredBackoffRow()
    {
        $queue = $this->queue(17, 'backoff-elapsed@example.com');
        $queue->set('claimed_at', null);
        $queue->set('expires_at', date('Y-m-d H:i:s', time() - 60));
        $this->modx->queues[] = $queue;

        $this->assertTrue(sxQueueClaim::tryClaim($this->modx, 17));
        $this->assertSame(1, (int) $this->modx->queues[0]->get('attempts'));
    }

    public function testClaimSqlKeepsExpiryGuard()
    {
        $queue = $this->queue(40, 'sql-guard@example.com');
        $this->modx->queues[] = $queue;

        $this->assertTrue(sxQueueClaim::tryClaim($this->modx, 40));

        $claimSql = '';
        foreach ($this->modx->getConnection()->executions as $execution) {
            if (strpos($execution['sql'], 'attempts = attempts + 1') !== false) {
                $claimSql = $execution['sql'];
                break;
            }
        }

        $this->assertNotSame('', $claimSql);
        $this->assertStringContainsString(sxQueueClaim::claimableCondition(), $claimSql);
        // FakePdoStatement reimplements the predicate, so assert the real SQL
        // still guards backoff rows instead of trusting the stub (#262).
        $this->assertStringContainsString('expires_at < CURRENT_TIMESTAMP', $claimSql);
    }

    public function testBackoffReleaseUsesDatabaseClock()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 5;
        $queue = $this->queue(41, 'db-clock@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);

        $backoff = null;
        foreach ($this->modx->getConnection()->executions as $execution) {
            if (
                strpos($execution['sql'], 'claimed_at = NULL') !== false
                && strpos($execution['sql'], 'INTERVAL ? SECOND') !== false
            ) {
                $backoff = $execution;
                break;
            }
        }

        $this->assertNotNull($backoff);
        $this->assertStringContainsString(
            'expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ? SECOND)',
            $backoff['sql']
        );
        // The delay is bound as seconds, not as a PHP-formatted timestamp.
        $this->assertSame(60, (int) $backoff['values'][0]);
    }

    public function testTryClaimUsesAtomicDeleteWithoutPreloadingRow()
    {
        $this->modx->queues[] = $this->queue(8, 'atomic@example.com');

        $first = sxQueueClaim::tryClaim($this->modx, 8);
        $second = sxQueueClaim::tryClaim($this->modx, 8);

        $this->assertTrue($first);
        $this->assertFalse($second);
        $this->assertSame(0, isset($this->modx->getObjectCalls['sxQueue']) ? $this->modx->getObjectCalls['sxQueue'] : 0);
        $this->assertSame(2, $this->modx->getConnection()->executeCalls);
    }

    public function testTryClaimDoesNotDeleteRowWhenUpdateClaimFails()
    {
        $this->modx->queues[] = $this->queue(10, 'legacy@example.com');
        $this->modx->getConnection()->failClaimUpdate = true;

        $this->assertFalse(sxQueueClaim::tryClaim($this->modx, 10));
        $this->assertCount(1, $this->modx->queues);
        $this->assertSame(1, $this->modx->getConnection()->executeCalls);
    }

    public function testTryClaimFallsBackToDeleteOnLegacyUnknownColumnError()
    {
        $this->modx->queues[] = $this->queue(12, 'legacy-delete@example.com');
        $this->modx->getConnection()->failClaimUpdate = true;
        $this->modx->getConnection()->claimUpdateErrorCode = '42S22';
        $this->modx->getConnection()->claimUpdateErrorMessage = 'Unknown column claimed_at';

        $this->assertTrue(sxQueueClaim::tryClaim($this->modx, 12));
        $this->assertCount(0, $this->modx->queues);
        // token-aware SQL + legacy SQL fallback + delete fallback
        $this->assertSame(3, $this->modx->getConnection()->executeCalls);
    }

    public function testTryClaimRejectsInvalidId()
    {
        $this->assertFalse(sxQueueClaim::tryClaim($this->modx, 0));
        $this->assertFalse(sxQueueClaim::tryClaim($this->modx, -1));
    }

    public function testDeliverSendsOnlyOnceAcrossTwoWorkers()
    {
        $queue = $this->queue(9, 'once@example.com');
        $this->modx->queues[] = $queue;

        $sends = 0;
        $mail = function () use (&$sends) {
            $sends++;
            return true;
        };

        $first = sxQueueDeliver::send($queue, $mail);
        $second = sxQueueDeliver::send($queue, $mail);

        $this->assertTrue($first);
        $this->assertFalse($second);
        $this->assertSame(1, $sends);
        $this->assertCount(0, $this->modx->queues);
    }

    public function testDeliverDeleteFallbackRunsWhenRemoveFails()
    {
        $queue = $this->queue(11, 'force-delete@example.com');
        $queue->removeResult = false;
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return true;
        });

        $this->assertTrue($result);
        $this->assertCount(0, $this->modx->queues);
        $this->assertSame(2, $this->modx->getConnection()->executeCalls);
    }

    public function testDeliverRequeuesOnMailFailure()
    {
        $queue = $this->queue(3, 'fail@example.com');
        $queue->set('email_subject', 'Hi');
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertCount(1, $this->modx->queues);
        $this->assertSame('fail@example.com', $this->modx->queues[0]->get('email_to'));
        $this->assertSame(3, (int) $this->modx->queues[0]->get('id'));
        $this->assertSame(1, (int) $this->modx->queues[0]->get('attempts'));
        $this->assertNull($this->modx->queues[0]->get('claimed_at'));
    }

    public function testDeliverRequeuesOnMailFailureForLegacyDeleteClaim()
    {
        $queue = $this->queue(14, 'legacy-fail@example.com');
        $this->modx->queues[] = $queue;
        $this->modx->getConnection()->failClaimUpdate = true;
        $this->modx->getConnection()->claimUpdateErrorCode = '42S22';
        $this->modx->getConnection()->claimUpdateErrorMessage = 'Unknown column claimed_at';

        $result = sxQueueDeliver::send($queue, function () {
            return 'legacy smtp error';
        });

        $this->assertSame('legacy smtp error', $result);
        $this->assertCount(1, $this->modx->queues);
        $this->assertSame('legacy-fail@example.com', $this->modx->queues[0]->get('email_to'));
    }

    public function testDeliverLogsAndSignalsWhenLegacyDeleteRequeueSaveFails()
    {
        $queue = $this->queue(16, 'requeue-fail@example.com');
        $queue->set('hash', 'deadbeef');
        $this->modx->queues[] = $queue;
        $this->modx->getConnection()->failClaimUpdate = true;
        $this->modx->getConnection()->claimUpdateErrorCode = '42S22';
        $this->modx->getConnection()->claimUpdateErrorMessage = 'Unknown column claimed_at';
        $this->modx->queueSaveFail = true;

        $result = sxQueueDeliver::send($queue, function () {
            return 'smtp failed';
        });

        $this->assertIsString($result);
        $this->assertStringContainsString('smtp failed', $result);
        $this->assertStringContainsString('requeue failed', $result);
        $this->assertCount(0, $this->modx->queues);

        $messages = array_column($this->modx->logs, 1);
        $this->assertNotEmpty(array_filter($messages, function ($m) {
            return strpos($m, 'Failed to requeue message after send failure') !== false
                && strpos($m, 'requeue-fail@example.com') !== false;
        }));

        $failedEvents = array_values(array_filter($this->modx->invoked, function ($event) {
            return is_array($event) && isset($event[0]) && $event[0] === 'sxOnQueueSendFailed';
        }));
        $this->assertNotEmpty($failedEvents);
        $error = isset($failedEvents[0][1]['error']) ? $failedEvents[0][1]['error'] : '';
        $this->assertStringContainsString('smtp failed', $error);
        $this->assertStringContainsString('requeue failed', $error);
    }

    public function testDeliverReleaseClaimFallsBackToSqlWhenSaveFails()
    {
        $queue = $this->queue(13, 'fallback@example.com');
        $queue->saveResult = false;
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return 'smtp failed';
        });

        $this->assertSame('smtp failed', $result);
        $this->assertNull($this->modx->queues[0]->get('claimed_at'));
        $this->assertNotEmpty($this->modx->queues[0]->get('expires_at'));
    }

    public function testDeliverPinsLeaseWhenDeleteFallbackFailsAfterSend()
    {
        $queue = $this->queue(15, 'pin@example.com');
        $queue->removeResult = false;
        $this->modx->getConnection()->failDelete = true;
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return true;
        });

        $this->assertTrue($result);
        $this->assertCount(1, $this->modx->queues);
        $this->assertNotNull($this->modx->queues[0]->get('claimed_at'));
        $this->assertNull($this->modx->queues[0]->get('expires_at'));
    }

    public function testDeliverDropsRowWhenMaxAttemptsReached()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 1;
        $queue = $this->queue(20, 'max@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertCount(0, $this->modx->queues);
        $messages = array_map(function ($row) {
            return $row[1];
        }, $this->modx->logs);
        $this->assertNotEmpty(array_filter($messages, function ($message) {
            return strpos($message, 'max attempts') !== false;
        }));
    }

    public function testDeliverReleasesWithBackoffWhenUnderMaxAttempts()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 5;
        $queue = $this->queue(21, 'retry@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertCount(1, $this->modx->queues);
        $row = $this->modx->queues[0];
        $this->assertNull($row->get('claimed_at'));
        $this->assertNotEmpty($row->get('expires_at'));
        $this->assertGreaterThan(time(), strtotime((string) $row->get('expires_at')));
    }

    public function testDeliverThrowingSendMailGoesThroughRetryPath()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 5;
        $queue = $this->queue(23, 'poison@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        // A poison-pill row (throwing chunk/plugin/mailer) must become a mail
        // error: backoff release applies, and max attempts is not bypassed (#267).
        $result = sxQueueDeliver::send($queue, function () {
            throw new RuntimeException('chunk exploded');
        });

        $this->assertIsString($result);
        $this->assertStringContainsString('chunk exploded', $result);
        $this->assertCount(1, $this->modx->queues);
        $row = $this->modx->queues[0];
        $this->assertNull($row->get('claimed_at'));
        $this->assertNotEmpty($row->get('expires_at'));
        $this->assertStringContainsString('chunk exploded', implode(' ', array_map(function ($log) {
            return $log[1];
        }, $this->modx->logs)));
    }

    public function testDeliverThrowingSendMailDropsWhenMaxAttemptsReached()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 1;
        $queue = $this->queue(24, 'poison-drop@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            throw new RuntimeException('chunk exploded');
        });

        $this->assertIsString($result);
        $this->assertCount(0, $this->modx->queues);
    }

    public function testDeliverDropsLegacyDeleteRowWhenMaxAttemptsReached()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 1;
        $queue = $this->queue(22, 'legacy-max@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;
        $this->modx->getConnection()->failClaimUpdate = true;
        $this->modx->getConnection()->claimUpdateErrorCode = '42S22';
        $this->modx->getConnection()->claimUpdateErrorMessage = 'Unknown column claimed_at';

        $result = sxQueueDeliver::send($queue, function () {
            return 'smtp failed';
        });

        $this->assertSame('smtp failed', $result);
        $this->assertCount(0, $this->modx->queues);
    }

    public function testDeliverDoesNotReleaseRowReclaimedByAnotherWorker()
    {
        $queue = $this->queue(30, 'race@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            // Simulate worker B reclaiming the storage row after TTL expired.
            // Keep the worker object's claimed_by stale to model raw-SQL claim.
            $claimedAt = date('Y-m-d H:i:s');
            $expiresAt = date('Y-m-d H:i:s', time() + 900);
            $this->modx->queues[0]->set('claimed_by', 'worker-b-token');
            $this->modx->queues[0]->set('claimed_at', $claimedAt);
            $this->modx->queues[0]->set('expires_at', $expiresAt);

            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertCount(1, $this->modx->queues);
        $row = $this->modx->queues[0];
        $this->assertSame('worker-b-token', $row->get('claimed_by'));
        $this->assertNotNull($row->get('claimed_at'));
        $this->assertNotNull($row->get('expires_at'));
    }

    public function testDeliverDoesNotDropRowReclaimedByAnotherWorkerWhenMaxAttemptsReached()
    {
        $this->modx->options['sendex_queue_max_attempts'] = 1;
        $queue = $this->queue(31, 'race-drop@example.com');
        $queue->set('attempts', 0);
        $this->modx->queues[] = $queue;

        $result = sxQueueDeliver::send($queue, function () {
            $claimedAt = date('Y-m-d H:i:s');
            $expiresAt = date('Y-m-d H:i:s', time() + 900);
            $this->modx->queues[0]->set('claimed_by', 'worker-b-token');
            $this->modx->queues[0]->set('claimed_at', $claimedAt);
            $this->modx->queues[0]->set('expires_at', $expiresAt);

            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertCount(1, $this->modx->queues);
        $this->assertSame('worker-b-token', $this->modx->queues[0]->get('claimed_by'));
    }

    /**
     * @param int $id
     * @param string $email
     * @return sxQueue
     */
    private function queue($id, $email)
    {
        $queue = new sxQueue($this->modx);
        $queue->fromArray(array(
            'id'            => $id,
            'newsletter_id' => 1,
            'subscriber_id' => 2,
            'claimed_at'    => null,
            'attempts'      => 0,
            'expires_at'    => null,
            'email_to'      => $email,
            'email_subject' => 'S',
            'email_body'    => 'B',
            'email_from'    => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'   => 'from@example.com',
        ));

        return $queue;
    }
}
