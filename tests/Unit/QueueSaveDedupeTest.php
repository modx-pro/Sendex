<?php

use PHPUnit\Framework\TestCase;

class QueueSaveDedupeTest extends TestCase
{
    /** @var string */
    private $realClass;

    protected function setUp(): void
    {
        if (!class_exists('SxQueueStorageBase', false)) {
            eval($this->baseClassSource());
        }

        $this->realClass = 'RealSxQueue158_' . spl_object_id($this);
        $source = file_get_contents(dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueue.class.php');
        $source = preg_replace('/^<\?php\s*/', '', $source, 1);
        $source = str_replace('class sxQueue extends xPDOSimpleObject', 'class ' . $this->realClass . ' extends SxQueueStorageBase', $source);
        $source = preg_replace('/^require_once\s+.*?;\s*$/m', '', $source);
        eval($source);
    }

    public function testExistingRowSavePersistsChangesToStorage()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $queue = $this->makeQueue($modx, $this->queueFields(array(
            'id'         => 7,
            'claimed_at' => '2026-01-01 00:00:00',
            'expires_at' => '2026-01-01 00:15:00',
            'attempts'   => 1,
        )));
        $queue->_new = false;
        $hash = $this->hashFor($queue);
        $queue->set('hash', $hash);
        $queue->persisted = $queue->toArray();
        $modx->storageRows[7] = $queue->toArray();
        // getCount() reads from $modx->queues (in-memory collection), so register the DB row there too.
        // The stored row carries the same dedupe hash as the object: this is the #158 trigger.
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[7]);

        // Simulate releaseClaimForRetry(): mutate object, then save.
        $queue->set('claimed_at', null);
        $queue->set('expires_at', null);

        $result = $queue->save();

