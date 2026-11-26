<?php

namespace MongoDB\Tests\UnifiedSpecTests;

use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Driver\Exception\ServerException;
use MongoDB\Driver\ReadConcern;
use MongoDB\Driver\Server;
use MongoDB\Model\BSONArray;
use MongoDB\Operation\DatabaseCommand;
use MongoDB\Tests\FunctionalTestCase;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\IncompleteTest;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\Warning;
use stdClass;
use Throwable;
use UnexpectedValueException;

use function call_user_func;
use function count;
use function explode;
use function gc_collect_cycles;
use function getenv;
use function implode;
use function in_array;
use function is_string;
use function parse_url;
use function PHPUnit\Framework\assertContainsOnly;
use function PHPUnit\Framework\assertInstanceOf;
use function PHPUnit\Framework\assertIsArray;
use function PHPUnit\Framework\assertIsString;
use function PHPUnit\Framework\assertNotEmpty;
use function PHPUnit\Framework\assertNotFalse;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strpos;
use function substr_replace;
use function version_compare;

/**
 * Unified test runner.
 *
 * @see https://github.com/mongodb/specifications/blob/master/source/unified-test-format/unified-test-format.md
 */
final class UnifiedTestRunner
{
    public const SERVER_ERROR_INTERRUPTED = 11601;
    public const SERVER_ERROR_UNAUTHORIZED = 13;

    public const MIN_SCHEMA_VERSION = '1.0';

    /**
     * Support for the following schema versions is incomplete:
     *
     *   - 1.9: collectionOrDatabaseOptions.timeoutMS and expectedError.isTimeoutError are not implemented
     *   - 1.10: Not implemented
     *   - 1.11: Not implemented, but CMAP is not applicable
     *   - 1.13: Only $$matchAsDocument and $$matchAsRoot is implemented
     *   - 1.14: Not implemented
     *   - 1.16: Not implemented
     *   - 1.17: Not implemented
     *   - 1.18: Not implemented
     *   - 1.19: Not implemented
     *   - 1.20: Not implemented
     */
    public const MAX_SCHEMA_VERSION = '1.21';

    private Client $internalClient;

    private bool $allowKillAllSessions = true;

    private EntityMap|null $entityMap = null;

    /** @var callable(EntityMap):void */
    private $entityMapObserver;

    private ServerParameterHelper $serverParameterHelper;

    public function __construct(private string $internalClientUri)
    {
        $this->internalClient = FunctionalTestCase::createTestClient($internalClientUri);

        /* Atlas prohibits killAllSessions. Inspect the connection string to
         * determine if we should avoid calling killAllSessions(). This does
         * mean that lingering transactions could block test execution.
         *
         * Atlas Data Lake also does not support killAllSessions.
         */
        if ($this->isAtlas($internalClientUri) || $this->isAtlasDataLake()) {
            $this->allowKillAllSessions = false;
        }

        $this->serverParameterHelper = new ServerParameterHelper($this->internalClient);
    }

    public function run(UnifiedTestCase $test): void
    {
        $this->doSetUp();
        $hasFailed = false;

        try {
            $this->doTestCase(...$test);
        } catch (Throwable $e) {
            /* As is done in PHPUnit\Framework\TestCase::runBare(), exceptions
             * other than a select few will indicate a test failure. We cannot
             * call TestCase::hasFailed() for two reasons: runBare() has yet to
             * catch the exceptions and update the TestCase's status and, more
             * importantly, this class does not have access to the TestCase. */
            $hasFailed = ! ($e instanceof IncompleteTest || $e instanceof SkippedTest || $e instanceof Warning);

            throw $e;
        } finally {
            /* An EntityMap observer should be invoked irrespective of the test
             * succeeding or failing. Since the callable itself might throw, we
             * need to ensure doTearDown() will still be called. */
            try {
                if (isset($this->entityMapObserver, $this->entityMap)) {
                    call_user_func($this->entityMapObserver, $this->entityMap);
                }
            } finally {
                $this->doTearDown($hasFailed);
            }
        }
    }

