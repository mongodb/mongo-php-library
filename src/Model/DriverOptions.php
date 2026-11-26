<?php

namespace MongoDB\Model;

use Composer\InstalledVersions;
use MongoDB\Builder\BuilderEncoder;
use MongoDB\Codec\Encoder;
use MongoDB\Exception\InvalidArgumentException;
use Throwable;

use function array_diff_key;
use function array_filter;
use function is_array;
use function is_string;
use function sprintf;
use function trim;

/**
 * The "driver" shape is inlined in DriverOptionsShape rather than referencing the
 * DriverInfoShape alias: under the open-shape intersection, Psalm widens locally
 * defined alias value types to mixed.
 *
 * @phpstan-import-type AutoEncryptionOptionsShape from AutoEncryptionOptions
 * @phpstan-type DriverInfoShape = array{name?: string, version?: string, platform?: string}
 * @phpstan-type DriverOptionsShape = array{
 *     typeMap?: array<string, mixed>,
 *     builderEncoder?: Encoder,
 *     autoEncryption?: AutoEncryptionOptionsShape,
 *     driver?: array{name?: string, version?: string, platform?: string},
 * } & array<string, mixed>
 * @psalm-import-type AutoEncryptionOptionsShape from AutoEncryptionOptions
 * @psalm-type DriverInfoShape = array{name?: string, version?: string, platform?: string}
 * @psalm-type DriverOptionsShape = array{
 *     typeMap?: array<string, mixed>,
 *     builderEncoder?: Encoder,
 *     autoEncryption?: AutoEncryptionOptionsShape,
 *     driver?: array{name?: string, version?: string, platform?: string},
 * } & array<string, mixed>
 * @internal
 */
final class DriverOptions
{
    private const KEY_TYPE_MAP = 'typeMap';
    private const KEY_BUILDER_ENCODER = 'builderEncoder';
    private const KEY_AUTO_ENCRYPTION = 'autoEncryption';
    private const KEY_DRIVER = 'driver';
    private const DEFAULT_TYPE_MAP = [
        'array' => BSONArray::class,
        'document' => BSONDocument::class,
        'root' => BSONDocument::class,
    ];

    private const HANDSHAKE_SEPARATOR = '/';

    private static string|null $version = null;

    /** @var array{name: string, version: string, platform?: string} */
    public readonly array $driver;

    /**
     * @param array|null      $autoEncryption
     * @param DriverInfoShape $driver
     */
    private function __construct(
        public readonly array $typeMap,
        public readonly Encoder $builderEncoder,
        public readonly array|null $autoEncryption,
        private readonly array $miscOptions,
        array $driver,
    ) {
        $this->driver = $this->mergeDriverInfo($driver);
    }

