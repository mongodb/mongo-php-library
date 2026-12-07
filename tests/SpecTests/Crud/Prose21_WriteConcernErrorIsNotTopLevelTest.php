<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\Crud;

use MongoDB\ClientBulkWrite;
use MongoDB\Driver\Command;
use MongoDB\Driver\Exception\BulkWriteCommandException;
use MongoDB\Tests\SpecTests\FunctionalTestCase;

/**
 * Prose test 21: MongoClient.bulkWrite does not report a write concern error as a top-level error
 *
 * @see https://github.com/mongodb/specifications/tree/master/source/crud/tests#21-mongoclientbulkwrite-does-not-report-a-write-concern-error-as-a-top-level-error
 */
class Prose21_WriteConcernErrorIsNotTopLevelTest extends FunctionalTestCase
{
    public function testWriteConcernErrorIsNotTopLevel(): void
    {
        $this->skipIfServerVersion('<', '8.0', 'bulkWrite command is not supported');

        $client = self::createTestClient(null, ['retryWrites' => false]);
        $server = $client->getManager()->selectServer();
        $hello = $server->executeCommand('admin', new Command(['hello' => 1]))->toArray()[0];
        $maxWriteBatchSize = $hello->maxWriteBatchSize ?? null;
        self::assertIsInt($maxWriteBatchSize);

        $this->configureFailPoint([
            'configureFailPoint' => 'failCommand',
            'mode' => ['times' => 2],
            'data' => [
                'failCommands' => ['bulkWrite'],
                'writeConcernError' => [
                    'code' => 91,
                    'errmsg' => 'Replication is being shut down',
                ],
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
            self::assertCount(2, $e->getWriteConcernErrors());
            self::assertSame([], $e->getWriteErrors());
            self::assertNull($e->getErrorReply());
            self::assertNull($e->getPrevious());
            self::assertSame(0, $e->getCode());

            $partialResult = $e->getPartialResult();
            self::assertNotNull($partialResult);
            self::assertSame($maxWriteBatchSize + 1, $partialResult->getInsertedCount());
        }
    }
}
