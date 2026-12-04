<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\InitialDnsSeedlistDiscovery;

use MongoDB\Driver\Command;
use MongoDB\Driver\Exception\InvalidArgumentException as DriverInvalidArgumentException;
use MongoDB\Driver\Manager;
use MongoDB\Driver\ReadPreference;
use MongoDB\Driver\Server;
use MongoDB\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

use function array_diff;
use function array_keys;
use function array_map;
use function basename;
use function file_get_contents;
use function glob;
use function implode;
use function is_array;
use function is_string;
use function json_decode;
use function phpversion;
use function preg_match;
use function preg_replace;
use function preg_split;
use function sort;
use function sprintf;
use function str_contains;
use function strrpos;
use function strtolower;
use function substr;
use function usleep;
use function version_compare;

use const JSON_THROW_ON_ERROR;

/**
 * Runs the JSON tests for initial DNS seedlist discovery.
 *
 * Seeds are asserted through SDAM server opening events. Discovered hosts are
 * asserted against Manager::getServers() when the topology deployment described
 * by the specification is available.
 *
 * The options and parsed_options fields are not asserted because
 * MongoDB\Driver\Manager does not expose parsed URI options or credentials.
 *
 * @see https://github.com/mongodb/specifications/tree/master/source/initial-dns-seedlist-discovery/tests
 *
 * @psalm-type SpecTest = array{
 *     uri: string,
 *     error?: bool,
 *     hosts?: list<string>,
 *     numHosts?: int,
 *     seeds?: list<string>,
 *     numSeeds?: int,
 *     ping?: bool,
 * }
 */
class InitialDnsSeedlistDiscoverySpecTest extends TestCase
{
    private const TEST_DIR = __DIR__ . '/../../specifications/source/initial-dns-seedlist-discovery/tests';

    private static bool|null $hasLoadBalancedDeployment = null;

    private static bool|null $hasRepl0Deployment = null;

    private static bool|null $hasShardedDeployment = null;

    private static bool|null $supportsSrvAllowedHostsSuffix = null;

    /** @param SpecTest $test */
    #[DataProvider('provideSpecTests')]
    public function testSpec(string $name, string $topology, array $test): void
    {
        $uri = $test['uri'];

        if (str_contains(strtolower($uri), 'srvallowedhostssuffix') && ! self::supportsSrvAllowedHostsSuffix()) {
            $this->markTestSkipped('srvAllowedHostsSuffix requires libmongoc 2.6.0 or newer');
        }

        if (self::hasUppercaseHost($uri) && ! self::supportsSrvAllowedHostsSuffix()) {
            $this->markTestSkipped('SRV hostname normalization requires libmongoc 2.6.0 or newer');
        }

        if ($test['error'] ?? false) {
            $this->expectException(DriverInvalidArgumentException::class);
            new Manager($uri);

            return;
        }

        $expectsHosts = ($test['hosts'] ?? []) !== [] || ($test['numHosts'] ?? 0) > 0;

        $hasDeployment = match ($topology) {
            'replica-set' => self::hasRepl0Deployment(),
            'sharded' => self::hasShardedDeployment(),
            'load-balanced' => self::hasLoadBalancedDeployment(),
            default => false,
        };

        if ($expectsHosts && ! $hasDeployment) {
            $this->markTestSkipped('Asserting discovered hosts requires the deployment described by the specification');
        }

        if (! isset($test['seeds']) && ! isset($test['numSeeds'])) {
            $this->markTestSkipped('The test does not assert a seed list');
        }

        try {
            $manager = new Manager(self::withTestConnectionOptions($uri));
        } catch (DriverInvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'Failed to look up SRV record')) {
                $this->markTestSkipped('SRV record lookup failed: ' . $e->getMessage());
            }