    /**
     * Defines a callable to receive the EntityMap after each test.
     *
     * This function is primarily used by the Atlas testing workload executor.
     *
     * @see https://github.com/mongodb-labs/drivers-atlas-testing/
     *
     * @param callable(EntityMap):void $entityMapObserver
     */
    public function setEntityMapObserver(callable $entityMapObserver): void
    {
        $this->entityMapObserver = $entityMapObserver;
    }

    private function doSetUp(): void
    {
        /* The transactions spec advises calling killAllSessions only at the
         * start of the test suite and after failed tests; however, the "unpin
         * after transient error within a transaction" pinning test causes the
         * subsequent transaction test to block. */
        $this->killAllSessions();
    }

    private function doTearDown(bool $hasFailed): void
    {
        $this->entityMap = null;

        if ($hasFailed) {
            $this->killAllSessions();
        }

        /* Manually invoking garbage collection since each test is prone to
         * create cycles (perhaps due to EntityMap), which can leak and prevent
         * sessions from being released back into the pool. */
        gc_collect_cycles();
    }

    private function doTestCase(stdClass $test, string $schemaVersion, array|null $runOnRequirements = null, array|null $createEntities = null, array|null $initialData = null): void
    {
        if (! $this->isSchemaVersionSupported($schemaVersion)) {
            Assert::markTestIncomplete(sprintf('Test format schema version "%s" is not supported', $schemaVersion));
        }

        if (isset($runOnRequirements)) {
            $this->checkRunOnRequirements($runOnRequirements);
        }

        if (isset($test->skipReason)) {
            assertIsString($test->skipReason);
            Assert::markTestSkipped($test->skipReason);
        }

        if (isset($test->runOnRequirements)) {
            assertIsArray($test->runOnRequirements);
            $this->checkRunOnRequirements($test->runOnRequirements);
        }

        assertIsArray($test->operations);

        $context = $this->createContext();

        if (isset($initialData)) {
            $this->prepareInitialData($initialData, $context, $this->isAdvanceClusterTimeNeeded($test->operations, $createEntities));
        }

        /* If an EntityMap observer has been configured, assign the Context's
         * EntityMap to a class property so it can later be accessed from run(),
         * irrespective of whether this test succeeds or fails. */
        if (isset($this->entityMapObserver)) {
            $this->entityMap = $context->getEntityMap();
        }

        if (isset($createEntities)) {
            $context->createEntities($createEntities);
        }

        $this->preventStaleDbVersionError($test->operations, $context);

        $context->startEventObservers();
        $context->startEventCollectors();

        try {
            foreach ($test->operations as $o) {
                $operation = new Operation($o, $context);
                $operation->assert();
            }
        } finally {
            $context->stopEventObservers();
            $context->stopEventCollectors();
            $context->disableFailPoints();
        }

        if (isset($test->expectEvents)) {
            assertIsArray($test->expectEvents);
            $context->assertExpectedEventsForClients($test->expectEvents);
        }

        if (isset($test->outcome)) {
            assertIsArray($test->outcome);
            $this->assertOutcome($test->outcome);
        }
    }

    /**
     * Checks server version and topology requirements.
     *
     * Arguments for RunOnRequirement::isSatisfied() will be cached internally.
     *
     * @throws SkippedTest unless one or more runOnRequirements are met
     */
    private function checkRunOnRequirements(array $runOnRequirements): void
    {
        static $cachedIsSatisfiedArgs;

        assertNotEmpty($runOnRequirements);
        assertContainsOnly('object', $runOnRequirements);

        $cachedIsSatisfiedArgs ??= [
            $this->getServerVersion(),
            $this->getTopology(),
            $this->serverParameterHelper,
            $this->isAuthenticated(),
            $this->isClientSideEncryptionSupported(),
        ];

        foreach ($runOnRequirements as $o) {
            $runOnRequirement = new RunOnRequirement($o);
            if ($runOnRequirement->isSatisfied(...$cachedIsSatisfiedArgs)) {
                return;
            }
        }

        // @todo Add server parameter requirements?
        Assert::markTestSkipped(sprintf(
            'Server (version=%s, topology=%s, auth=%s) does not meet test requirements',
            $cachedIsSatisfiedArgs[0],
            $cachedIsSatisfiedArgs[1],
            $cachedIsSatisfiedArgs[3] ? 'yes' : 'no',
        ));
    }

