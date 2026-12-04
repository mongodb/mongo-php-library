<?php

namespace MongoDB\Tests;

use PHPUnit\Event\TestRunner\Started;
use PHPUnit\Event\TestRunner\StartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

use function getenv;
use function preg_match;
use function preg_replace;
use function strtr;

/**
 * Prints the test configuration before the test run starts.
 */
final class PrintConfigurationExtension implements Extension, StartedSubscriber
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber($this);
    }

    public function notify(Started $event): void
    {
        $template = <<<'OUTPUT'
Test configuration:
  URI: %uri%
  Database: %database%
  API version: %apiVersion%
  
  crypt_shared: %cryptSharedAvailable% 
  mongocryptd: %mongocryptdAvailable%

OUTPUT;

        // Redact credentials in the URI to be safe
        $uri = TestCase::getUri();
        if (preg_match('#://.+:.+@#', $uri)) {
            $uri = preg_replace('#(.+://).+:.+@(.+)$#', '$1<redacted>@$2', $uri);
        }

        $configuration = [
            '%uri%' => $uri,
            '%database%' => TestCase::getDatabaseName(),
            '%apiVersion%' => getenv('API_VERSION') ?: 'Not configured',
            '%cryptSharedAvailable%' => FunctionalTestCase::isCryptSharedLibAvailable() ? 'Available' : 'Not available',
            '%mongocryptdAvailable%' => FunctionalTestCase::isMongocryptdAvailable() ? 'Available' : 'Not available',
        ];

        echo strtr($template, $configuration) . "\n";
    }
}
