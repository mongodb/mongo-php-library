<?php

/**
 * THIS FILE IS AUTO-GENERATED. ANY CHANGES WILL BE LOST!
 */

declare(strict_types=1);

namespace MongoDB\Builder\Stage;

use DateTimeInterface;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Document;
use MongoDB\BSON\PackedArray;
use MongoDB\BSON\Serializable;
use MongoDB\BSON\Type;
use MongoDB\Builder\Type\Encode;
use MongoDB\Builder\Type\FieldQueryInterface;
use MongoDB\Builder\Type\InputStageInterface;
use MongoDB\Builder\Type\OperatorInterface;
use MongoDB\Builder\Type\Optional;
use MongoDB\Builder\Type\QueryInterface;
use MongoDB\Builder\Type\QueryObject;
use MongoDB\Exception\InvalidArgumentException;
use MongoDB\Model\BSONArray;
use stdClass;

use function array_is_list;
use function is_array;

/**
 * The $vectorSearch stage performs an ANN or ENN search on a vector in the specified field.
 *
 * New in MongoDB 6.0
 *
 * @see https://www.mongodb.com/docs/atlas/atlas-vector-search/vector-search-stage/
 * @internal
 */
final class VectorSearchStage implements InputStageInterface, OperatorInterface
{
    public const ENCODE = Encode::Object;
    public const NAME = '$vectorSearch';

    public const PROPERTIES = [
        'index' => 'index',
        'limit' => 'limit',
        'path' => 'path',
        'queryVector' => 'queryVector',
        'exact' => 'exact',
        'filter' => 'filter',
        'numCandidates' => 'numCandidates',
        'returnStoredSource' => 'returnStoredSource',
        'nestedOptions' => 'nestedOptions',
        'parentFilter' => 'parentFilter',
        'query' => 'query',
        'model' => 'model',
    ];

    /** @var string $index Name of the Atlas Vector Search index to use. */
    public readonly string $index;

    /** @var int $limit Number of documents to return in the results. This value can't exceed the value of numCandidates if you specify numCandidates. */
    public readonly int $limit;

    /** @var string $path Indexed vector type field to search. */
    public readonly string $path;

    /**
     * @var Optional|BSONArray|Binary|PackedArray|array|string $queryVector Array of numbers or a BinData value that represents the query vector. The number type
     * must match the indexed field value type. Required if `query` is not specified.
     */
    public readonly Optional|Binary|PackedArray|BSONArray|array|string $queryVector;

    /** @var Optional|bool $exact false to run ANN search. true to run ENN search. Defaults to false. */
    public readonly Optional|bool $exact;

    /** @var Optional|QueryInterface|array $filter Any match query that compares an indexed field with a boolean, date, objectId, number, string, or UUID to use as a pre-filter. */
    public readonly Optional|QueryInterface|array $filter;

    /** @var Optional|int $numCandidates Number of nearest neighbors to use during the search. If you omit this field for an ANN search, MongoDB computes a value based on the limit, the index size, the vector quantization, and the filter selectivity. The way MongoDB computes this value might change in future releases. This field must be omitted when exact is true. Value must be less than or equal to (<=) 10000. You can't specify a number less than the number of documents to return (limit). */
    public readonly Optional|int $numCandidates;

    /** @var Optional|bool $returnStoredSource If true, the search returns only the stored source fields configured on the index directly from the index and skips a full document lookup. If omitted, the default value is false. */
    public readonly Optional|bool $returnStoredSource;

    /** @var Optional|Document|Serializable|array|stdClass $nestedOptions Configure how MongoDB Vector Search scores documents that contain nested arrays. */
    public readonly Optional|Document|Serializable|stdClass|array $nestedOptions;

    /** @var Optional|QueryInterface|array $parentFilter Any match query that compares an indexed top-level field with a boolean, date, objectId, number, string, or UUID to use as a pre-filter. Only valid if `nestedRoot` is specified in the index definition. */
    public readonly Optional|QueryInterface|array $parentFilter;

    /**
     * @var Optional|string $query Natural language text query for automated embedding. MongoDB automatically
     * generates a vector embedding for this text at query time using the embedding model
     * configured in the index, or the `model` argument if specified.
     * Required if `queryVector` is not specified.
     *
     * New in MongoDB 8.2
     */
    public readonly Optional|string $query;