            throw $e;
        }

        $collector = new SeedCollector();
        $manager->addSubscriber($collector);

        try {
            $manager->selectServer(new ReadPreference(ReadPreference::PRIMARY));
        } catch (Throwable) {
            // The SRV records may point to a deployment that is not reachable from here.
        }

        if ($test['ping'] ?? true) {
            $manager->executeCommand('admin', new Command(['ping' => 1]));
        }

        usleep(100_000);

        $seeds = array_keys($collector->seeds);
        sort($seeds);

        if (isset($test['seeds'])) {
            $expectedSeeds = array_map(strtolower(...), $test['seeds']);
            sort($expectedSeeds);

            self::assertSame($expectedSeeds, $seeds, $name);
        } else {
            if (! isset($test['numSeeds'])) {
                $this->fail('numSeeds must be an integer');
            }

            self::assertCount($test['numSeeds'], $seeds, $name);
        }

        if (! $expectsHosts) {
            return;
        }

        $expectedHosts = array_map(strtolower(...), $test['hosts'] ?? []);
        sort($expectedHosts);
        $actualHosts = [];

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $actualHosts = self::getServerHosts($manager);

            if (array_diff($expectedHosts, $actualHosts) === []) {
                break;
            }

            usleep(100_000);
        }

        if ($expectedHosts !== []) {
            self::assertSame($expectedHosts, $actualHosts, $name);

            return;
        }

        if (! isset($test['numHosts'])) {
            $this->fail('numHosts must be an integer');
        }

        self::assertCount($test['numHosts'], $actualHosts, $name);
    }

    public static function provideSpecTests(): iterable
    {
        foreach (['replica-set', 'sharded', 'load-balanced'] as $topology) {
            $files = glob(self::TEST_DIR . '/' . $topology . '/*.json');

            if ($files === false || $files === []) {
                throw new RuntimeException(sprintf('Cannot list the test files in "%s"', $topology));
            }

            foreach ($files as $file) {
                $contents = file_get_contents($file);

                if ($contents === false) {
                    throw new RuntimeException(sprintf('Cannot read "%s"', $file));
                }

                $test = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

                if (! is_array($test)) {
                    throw new RuntimeException(sprintf('The test "%s" must contain a JSON object', $file));
                }

                $name = $topology . '/' . basename($file, '.json');

                yield $name => [$name, $topology, $test];
            }
        }
    }

    /** @return list<string> */
    private static function getServerHosts(Manager $manager): array
    {
        $hosts = [];

        foreach ($manager->getServers() as $server) {
            if (! $server instanceof Server) {
                continue;
            }

            $hosts[] = strtolower($server->getHost()) . ':' . $server->getPort();
        }

        sort($hosts);

        return $hosts;
    }

    private static function hasUppercaseHost(string $uri): bool
    {
        $authority = preg_replace('#^mongodb(?:\+srv)?://#i', '', $uri) ?? $uri;
        $authority = (preg_split('#[/?]#', $authority, 2) ?: [$authority])[0];

        $at = strrpos($authority, '@');

        if ($at !== false) {
            $authority = substr($authority, $at + 1);
        }

        return preg_match('/[A-Z]/', $authority) === 1;
    }

    private static function hasLoadBalancedDeployment(): bool
    {
        if (self::$hasLoadBalancedDeployment === null) {
            try {
                $manager = new Manager('mongodb://localhost:8000/?loadBalanced=true&tls=true&tlsAllowInvalidCertificates=true&serverSelectionTimeoutMS=500');
                $manager->executeCommand('admin', new Command(['ping' => 1]));

                self::$hasLoadBalancedDeployment = true;
            } catch (Throwable) {
                self::$hasLoadBalancedDeployment = false;
            }
        }

        return self::$hasLoadBalancedDeployment;
    }

    private static function hasShardedDeployment(): bool
    {
        if (self::$hasShardedDeployment === null) {
            try {
                $manager = new Manager('mongodb://localhost:27017/?tls=true&tlsAllowInvalidCertificates=true&serverSelectionTimeoutMS=200');
                $result = $manager->executeCommand('admin', new Command(['hello' => 1]))->toArray();
                $hello = (array) ($result[0] ?? []);

                self::$hasShardedDeployment = ($hello['msg'] ?? null) === 'isdbgrid';
            } catch (Throwable) {
                self::$hasShardedDeployment = false;
            }
        }

        return self::$hasShardedDeployment;
    }

    private static function hasRepl0Deployment(): bool
    {
        if (self::$hasRepl0Deployment === null) {
            try {
                $manager = new Manager('mongodb://localhost:27017/?tls=true&tlsAllowInvalidCertificates=true&serverSelectionTimeoutMS=200');
                $result = $manager->executeCommand('admin', new Command(['hello' => 1]))->toArray();
                $hello = (array) ($result[0] ?? []);

                self::$hasRepl0Deployment = ($hello['setName'] ?? null) === 'repl0';
            } catch (Throwable) {
                self::$hasRepl0Deployment = false;
            }
        }

        return self::$hasRepl0Deployment;
    }

    private static function withTestConnectionOptions(string $uri): string
    {
        $options = [];

        if (preg_match('/[?&]serverSelectionTimeoutMS=/i', $uri) !== 1) {
            $options[] = 'serverSelectionTimeoutMS=100';
        }

        if (preg_match('/[?&]tlsAllowInvalidCertificates=/i', $uri) !== 1) {
            $options[] = 'tlsAllowInvalidCertificates=true';
        }

        if (preg_match('/[?&]tlsAllowInvalidHostnames=/i', $uri) !== 1) {
            $options[] = 'tlsAllowInvalidHostnames=true';
        }

        if ($options === []) {
            return $uri;
        }

        return $uri . (str_contains($uri, '?') ? '&' : '?') . implode('&', $options);
    }

    private static function supportsSrvAllowedHostsSuffix(): bool
    {
        if (self::$supportsSrvAllowedHostsSuffix === null) {
            $version = phpversion('mongodb');

            if (! is_string($version)) {
                self::$supportsSrvAllowedHostsSuffix = false;
            } else {
                // Development builds report a version like "2.6.0dev".
                $version = preg_replace('/(?:-?dev)$/', '', $version) ?? $version;

                self::$supportsSrvAllowedHostsSuffix = version_compare($version, '2.6.0', '>=');
            }
        }

        return self::$supportsSrvAllowedHostsSuffix;
    }
}
