<?php
/**
 * Search Manager plugin for Craft CMS 5.x
 *
 * @link      https://lindemannrock.com
 * @copyright Copyright (c) 2026 LindemannRock
 */

namespace lindemannrock\searchmanager\jobs;

use Craft;
use craft\helpers\Queue;
use craft\queue\BaseJob;
use lindemannrock\base\traits\QueueTtrTrait;
use lindemannrock\logginglibrary\traits\LoggingTrait;
use lindemannrock\searchmanager\models\SearchIndex;
use lindemannrock\searchmanager\SearchManager;
use yii\queue\RetryableJobInterface;

/**
 * Batch Sync Job
 *
 * Drains pending element sync rows in batches.
 *
 * @since 5.46.0
 */
class BatchSyncJob extends BaseJob implements RetryableJobInterface
{
    use QueueTtrTrait;
    use LoggingTrait;

    /**
     * @inheritdoc
     */
    public function canRetry($attempt, $error): bool
    {
        return false;
    }

    /** @inheritdoc */
    public function init(): void
    {
        parent::init();
        $this->setLoggingHandle('search-manager');
    }

    /**
     * Time budget per BatchSyncJob run, in seconds. We claim+process buffer
     * rows in `syncBatchSize` chunks within a single job, looping until the
     * buffer is empty OR this budget is exhausted (whichever comes first).
     *
     * Set well under Craft's default queue TTR (~30s) so the job finishes
     * cleanly before the queue starts considering it stuck. Operators with
     * huge backlogs (Feed Me bulk imports, 10k+ rows) will exhaust the budget
     * on the first pass, drop a continuation job on the queue, and resume.
     *
     */
    private const TIME_BUDGET_SECONDS = 25;

    /** @inheritdoc */
    public function execute($queue): void
    {
        $settings = SearchManager::$plugin->getSettings();
        $repository = SearchManager::$plugin->pendingSyncs;
        $processor = SearchManager::$plugin->pendingSyncProcessor;
        $executionError = null;

        try {
            $repository->purgeOld($settings->pendingMaxAge);

            $started = microtime(true);
            $claimTtl = max(300, $settings->batchFlushInterval * 6);
            $totalClaimed = 0;
            $totalSucceeded = 0;
            $totalFailureGroups = 0;
            $passes = 0;
            $syncedIndexHandles = [];

            // Drain in `syncBatchSize` chunks within a single job until the
            // buffer is empty or our time budget runs out. The chunk size
            // still bounds the SQL UPDATE...WHERE id IN (...) cardinality,
            // but we no longer require N separate job invocations to drain
            // N×chunk-size rows.
            while (true) {
                if ($this->hasExceededTimeBudget($started)) {
                    break;
                }

                $rows = $repository->claim($settings->syncBatchSize, $claimTtl);
                if (empty($rows)) {
                    break;
                }

                $passes++;
                $totalClaimed += count($rows);
                $claimToken = (string)($rows[0]['claimToken'] ?? '');
                if ($claimToken === '') {
                    $this->logWarning('Skipping pending-sync batch with missing claim token', [
                        'rowIds' => array_map(static fn(array $row): int => (int)$row['id'], $rows),
                    ]);
                    break;
                }

                $result = $processor->process($rows);
                $repository->markSucceeded($result['success'], $claimToken);
                foreach ($result['syncedIndexHandles'] as $indexHandle) {
                    $syncedIndexHandles[$indexHandle] = true;
                }
                $totalSucceeded += count($result['success']);

                foreach ($result['failures'] as $failure) {
                    $repository->markRetry(
                        $failure['ids'],
                        $failure['error'],
                        $settings->batchMaxAttempts,
                        $settings->batchFlushInterval,
                        $claimToken,
                    );
                    $totalFailureGroups++;
                }
            }

            if ($totalClaimed > 0) {
                if (!empty($syncedIndexHandles)) {
                    $this->refreshSyncedIndexCounts(array_keys($syncedIndexHandles));
                }

                $this->logInfo('Batch sync run complete', [
                    'passes' => $passes,
                    'claimed' => $totalClaimed,
                    'succeeded' => $totalSucceeded,
                    'failureGroups' => $totalFailureGroups,
                    'durationMs' => (int) round((microtime(true) - $started) * 1000),
                ]);
            }
        } catch (\Throwable $e) {
            $executionError = $e;
            throw $e;
        } finally {
            try {
                $repository->scheduleNextEligibleBatchJob();
            } catch (\Throwable $scheduleError) {
                if ($executionError === null) {
                    throw $scheduleError;
                }

                $this->logError('Unable to schedule pending-sync recovery after job failure', [
                    'exception' => get_class($scheduleError),
                    'error' => $scheduleError->getMessage(),
                ]);
            }
        }
    }

    /**
     * Determine whether this run has exhausted its processing budget.
     */
    protected function hasExceededTimeBudget(float $started): bool
    {
        return (microtime(true) - $started) > self::TIME_BUDGET_SECONDS;
    }

    protected function defaultDescription(): ?string
    {
        $settings = SearchManager::$plugin->getSettings();
        return Craft::t('search-manager', '{pluginName}: Processing pending search syncs', [
            'pluginName' => $settings->getDisplayName(),
        ]);
    }

    /**
     * @param string[] $indexHandles
     */
    private function refreshSyncedIndexCounts(array $indexHandles): void
    {
        $indicesByHandle = [];
        foreach (SearchIndex::findAll() as $index) {
            $indicesByHandle[$index->handle] = $index;
        }

        foreach ($indexHandles as $indexHandle) {
            if (!isset($indicesByHandle[$indexHandle])) {
                continue;
            }

            $index = $indicesByHandle[$indexHandle];
            try {
                if ($index->refreshDocumentCount()) {
                    continue;
                }
            } catch (\Throwable $e) {
                $this->logWarning('Document count refresh failed after sync', [
                    'indexHandle' => $indexHandle,
                    'error' => $e->getMessage(),
                ]);
            }

            Queue::push(new RefreshIndexCountJob(['indexHandle' => $indexHandle]), delay: max(1, SearchManager::$plugin->getSettings()->batchFlushInterval));
        }
    }
}
