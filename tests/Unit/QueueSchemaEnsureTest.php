<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxqueueschema.class.php';

class QueueSchemaEnsureTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        sxQueueSchema::resetEnsured();
    }

    public function testEnsureAddsMissingClaimColumns()
    {
        $connection = $this->modx->getConnection();
        $this->assertNotContains('claimed_at', $connection->queueSchemaColumns);

        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertContains('claimed_at', $connection->queueSchemaColumns);
        $this->assertContains('claimed_by', $connection->queueSchemaColumns);
        $this->assertContains('attempts', $connection->queueSchemaColumns);
        $this->assertContains('expires_at', $connection->queueSchemaColumns);

        $alters = array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'ALTER TABLE ') === 0;
        });
        $this->assertCount(1, $alters);
    }

    public function testEnsureIsIdempotentWhenColumnsExist()
    {
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array_merge($connection->queueSchemaColumns, array(
            'claimed_at',
            'claimed_by',
            'attempts',
            'expires_at',
        ));

        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertSame(array(), array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'ALTER TABLE ') === 0;
        }));

        $before = count($connection->executions);
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertSame($before, count($connection->executions));
    }

    public function testSendexConstructorWiresSchemaEnsure()
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sendex.class.php'
        );

        $this->assertStringContainsString('sxQueueSchema::ensureClaimFields', $source);
        $this->assertStringContainsString('sxqueueschema.class.php', $source);
    }

    public function testEnsureUsesCacheToSkipShowColumnsAfterReset()
    {
        $cacheManager = new FakeCacheManager();
        $this->modx->cacheManager = $cacheManager;
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array_merge($connection->queueSchemaColumns, array(
            'claimed_at',
            'claimed_by',
            'attempts',
            'expires_at',
        ));

        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertNotEmpty($cacheManager->sets);

        sxQueueSchema::resetEnsured();
        $before = count($connection->executions);
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertSame($before, count($connection->executions));
    }

    public function testEnsureSkipsDbProbeWhenCacheHit()
    {
        $cacheManager = new FakeCacheManager();
        $cacheManager->store['queue_schema_claim_fields_v2'] = true;
        $this->modx->cacheManager = $cacheManager;
        $connection = $this->modx->getConnection();

        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertSame(array(), $connection->executions);
    }

    public function testEnsureFallsBackWhenCacheManagerUnavailable()
    {
        $this->modx->cacheManager = null;
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array_merge($connection->queueSchemaColumns, array(
            'claimed_at',
            'claimed_by',
            'attempts',
            'expires_at',
        ));

        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));
        $this->assertNotEmpty($connection->executions);
    }

    public function testClearCacheResetsStaticAndDeletesCacheEntry()
    {
        $cacheManager = new FakeCacheManager();
        $cacheManager->store['queue_schema_claim_fields_v2'] = true;
        $this->modx->cacheManager = $cacheManager;
        sxQueueSchema::resetEnsured();
        // prime static
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));

        sxQueueSchema::clearCache($this->modx);
        $this->assertArrayNotHasKey('queue_schema_claim_fields_v2', $cacheManager->store);
    }

    public function testClearCacheRestoresSafetyPathForIncompleteSchema()
    {
        $cacheManager = new FakeCacheManager();
        $cacheManager->store['queue_schema_claim_fields_v2'] = true;
        $this->modx->cacheManager = $cacheManager;
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array(
            'id',
            'newsletter_id',
            'subscriber_id',
        );
        $connection->executions = array();
        sxQueueSchema::resetEnsured();

        sxQueueSchema::clearCache($this->modx);
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));

        $showColumns = array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'SHOW COLUMNS') === 0;
        });
        $alters = array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'ALTER TABLE ') === 0;
        });
        $this->assertNotEmpty($showColumns);
        $this->assertNotEmpty($alters);
        $this->assertContains('claimed_at', $connection->queueSchemaColumns);
        $this->assertContains('claimed_by', $connection->queueSchemaColumns);
        $this->assertContains('attempts', $connection->queueSchemaColumns);
        $this->assertContains('expires_at', $connection->queueSchemaColumns);
    }

    public function testClearCacheFallsBackWhenDeleteReturnsFalse()
    {
        $cacheManager = new FakeCacheManager();
        $cacheManager->store['queue_schema_claim_fields_v2'] = true;
        $cacheManager->deleteResult = false;
        $this->modx->cacheManager = $cacheManager;
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array(
            'id',
            'newsletter_id',
            'subscriber_id',
        );
        $connection->executions = array();
        sxQueueSchema::resetEnsured();

        sxQueueSchema::clearCache($this->modx);
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));

        $showColumns = array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'SHOW COLUMNS') === 0;
        });
        $this->assertNotEmpty($showColumns);
        $this->assertContains('claimed_at', $connection->queueSchemaColumns);
        $this->assertContains('claimed_by', $connection->queueSchemaColumns);
        $this->assertContains('attempts', $connection->queueSchemaColumns);
        $this->assertContains('expires_at', $connection->queueSchemaColumns);
    }

    public function testClearCacheFallsBackWhenDeleteThrows()
    {
        $cacheManager = new FakeCacheManager();
        $cacheManager->store['queue_schema_claim_fields_v2'] = true;
        $cacheManager->throwOnDelete = true;
        $this->modx->cacheManager = $cacheManager;
        $connection = $this->modx->getConnection();
        $connection->queueSchemaColumns = array(
            'id',
            'newsletter_id',
            'subscriber_id',
        );
        $connection->executions = array();
        sxQueueSchema::resetEnsured();

        sxQueueSchema::clearCache($this->modx);
        $this->assertTrue(sxQueueSchema::ensureClaimFields($this->modx));

        $showColumns = array_filter($connection->executions, static function ($item) {
            return stripos($item['sql'], 'SHOW COLUMNS') === 0;
        });
        $this->assertNotEmpty($showColumns);
        $this->assertContains('claimed_at', $connection->queueSchemaColumns);
        $this->assertContains('claimed_by', $connection->queueSchemaColumns);
        $this->assertContains('attempts', $connection->queueSchemaColumns);
        $this->assertContains('expires_at', $connection->queueSchemaColumns);
    }
}