    private function getPrimaryServer(): Server
    {
        $manager = $this->internalClient->getManager();

        return $manager->selectServer();
    }

    private function getServerVersion(): string
    {
        $database = $this->internalClient->selectDatabase('admin');
        $buildInfo = $database->command(['buildInfo' => 1])->toArray()[0];

        if (isset($buildInfo->version) && is_string($buildInfo->version)) {
            return preg_replace('#^(\d+\.\d+\.\d+).*$#', '\1', $buildInfo->version);
        }

        throw new UnexpectedValueException('Could not determine server version');
    }

    /**
     * Return the topology type.
     *
     * @throws UnexpectedValueException if topology is neither single nor RS nor sharded
     */
    private function getTopology(): string
    {
        return match ($this->getPrimaryServer()->getType()) {
            Server::TYPE_STANDALONE => RunOnRequirement::TOPOLOGY_SINGLE,
            Server::TYPE_RS_PRIMARY => RunOnRequirement::TOPOLOGY_REPLICASET,
            /* Since MongoDB 3.6, all sharded clusters use replica sets. The
             * unified test format deprecated use of "sharded-replicaset" in
             * tests but we should still identify as such. */
            Server::TYPE_MONGOS => RunOnRequirement::TOPOLOGY_SHARDED_REPLICASET,
            Server::TYPE_LOAD_BALANCER => RunOnRequirement::TOPOLOGY_LOAD_BALANCED,
            default => throw new UnexpectedValueException('Topology is neither single nor RS nor sharded'),
        };
    }

    private function isAtlas(string $internalClientUri): bool
    {
        return preg_match('/\.(mongodb\.net|mongodb-dev\.net)/', $internalClientUri);
    }

    private function isAtlasDataLake(): bool
    {
        $database = $this->internalClient->selectDatabase('admin');
        $buildInfo = $database->command(['buildInfo' => 1])->toArray()[0];

        return ! empty($buildInfo->dataLake);
    }

    /**
     * Return whether the connection is authenticated.
     */
    private function isAuthenticated(): bool
    {
        $database = $this->internalClient->selectDatabase('admin');
        $connectionStatus = $database->command(['connectionStatus' => 1])->toArray()[0];

        if (isset($connectionStatus->authInfo->authenticatedUsers) && $connectionStatus->authInfo->authenticatedUsers instanceof BSONArray) {
            return count($connectionStatus->authInfo->authenticatedUsers) > 0;
        }

        throw new UnexpectedValueException('Could not determine authentication status');
    }

    /**
     * Return whether client-side encryption is supported.
     *
     * @see FunctionalTestCase::skipIfClientSideEncryptionIsNotSupported()
     */
    private function isClientSideEncryptionSupported(): bool
    {
        if (FunctionalTestCase::getModuleInfo('libmongocrypt') === 'disabled') {
            return false;
        }

        return FunctionalTestCase::isCryptSharedLibAvailable() || FunctionalTestCase::isMongocryptdAvailable();
    }

    /**
     * Checks is a test format schema version is supported.
     */
    private function isSchemaVersionSupported(string $schemaVersion): bool
    {
        return version_compare($schemaVersion, self::MIN_SCHEMA_VERSION, '>=') && version_compare($schemaVersion, self::MAX_SCHEMA_VERSION, '<=');
    }

