<?php
/**
 * Search Manager plugin for Craft CMS 5.x
 *
 * @link      https://lindemannrock.com
 * @copyright Copyright (c) 2026 LindemannRock
 */

declare(strict_types=1);

namespace lindemannrock\searchmanager\tests\Integration;

use Craft;
use craft\helpers\DateTimeHelper;
use craft\queue\Queue;
use lindemannrock\searchmanager\jobs\RebuildIndexJob;
use lindemannrock\searchmanager\SearchManager;
use lindemannrock\searchmanager\services\BackendService;
use lindemannrock\searchmanager\tests\TestCase;
use yii\queue\ExecEvent;

/**
 * @since 5.57.1
 */
final class RebuildReservationTest extends TestCase
{
    private const INDEX = 'fixtureEntries';
    private RebuildRecordingBackend $backend;
    private Queue $queue;
    private array $attempts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backend = new RebuildRecordingBackend();
        $this->swapPluginComponent('search-manager', 'backend', $this->backend);
        SearchManager::$plugin->getSettings()->enableCacheWarming = false;
        $queue = Craft::$app->getQueue();
        self::assertInstanceOf(Queue::class, $queue);
        $this->queue = $queue;
        $this->queue->on(Queue::EVENT_BEFORE_EXEC, function(ExecEvent $event): void {
            $this->attempts[] = $event->attempt;
        });
    }

    public function testLostAcknowledgementRequiresManualRetryBeforeAnotherRebuild(): void
    {
        $job = new RebuildIndexJob(['indexHandle' => self::INDEX]);
        $id = (string)$this->queue->push($job);
        // Interrupt after the body returns and before Craft acknowledges the row.
        $interruption = new \RuntimeException('Lost acknowledgement');
        $interrupt = static function() use ($interruption): void {
            throw $interruption;
        };
        $this->queue->on(Queue::EVENT_AFTER_EXEC, $interrupt);
        try {
            $this->queue->executeJob($id);
            self::fail('The acknowledgement boundary was not reached.');
        } catch (\RuntimeException $error) {
            self::assertSame($interruption, $error);
        } finally {
            $this->queue->off(Queue::EVENT_AFTER_EXEC, $interrupt);
        }

        $firstRebuild = ['clear 0 to 0', 'index 2 to 2', 'index 2 to 4'];
        self::assertSame($firstRebuild, $this->backend->calls);
        self::assertSame(Queue::STATUS_RESERVED, $this->queue->status($id));

        DateTimeHelper::pause(new \DateTime('@' . (time() + $job->getTtr() + 1)));
        try {
            self::assertTrue($this->queue->executeJob($id));
        } finally {
            DateTimeHelper::resume();
        }

        self::assertSame($firstRebuild, $this->backend->calls);
        self::assertSame([1, 2], $this->attempts);
        self::assertSame(Queue::STATUS_FAILED, $this->queue->status($id));
        self::assertStringContainsString('manual retry', $this->queue->getJobDetails($id)['error']);
        self::assertFalse($this->queue->executeJob($id));

        $this->queue->retry($id);
        self::assertTrue($this->queue->executeJob($id));
        self::assertSame([1, 2, 1], $this->attempts);
        self::assertSame([...$firstRebuild, 'clear 4 to 0', 'index 2 to 2', 'index 2 to 4'], $this->backend->calls);
        self::assertSame(Queue::STATUS_DONE, $this->queue->status($id));
    }

    public function testBackendFailureStopsOnFirstReservation(): void
    {
        $this->backend->failClear = true;
        $id = (string)$this->queue->push(new RebuildIndexJob(['indexHandle' => self::INDEX]));
        self::assertTrue($this->queue->executeJob($id));
        self::assertSame(Queue::STATUS_FAILED, $this->queue->status($id));
        self::assertStringContainsString('backend clear failed', $this->queue->getJobDetails($id)['error']);
        self::assertFalse($this->queue->executeJob($id));
        self::assertSame([1], $this->attempts);
        self::assertSame([], $this->backend->calls);
    }
}

/**
 * @since 5.57.1
 */
final class RebuildRecordingBackend extends BackendService
{
    public array $calls = [];
    public bool $failClear = false;

    public function clearIndex(string $indexName): bool
    {
        if ($this->failClear) {
            throw new \RuntimeException('Backend unavailable');
        }
        $before = $this->getDocumentCount($indexName);
        $result = parent::clearIndex($indexName);
        $this->calls[] = "clear $before to " . $this->getDocumentCount($indexName);
        return $result;
    }

    public function batchIndex(string $indexName, array $items): bool
    {
        $result = parent::batchIndex($indexName, $items);
        $this->calls[] = 'index ' . count($items) . ' to ' . $this->getDocumentCount($indexName);
        return $result;
    }
}
