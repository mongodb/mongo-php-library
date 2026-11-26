# Contributing to the PHP Library for MongoDB

## AI Usage

We welcome contributions made with the help of AI. However, maintenance of this
project is a human responsibility, and reviewing pull requests requires real, human
time and energy. As such, please consider if:

* your change solves a real, defined problem,
* you understand the changes you're contributing,
* you have invested your own time and judgment in the change.

Your PR may be rejected if the team feels it does not apply the above principles.

## Initializing the Repository

Developers who would like to contribute to the library will need to clone it and
initialize the project dependencies with [Composer](https://getcomposer.org/):

```
$ git clone https://github.com/mongodb/mongo-php-library.git
$ cd mongo-php-library
$ composer update
```

In addition to installing project dependencies, Composer will check that the
required extension version is installed. Directions for installing the extension
may be found [here](https://php.net/manual/en/mongodb.installation.php).
Composer will also install the submodule required for running spec tests.

Installation directions for Composer may be found in its
[Getting Started](https://getcomposer.org/doc/00-intro.md) guide.

## Testing

The library's test suite uses [PHPUnit](https://phpunit.de/), which is installed
through the [PHPUnit Bridge](https://symfony.com/phpunit-bridge) dependency by
Composer.

The test suite may be executed with:

```console
$ composer run test
```

The `phpunit.xml.dist` file is used as the default configuration file for the
test suite. In addition to various PHPUnit options, it defines environment
variables such as `MONGODB_URI` and `MONGODB_DATABASE`. You may customize
this configuration by creating your own `phpunit.xml` file based on the
`phpunit.xml.dist` file we provide.

To run tests against a cluster that requires authentication, either include the
credentials in the connection string (i.e. `MONGODB_URI`) or set the
`MONGODB_USERNAME` and `MONGODB_PASSWORD` environment variables accordingly.
Note that `MONGODB_USERNAME` and `MONGODB_PASSWORD` will override any
credentials present in the connection string.

### Environment Variables

The test suite references the following environment variables:

 * `MONGODB_DATABASE`: Default database to use in tests. Defaults to
   `phplib_test`.
 * `MONGODB_PASSWORD`: If specified, this value will be appended as the
   `password` URI option for clients constructed by the test suite, which will
   override any credentials in the connection string itself.
 * `MONGODB_URI`: Connection string. Defaults to `mongodb://127.0.0.1/`, which
   assumes a MongoDB server is listening on localhost port 27017.
 * `MONGODB_USERNAME`: If specified, this value will be appended as the
   `username` URI option for clients constructed by the test suite, which will
   override any credentials in the connection string itself.

The following environment variable is used for [stable API testing](https://github.com/mongodb/specifications/blob/master/source/versioned-api/tests/README.md):

 * `API_VERSION`: If defined, this value will be used to construct a
   [`MongoDB\Driver\ServerApi`](https://www.php.net/manual/en/mongodb-driver-serverapi.construct.php),
   which will then be specified as the `serverApi` driver option for clients
   created by the test suite.

The following environment variables are used for [load balancer testing](https://github.com/mongodb/specifications/blob/master/source/load-balancers/tests/README.md):

 * `MONGODB_SINGLE_MONGOS_LB_URI`: Connection string to a load balancer backed
   by a single mongos host.
 * `MONGODB_MULTI_MONGOS_LB_URI`: Connection string to a load balancer backed by
   multiple mongos hosts.

The following environment variables are used for [CSFLE testing](https://github.com/mongodb/specifications/blob/master/source/client-side-encryption/tests/README.md):

 * `AWS_ACCESS_KEY_ID`
 * `AWS_SECRET_ACCESS_KEY`
 * `AWS_TEMP_ACCESS_KEY_ID`
 * `AWS_TEMP_SECRET_ACCESS_KEY`
 * `AWS_TEMP_SESSION_TOKEN`
 * `AZURE_TENANT_ID`
 * `AZURE_CLIENT_ID`
 * `AZURE_CLIENT_SECRET`
 * `CRYPT_SHARED_LIB_PATH`: If defined, this value will be used to set the
   `cryptSharedLibPath` autoEncryption driver option for clients created by the
   test suite.
 * `GCP_EMAIL`
 * `GCP_PRIVATE_KEY`
 * `KMIP_ENDPOINT`
 * `KMS_ENDPOINT_EXPIRED`
 * `KMS_ENDPOINT_WRONG_HOST`
 * `KMS_ENDPOINT_REQUIRE_CLIENT_CERT`
 * `KMS_TLS_CA_FILE`
 * `KMS_TLS_CERTIFICATE_KEY_FILE`

### Updating spec tests

Tests from the MongoDB Specifications repository are included through a
submodule and updated automatically through Dependabot. To update tests
manually, switch to the `tests/specifications` directory and update the
repository to the appropriate commit. Remember to commit this change to the
library repository.

#### Handling test failures on updates

Failures on updates can occur for multiple reasons, and the remedy to this will
depend on the type of failure. Note that only tests for implemented
specifications are run in the test runner.

 * If a specification is not fully implemented (e.g. a recent change to the spec
   has not been applied yet), skip the test in question with a reference to the
   ticket that covers the change
 * If a test fails because it uses features not yet implemented in the unified
   test runner, skip the corresponding test with a reference to the ticket that
   covers implementing the new features
 * If the test failure points to a bug in the spec, consider the effort required
   to fix the failure. If it's a small change, commit and push the fix directly
   to the pull request. Otherwise, skip the test with a reference to a ticket to
   fix the failing test.

The goal is that the library passes tests with the latest spec version at all
times, either by implementing small changes quickly, or by skipping tests as
necessary.

## Continuous integration

 * GitHub Actions (`.github/workflows/`) runs the fast checks on pull requests:
   tests on a small matrix of local servers, coding standards, static analysis
   and the generator diff.
 * Evergreen (`.evergreen/config/`) runs the full matrix: all supported PHP and
   server versions, all topologies, CSFLE, load balancer, and the `atlas` group
   on a provisioned Atlas cluster.

When you edit a file in `.evergreen/config/templates/`, never edit
`.evergreen/config/generated/` by hand: regenerate it and commit the result.

```console
$ php .evergreen/config/generate-config.php
```

### Extension version

The `ext-mongodb` constraint in `composer.json` is the only thing to maintain.
Everything else is deduced from it and from the versions published on PECL by
`tools/extension-version.php`, used by both CI systems:

```console
$ php tools/extension-version.php stable
```

Four targets are available:

 * `stable`: highest version the constraint allows
 * `lowest`: lowest version the constraint allows, with lowest Composer
   dependencies
 * `next-stable`: maintenance branch of the latest released extension minor
   version
 * `next-minor`: development branch of the next extension minor version

Evergreen builds all four, selected with `EXTENSION_TARGET` in
`.evergreen/config/templates/build/build-extension.yml`. GitHub Actions covers
`stable` and `lowest`, through the `driver-version` input of the setup action.

When you need an extension version that is not released yet, bump the
`ext-mongodb` constraint to it. No version published on PECL then satisfies the
constraint, so every job of both CI systems builds the extension from its
development branch, and the release workflow refuses to run. Both go back to
released versions on their own once the extension is published.

## Backward compatibility

When submitting a PR, be mindful of our backward compatibility guarantees. Our 
BC policy follows [Symfony's Backward Compatibility Promise](https://symfony.com/doc/current/contributing/code/bc.html).

In short, this means we use semantic versioning and guarantee backward 
compatibility on all minor releases. For a more detailed definition, refer to 
the Symfony docs linked above.

## Code quality

Before submitting a pull request, please ensure that your code adheres to the
coding standards and passes static analysis checks.

```console
$ composer run checks
```

### Coding standards

The library uses [Mago](https://mago.carthage.software/) for formatting, linting,
and static analysis. Composer installs a pinned version as a development
dependency. The first invocation of `vendor/bin/mago` downloads the matching
binary from GitHub; subsequent runs reuse it. Set `GITHUB_TOKEN` or `GH_TOKEN`
if GitHub's anonymous download rate limit is reached.

The shared configuration is in `mago.toml` and targets the minimum supported PHP
version. Generated Builder code and pipeline fixtures are not formatted; change
the generator instead. Dependencies and driver type patches are read for type
information but are not linted or formatted.

```console
$ vendor/bin/mago fmt --check
$ vendor/bin/mago lint
```

To format code or apply safe lint fixes:

```console
$ vendor/bin/mago fmt
$ vendor/bin/mago lint --fix
```

Review lint fixes before committing. Do not add native types to existing public
or protected library methods, since that can break downstream overrides.

The formatter follows the library's established style: nullable types are written
as `string|null` rather than `?string`, and when a binary expression wraps, the
operator starts the continuation line.

Mago's linter covers several modernization checks previously handled by Rector,
but is not a general-purpose refactoring replacement. PHP-version and PHPUnit
upgrades may still need manual changes.

### Static analysis

The analyzer checks `src`, `examples`, and `tests/Type`. Existing Psalm PHPDoc
types and the public `@psalm-taint-sink` annotations are retained for compatibility
with downstream users. Mago does not replace downstream Psalm NoSQL taint analysis.
Array shape types defined with `@psalm-type` must be suffixed with `Shape`
(e.g. `SearchIndexShape`, `OperationShape`).

```console
$ vendor/bin/mago analyze
```

### Baselines

`mago-analysis-baseline.toml` and `mago-lint-baseline.toml` cover existing issues.
They use count-based baselines so formatting does not invalidate line numbers.
Fix new issues instead of adding them to the baselines.

To remove fixed issues without adding new ones:

```console
$ vendor/bin/mago analyze --remove-outdated-baseline-entries
$ vendor/bin/mago lint --remove-outdated-baseline-entries
```

If adding existing technical debt is unavoidable, regenerate the relevant
baseline explicitly:

```console
$ vendor/bin/mago analyze --generate-baseline
$ vendor/bin/mago lint --generate-baseline
```

## Documentation

Documentation for the library is maintained by the MongoDB docs team and is kept
in the [mongodb/docs-php-library](https://github.com/mongodb/docs-php-library)
repository.

## Releasing

The releases are created by the maintainers of the library. The process is documented in
the [RELEASING.md](RELEASING.md) file.