    /**
     * Kill all sessions on the cluster.
     *
     * This will clean up any open transactions that may remain from a
     * previously failed test. For sharded clusters, this command will be run
     * on all mongos nodes.
     *
     * This method is a NOP if allowKillAllSessions is false.
     */
    private function killAllSessions(): void
    {
        static $ignoreErrorCodes = [
            self::SERVER_ERROR_INTERRUPTED, // SERVER-38335
            self::SERVER_ERROR_UNAUTHORIZED, // SERVER-54216
        ];

        if (! $this->allowKillAllSessions) {
            return;
        }

        $manager = $this->internalClient->getManager();
        $primary = $manager->selectServer();
        $servers = $primary->getType() === Server::TYPE_MONGOS ? $manager->getServers() : [$primary];

        foreach ($servers as $server) {
            try {
                /* Skip servers that do not support sessions instead of always
                 * attempting the command and ignoring CommandNotFound(59) */
                if (! isset($server->getInfo()['logicalSessionTimeoutMinutes'])) {
                    continue;
                }

                $command = new DatabaseCommand('admin', ['killAllSessions' => []]);
                $command->execute($server);
            } catch (ServerException $e) {
                if (! in_array($e->getCode(), $ignoreErrorCodes)) {
                    throw $e;
                }
            }
        }
    }

    private function assertOutcome(array $outcome): void
    {
        assertNotEmpty($outcome);
        assertContainsOnly('object', $outcome);

        foreach ($outcome as $data) {
            $collectionData = new CollectionData($data);
            $collectionData->assertOutcome($this->internalClient);
        }
    }

    private function prepareInitialData(array $initialData, Context $context, bool $isAdvanceClusterTimeNeeded): void
    {
        assertNotEmpty($initialData);
        assertContainsOnly('object', $initialData);

        /* In order to avoid MigrationConflict errors on sharded clusters, use the cluster time obtained from creating
         * collections to advance session entities. This is necessary because initialData uses an internal MongoClient,
         * which will not share/gossip its cluster time via the test entities. */
        if ($isAdvanceClusterTimeNeeded) {
            $session = $this->internalClient->startSession();
        }

        foreach ($initialData as $data) {
            $collectionData = new CollectionData($data);
            $collectionData->prepareInitialData($this->internalClient, $session ?? null);
        }

        if (isset($session)) {
            $context->setAdvanceClusterTime($session->getClusterTime());
        }
    }

    /**
     * Work around potential MigrationConflict errors on sharded clusters.
     *
     * Cluster time advancement is also needed for snapshot reads. initialData
     * uses an internal client that does not gossip its cluster time to test
     * entities, so a snapshot may otherwise be established before the
     * initialData is visible, causing reads to return no results. Snapshot
     * reads may be requested through a snapshot session or through a snapshot
     * readConcern on a client URI option, database, collection, or bucket.
     *
     * @param list<stdClass>      $operations
     * @param list<stdClass>|null $createEntities
     */
    private function isAdvanceClusterTimeNeeded(array $operations, array|null $createEntities = null): bool
    {
        if (! in_array($this->getPrimaryServer()->getType(), [Server::TYPE_MONGOS, Server::TYPE_LOAD_BALANCER], true)) {
            return false;
        }

        return (
            $this->isAdvanceClusterTimeNeededForOperations($operations)
                || $this->isAdvanceClusterTimeNeededForEntities($createEntities ?? [])
        );
    }

    /** @param list<stdClass> $operations */
    private function isAdvanceClusterTimeNeededForOperations(array $operations): bool
    {
        foreach ($operations as $operation) {
            switch ($operation->name) {
                case 'startTransaction':
                case 'withTransaction':
                    return true;

                    /* Entities may also be created by a testRunner.createEntities
                     * operation, so they must be inspected here as well. */
                case 'createEntities':
                    if ($this->isAdvanceClusterTimeNeededForEntities($operation->arguments->entities ?? [])) {
                        return true;
                    }

                    break;

                case 'loop':
                    if ($this->isAdvanceClusterTimeNeededForOperations($operation->arguments->operations ?? [])) {
                        return true;
                    }

                    break;
            }
        }

        return false;
    }

