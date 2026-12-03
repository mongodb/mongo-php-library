<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\InitialDnsSeedlistDiscovery;

use MongoDB\Driver\Exception\InvalidArgumentException as DriverInvalidArgumentException;
use MongoDB\Driver\Manager;
use MongoDB\Driver\ReadPreference;
use MongoDB\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

use function array_keys;
use function basename;
use function count;
use function file_get_contents;
use function glob;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function sort;
use function sprintf;
use function str_contains;
use function strtolower;
use function usleep;

use const JSON_THROW_ON_ERROR;

/**
 * Runs the JSON tests for initial DNS seedlist discovery.
 *
 * The tests assert the initial seed list by observing SDAM server opening
 * events. Tests that assert discovered hosts require the TLS deployment
 * described by the specification and are skipped.
 *
 * @see https://github.com/mongodb/specifications/tree/master/source/initial-dns-seedlist-discovery/tests
 */
class InitialDnsSeedlistDiscoverySpecTest extends TestCase
{
    private const TEST_DIR = __DIR__ . '/../../specifications/source/initial-dns-seedlist-discovery/tests';

    private static bool|null $supportsSrvAllowedHostsSuffix = null;

    /** @param array<string, mixed> $test */
    #[DataProvider('provideSpecTests')]
    public function testSpec(string $name, array $test): void
    {
        $uri = $test['uri'];

        if (! is_string($uri)) {
            $this->fail('The test does not define a URI');
        }

        if (str_contains(strtolower($uri), 'srvallowedhostssuffix') && ! self::supportsSrvAllowedHostsSuffix()) {
            $this->markTestSkipped('srvAllowedHostsSuffix requires libmongoc 2.6.0 or newer');
        }

        if (($test['error'] ?? false) === true) {
            try {
                new Manager($uri);
            } catch (Throwable) {
                self::assertTrue(true);

                return;
            }

            $this->fail(sprintf('Expected an exception for URI "%s"', $uri));
        }

        if (
            (isset($test['hosts']) && is_array($test['hosts']) && $test['hosts'] !== [])
            || (isset($test['numHosts']) && is_int($test['numHosts']) && $test['numHosts'] > 0)
        ) {
            $this->markTestSkipped('Asserting discovered hosts requires the TLS deployment described by the specification');
        }

        if (! isset($test['seeds']) && ! isset($test['numSeeds'])) {
            $this->markTestSkipped('The test does not assert a seed list');
        }

        try {
            $manager = new Manager(self::withServerSelectionTimeout($uri));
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
            // The SRV records point to the deployment described by the spec, not the local one.
        }

        usleep(100_000);

        $actual = array_keys($collector->seeds);
        sort($actual);

        if (isset($test['seeds'])) {
            if (! is_array($test['seeds'])) {
                $this->fail('The expected seed list must be an array');
            }

            foreach ($test['seeds'] as $seed) {
                if (! is_string($seed)) {
                    $this->fail('The expected seed list must only contain strings');
                }

                self::assertContains(strtolower($seed), $actual, sprintf('Expected seed "%s" in "%s"', $seed, $name));
            }

            return;
        }

        if (! isset($test['numSeeds']) || ! is_int($test['numSeeds'])) {
            $this->fail('numSeeds must be an integer');
        }

        self::assertGreaterThanOrEqual($test['numSeeds'], count($actual), $name);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function provideSpecTests(): iterable
    {
        foreach (['replica-set', 'sharded', 'load-balanced'] as $topology) {
            $files = glob(self::TEST_DIR . '/' . $topology . '/*.json');

            if ($files === false) {
                throw new RuntimeException(sprintf('Cannot list the test files in "%s"', $topology));
            }

            foreach ($files as $file) {
                $contents = file_get_contents($file);

                if ($contents === false) {
                    throw new RuntimeException(sprintf('Cannot read "%s"', $file));
                }

                $decoded = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

                if (! is_array($decoded)) {
                    throw new RuntimeException(sprintf('The test "%s" must contain a JSON object', $file));
                }

                /** @var array<string, mixed> $test */
                $test = $decoded;

                $name = $topology . '/' . basename($file, '.json');

                yield $name => [$name, $test];
            }
        }
    }

    private static function withServerSelectionTimeout(string $uri): string
    {
        if (preg_match('/[?&]serverSelectionTimeoutMS=/i', $uri) === 1) {
            return $uri;
        }

        return $uri . (str_contains($uri, '?') ? '&' : '?') . 'serverSelectionTimeoutMS=100';
    }

    private static function supportsSrvAllowedHostsSuffix(): bool
    {
        if (self::$supportsSrvAllowedHostsSuffix === null) {
            try {
                new Manager('mongodb://127.0.0.1/?srvAllowedHostsSuffix=.mongodb.net');
                self::$supportsSrvAllowedHostsSuffix = false;
            } catch (DriverInvalidArgumentException $e) {
                self::$supportsSrvAllowedHostsSuffix = str_contains(
                    $e->getMessage(),
                    'must not be specified with a non-SRV URI',
                );
            }
        }

        return self::$supportsSrvAllowedHostsSuffix;
    }
}