    /**
     * @var Optional|string $model The embedding model used to generate the query vector from the query text. If omitted,
     * the model configured in the index definition is used. Must be compatible with the model
     * used at index time. Only valid when `query` is specified.
     *
     * New in MongoDB 8.2
     */
    public readonly Optional|string $model;

    /**
     * @param string $index Name of the Atlas Vector Search index to use.
     * @param int $limit Number of documents to return in the results. This value can't exceed the value of numCandidates if you specify numCandidates.
     * @param string $path Indexed vector type field to search.
     * @param Optional|BSONArray|Binary|PackedArray|array|string $queryVector Array of numbers or a BinData value that represents the query vector. The number type
     * must match the indexed field value type. Required if `query` is not specified.
     * @param Optional|bool $exact false to run ANN search. true to run ENN search. Defaults to false.
     * @param Optional|QueryInterface|array $filter Any match query that compares an indexed field with a boolean, date, objectId, number, string, or UUID to use as a pre-filter.
     * @param Optional|int $numCandidates Number of nearest neighbors to use during the search. If you omit this field for an ANN search, MongoDB computes a value based on the limit, the index size, the vector quantization, and the filter selectivity. The way MongoDB computes this value might change in future releases. This field must be omitted when exact is true. Value must be less than or equal to (<=) 10000. You can't specify a number less than the number of documents to return (limit).
     * @param Optional|bool $returnStoredSource If true, the search returns only the stored source fields configured on the index directly from the index and skips a full document lookup. If omitted, the default value is false.
     * @param Optional|Document|Serializable|array|stdClass $nestedOptions Configure how MongoDB Vector Search scores documents that contain nested arrays.
     * @param Optional|QueryInterface|array $parentFilter Any match query that compares an indexed top-level field with a boolean, date, objectId, number, string, or UUID to use as a pre-filter. Only valid if `nestedRoot` is specified in the index definition.
     * @param Optional|string $query Natural language text query for automated embedding. MongoDB automatically
     * generates a vector embedding for this text at query time using the embedding model
     * configured in the index, or the `model` argument if specified.
     * Required if `queryVector` is not specified.
     *
     * New in MongoDB 8.2
     * @param Optional|string $model The embedding model used to generate the query vector from the query text. If omitted,
     * the model configured in the index definition is used. Must be compatible with the model
     * used at index time. Only valid when `query` is specified.
     *
     * New in MongoDB 8.2
     */
    public function __construct(
        string $index,
        int $limit,
        string $path,
        Optional|Binary|PackedArray|BSONArray|array|string $queryVector = Optional::Undefined,
        Optional|bool $exact = Optional::Undefined,
        Optional|QueryInterface|array $filter = Optional::Undefined,
        Optional|int $numCandidates = Optional::Undefined,
        Optional|bool $returnStoredSource = Optional::Undefined,
        Optional|Document|Serializable|stdClass|array $nestedOptions = Optional::Undefined,
        Optional|QueryInterface|array $parentFilter = Optional::Undefined,
        Optional|string $query = Optional::Undefined,
        Optional|string $model = Optional::Undefined,
    ) {
        $this->index = $index;
        $this->limit = $limit;
        $this->path = $path;
        if (is_array($queryVector) && ! array_is_list($queryVector)) {
            throw new InvalidArgumentException('Expected $queryVector argument to be a list, got an associative array.');
        }

        $this->queryVector = $queryVector;
        $this->exact = $exact;
        if (is_array($filter)) {
            /** @var array<DateTimeInterface|QueryInterface|FieldQueryInterface|Type|stdClass|array|bool|float|int|string|null> $filterArray */
            $filterArray = $filter;
            $filter = QueryObject::create($filterArray);
        }

        $this->filter = $filter;
        $this->numCandidates = $numCandidates;
        $this->returnStoredSource = $returnStoredSource;
        $this->nestedOptions = $nestedOptions;
        if (is_array($parentFilter)) {
            /** @var array<DateTimeInterface|QueryInterface|FieldQueryInterface|Type|stdClass|array|bool|float|int|string|null> $parentFilterArray */
            $parentFilterArray = $parentFilter;
            $parentFilter = QueryObject::create($parentFilterArray);
        }

        $this->parentFilter = $parentFilter;
        $this->query = $query;
        $this->model = $model;
    }
}