    /** @param list<stdClass> $entities */
    private function isAdvanceClusterTimeNeededForEntities(array $entities): bool
    {
        foreach ($entities as $entity) {
            if (($entity->session->sessionOptions->snapshot ?? false) === true) {
                return true;
            }

            $readConcernLevel =
                $entity->collection->collectionOptions->readConcern->level
                    ?? $entity->database->databaseOptions->readConcern->level
                    ?? $entity->bucket->bucketOptions->readConcern->level
                    ?? $entity->client->uriOptions->readConcernLevel
                    ?? null;

            if ($readConcernLevel === ReadConcern::SNAPSHOT) {
                return true;
            }
        }

        return false;
    }

    /**
     * Work around potential error executing distinct on sharded clusters.
     *
     * @see https://github.com/mongodb/specifications/blob/master/source/unified-test-format/unified-test-format.md#staledbversion-errors-on-sharded-clusters
     */
    private function preventStaleDbVersionError(array $operations, Context $context): void
    {
        if ($this->getPrimaryServer()->getType() !== Server::TYPE_MONGOS) {
            return;
        }

        $hasStartTransaction = false;
        $hasDistinct = false;
        $collection = null;

        foreach ($operations as $operation) {
            switch ($operation->name) {
                case 'distinct':
                    $hasDistinct = true;
                    /* TODO: If this operation references an entity that would
                     * be created by a createEntities test runner operation, the
                     * assertion below will fail; however, there is no need to
                     * address this until such a transaction test is created. */
                    $collection = $context->getEntityMap()[$operation->object] ?? null;
                    break;

                case 'startTransaction':
                    $hasStartTransaction = true;
                    break;

                default:
                    continue 2;
            }

            if ($hasStartTransaction && $hasDistinct) {
                assertInstanceOf(Collection::class, $collection);
                $collection->distinct('foo');

                return;
            }
        }
    }

    private function createContext(): Context
    {
        $context = new Context($this->internalClient, $this->internalClientUri);

        if ($this->getPrimaryServer()->getType() === Server::TYPE_MONGOS) {
            // We assume the internal client URI has multiple mongos hosts
            $multiMongosUri = $this->internalClientUri;

            if (str_starts_with($multiMongosUri, 'mongodb+srv://')) {
                /* TODO: If an SRV URI is provided, we can consider connecting and
                 * checking the topology for multiple mongoses and then selecting a
                 * single mongos to reconstruct a single mongos URI; however, that
                 * may omit necessary URI options provided by TXT records. */
                $singleMongosUri = $multiMongosUri;
            } else {
                $singleMongosUri = self::removeMultipleHosts($multiMongosUri);
            }

            $context->setUrisForUseMultipleMongoses($singleMongosUri, $multiMongosUri);
        }

        if ($this->getPrimaryServer()->getType() === Server::TYPE_LOAD_BALANCER) {
            $singleMongosUri = getenv('MONGODB_SINGLE_MONGOS_LB_URI');
            $multiMongosUri = getenv('MONGODB_MULTI_MONGOS_LB_URI');

            assertNotEmpty($singleMongosUri);
            assertNotEmpty($multiMongosUri);

            $context->setUrisForUseMultipleMongoses($singleMongosUri, $multiMongosUri);
        }

        return $context;
    }

    /**
     * Removes any hosts beyond the first in a URI. This function should only be
     * used with a sharded cluster URI, but that is not enforced.
     */
    private static function removeMultipleHosts(string $uri): string
    {
        $parts = parse_url($uri);

        assertIsArray($parts);

        $hosts = explode(',', $parts['host']);

        // Nothing to do if the URI already has a single mongos host
        if (count($hosts) === 1) {
            return $uri;
        }

        // Re-append port to last host
        if (isset($parts['port'])) {
            $hosts[count($hosts) - 1] .= ':' . $parts['port'];
        }

        $singleHost = $hosts[0];
        $multipleHosts = implode(',', $hosts);

        $pos = strpos($uri, $multipleHosts);

        assertNotFalse($pos);

        return substr_replace($uri, $singleHost, $pos, strlen($multipleHosts));
    }
}
