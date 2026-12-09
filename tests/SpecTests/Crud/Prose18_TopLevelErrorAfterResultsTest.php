<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\Crud;

use MongoDB\ClientBulkWrite;
use MongoDB\Driver\Command;
use MongoDB\Driver\Exception\BulkWriteCommandException;
use MongoDB\Tests\SpecTests\FunctionalTestCase;

/**
 * Prose test 18: MongoClient.bulkWrite reports a top-level error that occurs after results are observed
 *
 * @see https://github.com/mongodb/specifications/tree/master/source/crud/tests#18-mongoclientbulkwrite-reports-a-top-level-error-that-occurs-after-results-are-observed
 */
class Prose18_TopLevelErrorAfterResultsTest extends FunctionalTestCase
{
    public function testTopLevelErrorAfterResults(): void
    {
        $this->skipIfServerVersion('<', '8.0', 'bulkWrite command is not supported');

        $client = self::createTestClient(null, ['retryWrites' => false]);
        $server = $client->getManager()->selectServer();
        $hello = $server->executeCommand('admin', new Command(['hello' => 1]))->toArray()[0];
        $maxWriteBatchSize = $hello->maxWriteBatchSize ?? null;
        self::assertIsInt($maxWriteBatchSize);

        $this->configureFailPoint([
            'configureFailPoint' => 'failCommand',
            'mode' => ['skip' => 1],
            'data' => [
                'failCommands' => ['bulkWrite'],
                'errorCode' => 8,
            ],
        ], $server);

        $this->dropCollection($this->getDatabaseName(), $this->getCollectionName());
        $collection = $client->selectCollection($this->getDatabaseName(), $this->getCollectionName());
        $bulkWrite = ClientBulkWrite::createWithCollection($collection);

        for ($i = 0; $i < $maxWriteBatchSize + 1; ++$i) {
            $bulkWrite->insertOne(['a' => 'b']);
        }

        try {
            $client->bulkWrite($bulkWrite);
            self::fail('BulkWriteCommandException was not thrown');
        } catch (BulkWriteCommandException $e) {
            $errorReply = $e->getErrorReply();
            self::assertNotNull($errorReply);
            self::assertSame(8, $errorReply['code'] ?? null);

            $partialResult = $e->getPartialResult();
            self::assertNotNull($partialResult);
            self::assertSame($maxWriteBatchSize, $partialResult->getInsertedCount());
        }
    }
}