    /** @param DriverOptionsShape $options */
    public static function fromArray(array $options): self
    {
        $options += [self::KEY_TYPE_MAP => self::DEFAULT_TYPE_MAP];

        if (! is_array($options[self::KEY_TYPE_MAP])) {
            throw InvalidArgumentException::invalidType(
                sprintf('"%s" driver option', self::KEY_TYPE_MAP),
                $options[self::KEY_TYPE_MAP],
                'array',
            );
        }

        if (isset($options[self::KEY_BUILDER_ENCODER]) && ! $options[self::KEY_BUILDER_ENCODER] instanceof Encoder) {
            throw InvalidArgumentException::invalidType(
                sprintf('"%s" option', self::KEY_BUILDER_ENCODER),
                $options[self::KEY_BUILDER_ENCODER],
                Encoder::class,
            );
        }

        /** @phpstan-ignore booleanNot.alwaysFalse, booleanAnd.alwaysFalse (runtime check for users not using static analysis) */
        if (isset($options[self::KEY_AUTO_ENCRYPTION]) && ! is_array($options[self::KEY_AUTO_ENCRYPTION])) {
            throw InvalidArgumentException::invalidType(
                sprintf('"%s" driver option', self::KEY_AUTO_ENCRYPTION),
                $options[self::KEY_AUTO_ENCRYPTION],
                'array',
            );
        }

        /** @phpstan-ignore booleanNot.alwaysFalse, booleanAnd.alwaysFalse (runtime check for users not using static analysis) */
        if (isset($options[self::KEY_DRIVER]) && ! is_array($options[self::KEY_DRIVER])) {
            throw InvalidArgumentException::invalidType(
                sprintf('"%s" driver option', self::KEY_DRIVER),
                $options[self::KEY_DRIVER],
                'array',
            );
        }

        $autoEncryptionOptions = $options[self::KEY_AUTO_ENCRYPTION] ?? [];
        $autoEncryption = ! empty($autoEncryptionOptions)
            ? AutoEncryptionOptions::fromArray($autoEncryptionOptions)->toArray()
            : null;

        /** @var array{name?: string, version?: string, platform?: string} $driver */
        $driver = $options[self::KEY_DRIVER] ?? [];

        return new self(
            typeMap: $options[self::KEY_TYPE_MAP],
            builderEncoder: $options[self::KEY_BUILDER_ENCODER] ?? new BuilderEncoder(),
            autoEncryption: $autoEncryption,
            miscOptions: array_diff_key($options, [
                self::KEY_TYPE_MAP => 1,
                self::KEY_BUILDER_ENCODER => 1,
                self::KEY_AUTO_ENCRYPTION => 1,
                self::KEY_DRIVER => 1,
            ]),
            driver: $driver,
        );
    }

    public function isAutoEncryptionEnabled(): bool
    {
        return isset($this->autoEncryption['keyVaultNamespace']);
    }

    public function toArray(): array
    {
        return array_filter(
            [
                'typeMap' => $this->typeMap,
                'builderEncoder' => $this->builderEncoder,
                'autoEncryption' => $this->autoEncryption,
                'driver' => $this->driver,
            ] + $this->miscOptions,
            static fn ($option) => $option !== null,
        );
    }

    private static function getVersion(): string
    {
        if (self::$version === null) {
            try {
                self::$version = InstalledVersions::getPrettyVersion('mongodb/mongodb') ?? 'unknown';
            } catch (Throwable) {
                self::$version = 'error';
            }
        }

        return self::$version;
    }

    /**
     * @param DriverInfoShape $driver
     *
     * @return array{name: string, version: string, platform?: string}
     */
    private function mergeDriverInfo(array $driver): array
    {
        if (isset($driver['name'])) {
            if (! is_string($driver['name'])) {
                throw InvalidArgumentException::invalidType(
                    '"name" handshake option',
                    $driver['name'],
                    'string',
                );
            }
        }

        if (isset($driver['version'])) {
            if (! is_string($driver['version'])) {
                throw InvalidArgumentException::invalidType('"version" handshake option', $driver['version'], 'string');
            }
        }

        if (isset($driver['platform'])) {
            /** @phpstan-ignore booleanNot.alwaysFalse (runtime check for users not using static analysis) */
            if (! is_string($driver['platform'])) {
                throw InvalidArgumentException::invalidType('"platform" handshake option', $driver['platform'], 'string');
            }
        }

        $mergedDriver = [
            'name' => 'PHPLIB',
            'version' => self::getVersion(),
        ];

        if (isset($driver['name'])) {
            $mergedDriver['name'] .= self::HANDSHAKE_SEPARATOR . $driver['name'];
        }

        if (isset($driver['version'])) {
            $mergedDriver['version'] .= self::HANDSHAKE_SEPARATOR . $driver['version'];
        }

        if ($this->isAutoEncryptionEnabled()) {
            $driver['platform'] = trim(sprintf('iue %s', $driver['platform'] ?? ''));
        }

        if (isset($driver['platform'])) {
            $mergedDriver['platform'] = $driver['platform'];
        }

        return $mergedDriver;
    }
}
