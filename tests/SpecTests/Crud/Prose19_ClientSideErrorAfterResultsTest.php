<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\Crud;

use MongoDB\ClientBulkWrite;
use MongoDB\Driver\Command;
use MongoDB\Driver\Exception\BulkWriteCommandException;
use MongoDB\Driver\Exception\InvalidArgumentException;
use MongoDB\Tests\SpecTests\FunctionalTestCase;

use function str_repeat;

/**
 * Prose test 19: MongoClient.bulkWrite reports a client-side error that occurs after results are observed
 *
 * @see https://github.com/mongodb/specifications/tree/master/source/crud/tests#19-mongoclientbulkwrite-reports-a-client-side-error-that-occurs-after-results-are-observed
 */
class Prose19_ClientSideErrorAfterResultsTest extends FunctionalTestCase
{
    public function testClientSideErrorAfterResults(): void
    {
        $this->skipIfServerVersion('<', '8.0', 'bulkWrite command is not supported');

        $client = self::createTestClient(null, ['retryWrites' => false]);
        $server = $client->getManager()->selectServer();
        $hello = $server->executeCommand('admin', new Command(['hello' => 1]))->toArray()[0];
        $maxWriteBatchSize = $hello->maxWriteBatchSize ?? null;
        $maxMessageSizeBytes = $hello->maxMessageSizeBytes ?? null;
        self::assertIsInt($maxWriteBatchSize);
        self::assertIsInt($maxMessageSizeBytes);

        $this->dropCollection($this->getDatabaseName(), $this->getCollectionName());
        $collection = $client->selectCollection($this->getDatabaseName(), $this->getCollectionName());
        $bulkWrite = ClientBulkWrite::createWithCollection($collection);

        for ($i = 0; $i < $maxWriteBatchSize; ++$i) {
            $bulkWrite->insertOne(['a' => 'b']);
        }

        // A replacement starting with "$" is rejected when added to the builder.
        // An oversized replacement triggers client-side validation during batching instead.
        $bulkWrite->replaceOne([], ['a' => str_repeat('b', $maxMessageSizeBytes)]);

        try {
            $client->bulkWrite($bulkWrite);
            self::fail('BulkWriteCommandException was not thrown');
        } catch (BulkWriteCommandException $e) {
            self::assertInstanceOf(InvalidArgumentException::class, $e->getPrevious());

            $partialResult = $e->getPartialResult();
            self::assertNotNull($partialResult);
            self::assertSame($maxWriteBatchSize, $partialResult->getInsertedCount());
        }
    }
}
