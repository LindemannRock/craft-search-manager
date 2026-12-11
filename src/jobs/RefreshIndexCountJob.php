<?php
/**
 * Search Manager plugin for Craft CMS 5.x
 *
 * @link      https://lindemannrock.com
 * @copyright Copyright (c) 2026 LindemannRock
 */

namespace lindemannrock\searchmanager\jobs;

use craft\queue\BaseJob;
use lindemannrock\base\traits\QueueTtrTrait;
use lindemannrock\searchmanager\models\SearchIndex;
use lindemannrock\searchmanager\SearchManager;
use yii\queue\RetryableJobInterface;

/**
 * Recover stored counts independently of completed document writes.
 *
 * @since 5.57.1
 */
class RefreshIndexCountJob extends BaseJob implements RetryableJobInterface
{
    use QueueTtrTrait;

    public string $indexHandle;

    /** @inheritdoc */
    public function execute($queue): void
    {
        $index = SearchIndex::findByHandle($this->indexHandle);
        if (!$index || !$index->enabled) {
            return;
        }

        if (!SearchManager::$plugin->dependencies->isIndexAvailable($this->indexHandle)) {
            return;
        }

        if (!$index->refreshDocumentCount()) {
            throw new \RuntimeException("Unable to refresh document count for {$this->indexHandle}.");
        }
    }

    /** @inheritdoc */
    public function canRetry($attempt, $error): bool
    {
        return $attempt < SearchManager::$plugin->getSettings()->batchMaxAttempts;
    }
}