        $this->assertTrue($result);
        $this->assertNull($modx->storageRows[7]['claimed_at']);
        $this->assertNull($modx->storageRows[7]['expires_at']);
        $this->assertSame('user@example.com', $modx->storageRows[7]['email_to']);
    }

    public function testNewRowWithDuplicateHashIsSkipped()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $existing = $this->makeQueue($modx, $this->queueFields(array('id' => 1)));
        $existingHash = $this->hashFor($existing);
        $modx->storageRows[1] = $existing->toArray() + array('hash' => $existingHash, 'id' => 1);
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[1]);

        $duplicate = $this->makeQueue($modx, $this->queueFields());
        $duplicate->_new = true;

        $result = $duplicate->save();

        $this->assertTrue($result);
        $this->assertCount(1, $modx->storageRows);
    }

    public function testNewRowWithoutDuplicateIsPersistedToStorage()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $queue = $this->makeQueue($modx, $this->queueFields(array('email_to' => 'new@example.com')));
        $queue->_new = true;

        $result = $queue->save();

        $this->assertTrue($result);
        $this->assertCount(1, $modx->storageRows);
        $row = reset($modx->storageRows);
        $this->assertSame('new@example.com', $row['email_to']);
        $this->assertNotEmpty($row['hash']);
    }

    public function testHeaderChangeStillDedupesPendingSubscriber()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $existing = $this->makeQueue($modx, $this->queueFields(array(
            'id'            => 1,
            'email_subject' => 'Old subject',
            'email_from'    => 'old@example.com',
        )));
        $existingHash = $this->hashFor($existing);
        $modx->storageRows[1] = $existing->toArray() + array('hash' => $existingHash, 'id' => 1);
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[1]);

        $duplicate = $this->makeQueue($modx, $this->queueFields(array(
            'email_subject' => 'New subject',
            'email_from'    => 'new@example.com',
        )));
        $duplicate->_new = true;

        $result = $duplicate->save();

        $this->assertTrue($result);
        $this->assertCount(1, $modx->storageRows);
    }

    public function testLegacyHashStillBlocksRequeueByIdentity()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $legacyHash = sha1(serialize(array(
            'subscriber_id'   => 2,
            'newsletter_id'   => 1,
            'email_to'        => 'user@example.com',
            'email_subject'   => 'Subj',
            'email_from'      => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'     => 'reply@example.com',
        )));
        $modx->storageRows[1] = $this->queueFields(array('id' => 1, 'hash' => $legacyHash));
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[1]);

        $duplicate = $this->makeQueue($modx, $this->queueFields(array(
            'email_subject' => 'Changed after #160',
        )));
        $duplicate->_new = true;

        $result = $duplicate->save();

        $this->assertTrue($result);
        $this->assertCount(1, $modx->storageRows);
    }

    public function testGuestSubscriberIdZeroDoesNotCollideAcrossEmails()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $first = $this->makeQueue($modx, $this->queueFields(array(
            'id'            => 1,
            'subscriber_id' => 0,
            'email_to'      => 'one@example.com',
        )));
        $firstHash = $this->hashFor($first);
        $modx->storageRows[1] = $first->toArray() + array('hash' => $firstHash, 'id' => 1);
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[1]);

        $second = $this->makeQueue($modx, $this->queueFields(array(
            'subscriber_id' => 0,
            'email_to'      => 'two@example.com',
        )));
        $second->_new = true;

        $result = $second->save();

        $this->assertTrue($result);
        $this->assertCount(2, $modx->storageRows);
    }

    public function testGuestSubscriberIdZeroDedupesSameEmail()
    {
        $modx = new FakeModX();
        $modx->storageRows = array();

        $existing = $this->makeQueue($modx, $this->queueFields(array(
            'id'            => 1,
            'subscriber_id' => 0,
            'email_to'      => 'guest@example.com',
            'email_subject' => 'Old',
        )));
        $existingHash = $this->hashFor($existing);
        $modx->storageRows[1] = $existing->toArray() + array('hash' => $existingHash, 'id' => 1);
        $modx->queues[] = $this->stubForCount($modx, $modx->storageRows[1]);

        $duplicate = $this->makeQueue($modx, $this->queueFields(array(
            'subscriber_id' => 0,
            'email_to'      => 'guest@example.com',
            'email_subject' => 'New',
        )));
        $duplicate->_new = true;

        $result = $duplicate->save();

        $this->assertTrue($result);
        $this->assertCount(1, $modx->storageRows);
    }

    public function testDeliverSendFailurePersistsClaimReleaseInStorage()
    {
        $modx = new FakeModX();
        $modx->connect();
        $modx->storageRows = array();

        $queue = $this->makeQueue($modx, $this->queueFields(array(
            'id'         => 7,
            'claimed_at' => null,
            'expires_at' => null,
            'attempts'   => 0,
        )));
        $queue->_new = false;
        $hash = $this->hashFor($queue);
        $queue->set('hash', $hash);
        $modx->queues[] = $queue;

        // DB/storage already contains a claimed row (as after atomic SQL claim).
        $modx->storageRows[7] = array_merge($queue->toArray(), array(
            'claimed_at' => '2026-01-01 00:00:00',
            'expires_at' => '2026-01-01 00:15:00',
            'attempts'   => 1,
        ));

        // Deliver claims via SQL (mutates object, not storageRows), fails, then releases via save().
        $result = sxQueueDeliver::send($queue, function () {
            return 'SMTP down';
        });

        $this->assertSame('SMTP down', $result);
        $this->assertNull($modx->storageRows[7]['claimed_at']);
        $this->assertNotEmpty($modx->storageRows[7]['expires_at']);
    }

    /**
     * @param FakeModX $modx
     * @param array $fields
     * @return object
     */
    private function makeQueue($modx, array $fields)
    {
        $class = $this->realClass;
        $queue = new $class($modx);
        $queue->fromArray($fields);

        return $queue;
    }

    /**
     * @param array $overrides
     * @return array
     */
    private function queueFields(array $overrides = array())
    {
        return array_merge(array(
            'subscriber_id'   => 2,
            'newsletter_id'   => 1,
            'email_to'        => 'user@example.com',
            'email_subject'   => 'Subj',
            'email_body'      => 'Body',
            'email_from'      => 'from@example.com',
            'email_from_name' => 'From',
            'email_reply'     => 'reply@example.com',
        ), $overrides);
    }

    /**
     * @param object $queue
     * @return string
     */
    private function hashFor($queue)
    {
        $subscriberId = (int) $queue->get('subscriber_id');
        $fields = array(
            'subscriber_id' => $subscriberId,
            'newsletter_id' => (int) $queue->get('newsletter_id'),
        );
        if ($subscriberId <= 0) {
            $fields['email_to'] = (string) $queue->get('email_to');
        }

        return sha1(serialize($fields));
    }

    /**
     * Register a DB row in the in-memory collection used by FakeModX::getCount().
     *
     * @param FakeModX $modx
     * @param array $row
     * @return sxQueue
     */
    private function stubForCount($modx, array $row)
    {
        $stub = new sxQueue($modx);
        $stub->fromArray($row);

        return $stub;
    }

    /**
     * @return string
     */
    private function baseClassSource()
    {
        return <<<'CODE'
class SxQueueStorageBase extends xPDOSimpleObject
{
    /** @var bool */
    public $_new = true;

    /** @var array */
    public $persisted = array();

    public function isNew()
    {
        return (bool) $this->_new;
    }

    public function save($cacheFlag = null)
    {
        $id = (int) $this->get('id');
        if ($id <= 0) {
            $id = count($this->xpdo->storageRows) + 1;
            foreach (array_keys($this->xpdo->storageRows) as $existingId) {
                if ((int) $existingId >= $id) {
                    $id = (int) $existingId + 1;
                }
            }
            $this->set('id', $id);
        }

        $this->xpdo->storageRows[$id] = $this->toArray();
        $this->persisted = $this->xpdo->storageRows[$id];
        $this->_new = false;

        return true;
    }
}
CODE;
    }
}
