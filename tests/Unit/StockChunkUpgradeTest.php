<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxstockchunkupgrade.class.php';
require_once __DIR__ . '/../Support/StockChunkFixtures.php';

class StockChunkUpgradeTest extends TestCase
{
    /** @var FakeModX */
    private $modx;

    /** @var string */
    private $componentPath;

    /** @var array<string,array<int,string>> */
    private $legacy;

    /** @var array<string,string> */
    private $files;

    protected function setUp(): void
    {
        $this->modx = new FakeModX();
        $this->modx->cacheManager = new FakeCacheManager();
        $this->componentPath = dirname(__DIR__, 2) . '/core/components/sendex/';
        $this->legacy = StockChunkFixtures::legacy();
        $this->files = StockChunkFixtures::files();
    }

    public function testRunUpgradesEveryKnownLegacyVariant()
    {
        foreach ($this->legacy as $name => $variants) {
            foreach ($variants as $content) {
                $this->modx->chunks = array();
                $this->modx->chunks[$name] = $this->chunk($name, $content);

                $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

                $this->assertSame(array($name), $result['upgraded']);
                $this->assertSame(array(), $result['warnings']);
                $this->assertSame(array(), $result['errors']);
                $chunk = $this->modx->chunks[$name];
                $this->assertTrue($chunk->saved);
                $this->assertStringContainsString('sendex_csrf', (string) $chunk->get('snippet'));
                $this->assertSame($this->currentContent($name), (string) $chunk->get('snippet'));
            }
        }
        $this->assertNotEmpty($this->modx->cacheManager->refreshes);
    }

    public function testRunMatchesLegacyWithDifferentWhitespace()
    {
        $name = 'tpl.Sendex.subscribe.guest';
        $content = str_replace("\n", ' ', $this->legacy[$name][0]);
        $this->modx->chunks[$name] = $this->chunk($name, $content);

        $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

        $this->assertSame(array($name), $result['upgraded']);
        $this->assertTrue($this->modx->chunks[$name]->saved);
    }

    public function testRunSkipsChunksAlreadyContainingCsrf()
    {
        $name = 'tpl.Sendex.subscribe.guest';
        $current = $this->currentContent($name);
        $this->modx->chunks[$name] = $this->chunk($name, $current);

        $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

        $this->assertSame(array(), $result['upgraded']);
        $this->assertFalse($this->modx->chunks[$name]->saved);
        $this->assertSame($current, (string) $this->modx->chunks[$name]->get('snippet'));
    }

    public function testRunWarnsForCustomChunkWithoutCsrf()
    {
        $name = 'tpl.Sendex.subscribe.guest';
        $this->modx->chunks[$name] = $this->chunk($name, '<form>custom</form>');

        $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

        $this->assertSame(array(), $result['upgraded']);
        $this->assertSame(array($name), $result['warnings']);
        $this->assertFalse($this->modx->chunks[$name]->saved);
        $this->assertNotEmpty(array_filter($this->modx->logs, function ($row) {
            return $row[0] === modX::LOG_LEVEL_WARN && strpos($row[1], 'customized') !== false;
        }));
    }

    public function testRunSkipsMissingChunk()
    {
        $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

        $this->assertSame(array(), $result['upgraded']);
        $this->assertSame(array(), $result['warnings']);
        $this->assertSame(array(), $result['errors']);
    }

    public function testRunLogsErrorWhenSaveFails()
    {
        $name = 'tpl.Sendex.subscribe.guest';
        $chunk = $this->chunk($name, $this->legacy[$name][0]);
        $chunk->saveResult = false;
        $this->modx->chunks[$name] = $chunk;

        $result = sxStockChunkUpgrade::run($this->modx, $this->componentPath);

        $this->assertSame(array(), $result['upgraded']);
        $this->assertSame(array($name), $result['errors']);
        $this->assertNotEmpty(array_filter($this->modx->logs, function ($row) {
            return $row[0] === modX::LOG_LEVEL_ERROR && strpos($row[1], 'Failed to save') !== false;
        }));
    }

    public function testRunLogsErrorWhenPackagedFileMissing()
    {
        $name = 'tpl.Sendex.subscribe.guest';
        $this->modx->chunks[$name] = $this->chunk($name, $this->legacy[$name][0]);
        $tmp = sys_get_temp_dir() . '/sendex-chunks-missing-' . uniqid('', true);
        mkdir($tmp, 0777, true);

        $result = sxStockChunkUpgrade::run($this->modx, $tmp);

        $this->assertSame(array($name), $result['errors']);
        $this->assertFalse($this->modx->chunks[$name]->saved);
        rmdir($tmp);
    }

    /**
     * @param string $name
     * @param string $content
     * @return modChunk
     */
    private function chunk($name, $content)
    {
        $chunk = new modChunk($this->modx);
        $chunk->set('name', $name);
        $chunk->set('snippet', $content);

        return $chunk;
    }

    /**
     * @param string $name
     * @return string
     */
    private function currentContent($name)
    {
        return (string) file_get_contents(
            $this->componentPath . 'elements/chunks/chunk.' . $this->files[$name] . '.tpl'
        );
    }
}
