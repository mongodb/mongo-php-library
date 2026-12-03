<?php

declare(strict_types=1);

namespace MongoDB\Tests;

use MongoDB\Client;
use MongoDB\Driver\Exception\InvalidArgumentException as DriverInvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;

use function str_contains;

/**
 * Tests for the srvAllowedHostsSuffix URI option.
 *
 * @see https://github.com/mongodb/specifications/blob/master/source/initial-dns-seedlist-discovery/initial-dns-seedlist-discovery.md
 */
class ClientSrvAllowedHostsSuffixTest extends TestCase
{
    /** @param array<string, mixed> $uriOptions */
    #[DataProvider('provideAcceptedSuffixes')]
    #[DoesNotPerformAssertions]
    public function testAcceptsSuffixMatchingSrvHost(string $uri, array $uriOptions): void
    {
        $this->createClient($uri, $uriOptions);
    }

    public static function provideAcceptedSuffixes(): iterable
    {
        yield 'URI option' => [
            'mongodb+srv://test12.test.build.10gen.cc/?srvAllowedHostsSuffix=.build.10gen.cc',
            [],
        ];

        yield 'options array' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => '.build.10gen.cc'],
        ];

        yield 'leading dot omitted' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => 'build.10gen.cc'],
        ];

        yield 'trailing dot' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => '.build.10gen.cc.'],
        ];

        yield 'case insensitive' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => '.BUILD.10GEN.CC'],
        ];

        yield 'option name case insensitive' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['SRVALLOWEDHOSTSSUFFIX' => '.build.10gen.cc'],
        ];
    }

    /** @param array<string, mixed> $uriOptions */
    #[DataProvider('provideRejectedSuffixes')]
    public function testRejectsInvalidSuffix(string $uri, array $uriOptions, string $expectedMessage): void
    {
        $this->expectException(DriverInvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->createClient($uri, $uriOptions);
    }

    public static function provideRejectedSuffixes(): iterable
    {
        yield 'suffix does not match SRV host' => [
            'mongodb+srv://test12.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => 'test.build.10gen.cc'],
            'host must end with srvallowedhostssuffix',
        ];

        yield 'single label' => [
            'mongodb+srv://test1.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => 'cc'],
            'srvallowedhostssuffix must contain at least two',
        ];

        yield 'empty after stripping dots' => [
            'mongodb+srv://test1.test.build.10gen.cc/',
            ['srvAllowedHostsSuffix' => '.'],
            'srvallowedhostssuffix must not be empty',
        ];

        yield 'non-SRV URI' => [
            'mongodb://127.0.0.1/',
            ['srvAllowedHostsSuffix' => '.mongodb.net'],
            'srvallowedhostssuffix must not be specified with a non-SRV URI',
        ];
    }

    /** @param array<string, mixed> $uriOptions */
    private function createClient(string $uri, array $uriOptions): Client
    {
        try {
            return new Client($uri, $uriOptions);
        } catch (DriverInvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'Failed to look up SRV record')) {
                $this->markTestSkipped('SRV record lookup failed: ' . $e->getMessage());
            }

            throw $e;
        }
    }
}
