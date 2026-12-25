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
use craft\web\Request;
use craft\web\Response;
use lindemannrock\searchmanager\controllers\AnalyticsController;
use lindemannrock\searchmanager\SearchManager;
use lindemannrock\searchmanager\tests\TestCase;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * @since 5.58.0
 */
final class AnalyticsWorkbookTest extends TestCase
{
    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            Craft::$app->getSites()->refreshSites();
        }
    }

    public function testQueriesAndVersionsStayTextAlongsideNumericMetrics(): void
    {
        $this->forcePluginEdition(SearchManager::EDITION_PRO);
        $this->actingAs(new \craft\elements\User(['admin' => true]));
        Craft::$app->getSites()->refreshSites();
        $siteId = Craft::$app->getSites()->getPrimarySite()->id;
        $uid = \craft\helpers\StringHelper::UUID();
        $db = Craft::$app->getDb();
        $db->createCommand()->insert('{{%searchmanager_analytics}}', [
            'indexHandle' => 'workbook',
            'query' => '1E5',
            'normalizedQuery' => '1e5',
            'resultsCount' => 0,
            'isHit' => 0,
            'wasRedirected' => 0,
            'executionTime' => 12.25,
            'backend' => 'mysql',
            'siteId' => $siteId,
            'browserVersion' => '123.0',
            'apiKeyPrefix' => '12345',
            'uid' => $uid,
        ])->execute();
        try {
            $sheets = $this->download(
                ['siteId' => $siteId],
                static fn() => (new AnalyticsController('analytics', SearchManager::$plugin))->actionExport(),
            );
            self::assertCount(9, $sheets);
            $rows = $sheets[0];
            $index = array_search('workbook', array_column($rows, 9), true);
            self::assertNotFalse($index);
            self::assertSame('1E5', $rows[$index][2]);
            self::assertSame(0, $rows[$index][4]);
            self::assertSame(12.25, $rows[$index][15]);
            self::assertSame('12345', $rows[$index][16]);
            self::assertSame('123.0', $rows[$index][23]);

            self::assertContains('1E5', array_column($sheets[8], 0));

            $gaps = $this->download(
                ['siteId' => $siteId, 'type' => 'recent'],
                static fn() => (new AnalyticsController('analytics', SearchManager::$plugin))->actionExportContentGaps(),
            );
            self::assertContains('1E5', array_column($gaps[0], 0));
        } finally {
            $db->createCommand()->delete('{{%searchmanager_analytics}}', ['uid' => $uid])->execute();
        }
    }

    private function download(array $params, callable $action): array
    {
        $app = Craft::$app;
        $request = $app->getRequest();
        $response = $app->getResponse();
        $post = new class() extends Request {
            public function getIsPost(): bool
            {
                return true;
            }
        };
        $post->setBodyParams($params + ['format' => 'xlsx', 'dateRange' => 'all']);
        try {
            $app->set('request', $post);
            $app->set('response', new Response());
            $bytes = $action()->content;
        } finally {
            $app->set('request', $request);
            $app->set('response', $response);
        }

        $path = $this->createTrackedTempDirectory('workbook-') . '/export.xlsx';
        self::assertSame(strlen($bytes), file_put_contents($path, $bytes));
        $book = (new Xlsx())->load($path);
        try {
            $sheets = [];
            foreach ($book->getAllSheets() as $sheet) {
                $sheets[] = $sheet->toArray(null, false, false);
            }
            return $sheets;
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
