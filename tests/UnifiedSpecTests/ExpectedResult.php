<?php

namespace MongoDB\Tests\UnifiedSpecTests;

use MongoDB\BulkWriteResult;
use MongoDB\DeleteResult;
use MongoDB\Driver\BulkWriteCommandResult;
use MongoDB\Driver\WriteResult;
use MongoDB\InsertManyResult;
use MongoDB\InsertOneResult;
use MongoDB\Tests\UnifiedSpecTests\Constraint\Matches;
use MongoDB\UpdateResult;
use stdClass;

use function array_filter;
use function is_object;
use function PHPUnit\Framework\assertThat;
use function property_exists;

final class ExpectedResult
{
    private Matches|null $constraint = null;

    /**
     * ID of the entity yielding the result. This is mainly used to associate
     * entities with a root client for collation of observed events.
     */
    private string|null $yieldingEntityId = null;

    public function __construct(stdClass $o, private EntityMap $entityMap, string|null $yieldingEntityId = null)
    {
        if (property_exists($o, 'expectResult')) {
            $this->constraint = new Matches($o->expectResult, $entityMap);
        }

        $this->yieldingEntityId = $yieldingEntityId;
    }

    public function assert($actual, string|null $saveResultAsEntity = null): void
    {
        if ($this->constraint === null && $saveResultAsEntity === null) {
            return;
        }

        $actual = self::prepare($actual);

        if ($this->constraint !== null) {
            assertThat($actual, $this->constraint);
        }

        if ($saveResultAsEntity !== null) {
            $this->entityMap->set($saveResultAsEntity, $actual, $this->yieldingEntityId);
        }
    }

    private static function prepare($value)
    {
        if (! is_object($value)) {
            return $value;
        }

        if ($value instanceof BulkWriteCommandResult) {
            return self::prepareBulkWriteCommandResult($value);
        }

        if (
            $value instanceof BulkWriteResult
            || $value instanceof WriteResult
            || $value instanceof DeleteResult
            || $value instanceof InsertOneResult
            || $value instanceof InsertManyResult
            || $value instanceof UpdateResult
        ) {
            return self::prepareWriteResult($value);
        }

        return $value;
    }

    private static function prepareBulkWriteCommandResult(BulkWriteCommandResult $result): array
    {
        $retval = ['acknowledged' => $result->isAcknowledged()];

        if (! $retval['acknowledged']) {
            return $retval;
        }

        $retval = [
            'deletedCount' => $result->getDeletedCount(),
            'insertedCount' => $result->getInsertedCount(),
            'matchedCount' => $result->getMatchedCount(),
            'modifiedCount' => $result->getModifiedCount(),
            'upsertedCount' => $result->getUpsertedCount(),
        ];

        /* Tests use $$unsetOrMatches to expect either no key or an empty
         * document when verboseResults=false, so filter out null values. */
        $retval += array_filter(
            [
                'deleteResults' => $result->getDeleteResults()?->toPHP(),
                'insertResults' => $result->getInsertResults()?->toPHP(),
                'updateResults' => $result->getUpdateResults()?->toPHP(),
            ],
            static fn ($value) => $value !== null,
        );

        return $retval;
    }

    private static function prepareWriteResult($value): array
    {
        $result = ['acknowledged' => $value->isAcknowledged()];

        if (! $result['acknowledged']) {
            return $result;
        }

        if ($value instanceof BulkWriteResult || $value instanceof WriteResult) {
            $result['deletedCount'] = $value->getDeletedCount();
            $result['insertedCount'] = $value->getInsertedCount();
            $result['matchedCount'] = $value->getMatchedCount();
            $result['modifiedCount'] = $value->getModifiedCount();
            $result['upsertedCount'] = $value->getUpsertedCount();
            $result['upsertedIds'] = (object) $value->getUpsertedIds();
        }

        // WriteResult does not provide insertedIds (see: PHPLIB-428)
        if ($value instanceof BulkWriteResult) {
            $result['insertedIds'] = (object) $value->getInsertedIds();
        }

        if ($value instanceof DeleteResult) {
            $result['deletedCount'] = $value->getDeletedCount();
        }

        if ($value instanceof InsertManyResult) {
            $result['insertedCount'] = $value->getInsertedCount();
            $result['insertedIds'] = (object) $value->getInsertedIds();
        }

        if ($value instanceof InsertOneResult) {
            $result['insertedCount'] = $value->getInsertedCount();
            $result['insertedId'] = $value->getInsertedId();
        }

        if ($value instanceof UpdateResult) {
            $result['matchedCount'] = $value->getMatchedCount();
            $result['modifiedCount'] = $value->getModifiedCount();
            $result['upsertedCount'] = $value->getUpsertedCount();
            $result['upsertedId'] = $value->getUpsertedId();
        }

        return $result;
    }
}
