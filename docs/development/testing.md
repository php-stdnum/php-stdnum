# Testing and generated files

For a single identifier, start with its tests and independent vectors. For example, run `vendor/bin/pest tests/DE/VatTest.php --parallel`. With `--parallel`, Pest accepts one file or directory. Leave it out to run several files together. Check documentation-only edits through the affected examples, links, generators and export rules. `vendor/bin/pest tests/Integration/GuideExamplesTest.php --parallel` runs the complete PHP programs of the README and the guides below a namespace. It leaves out those that need a package or file missing from a development checkout, and checks how many there are. Import the classes they use and start PHP's own classes, such as `\DateTimeImmutable`, with a backslash. The [contribution guide](../../CONTRIBUTING.md) covers local setup.

[Ordinary checks](#ordinary-checks) · [Generated files](#generated-files-and-fixtures) · [Local package installation](#test-a-local-package) · [Workspaces](#workspaces) · [Comparisons](#behavioral-comparisons-and-authority-checks) · [Framework hosts](#framework-hosts) · [Mutation testing](#mutation-testing) · [Performance](#performance) · [Identifier relationships](#identifier-relationships)

## Ordinary checks

The **CI** workflow runs on pushes to `main` and on pull requests. To run the ordinary checks and all eight application hosts on demand, use **Actions → CI → Run workflow** or `gh workflow run ci.yml --ref main`. [CI workflow](../../.github/workflows/ci.yml)

Use a separate checkout for each 64-bit PHP runtime. Do not put it below a folder named `tests`. Doctrine then reports its own deprecated calls too, and one conversion test fails. The arithmetic reference tests require BCMath and the database tests use PDO SQLite. The library tests install individual Illuminate components. The [application hosts](#framework-hosts) install the full framework separately.

| PHP | Full Pest suite in CI | Additional local full suites |
| --- | --- | --- |
| 8.3, 8.4, 8.5 | Illuminate 12 | Illuminate 13 |
| 8.6 | Illuminate 13 | Covered by the full suite |

To reproduce a test job, put the selected PHP first on `PATH` in a clean checkout. Use `major=13` on PHP 8.6 and `major=12` on PHP 8.3–8.5.

```sh
major=12
composer validate --strict
bash tests/Integration/laravel/install-components.sh "$major"
composer check-platform-reqs
composer --no-cache audit
composer --no-cache audit --locked
report=$(mktemp -d)
set -eo pipefail
STDNUM_TEST_LIST="$report/expected.json" vendor/bin/pest --ci --bootstrap=bin/list-tests.php --list-tests > /dev/null
vendor/bin/pest --ci --parallel --processes=4 --display-deprecations --log-junit="$report/suite.xml" 2>&1 | tee "$report/pest.log" \
    && php bin/check-junit.php "$report/suite.xml" "$report/pest.log" "$report/expected.json"
```

Without `--ci`, a forgotten `->only()` replaces the suite with one test. Pest also exits with 0 after a skipped, incomplete or risky test. The discovery pass lists each offline case without running it. The final check compares those classes, names and files with JUnit, checks every suite total and requires a clean runner summary. Keep all three files together in a fresh directory for each run. Verify the commit separately. JUnit alone cannot identify a revision when the tests have the same names. Run the suite as an ordinary user, because one test is skipped for root. [Report check](../../bin/check-junit.php)

The library does not track `composer.lock`. With no lock, the script uses [temporary Composer constraints](https://getcomposer.org/doc/03-cli.md#update-u-upgrade) on Contracts, Support, Translation and Validation. It installs an existing lock as written and checks all four installed majors in either case. A plain `composer install` without a lock can select Illuminate 13 on any supported PHP. Use a fresh checkout to change families. The adapter analysis job keeps Illuminate 12 on PHP 8.3. The contracts-only consumer has its own production manifest.

For every commit proposed for release, run the full Pest suite on all seven pairs, including changes to tests, documentation and CI. Repeat the matrix on every new commit ID after rewriting a series. Check both reports of every run in the same way and review each rejected case. On PHP 8.3–8.5 repeat the installation with `major=13` in a fresh checkout. On a machine with enough workers, change `--processes=4` to `--processes=28`.

On PHP 8.6.1, [Illuminate Support 12.78.0](https://github.com/laravel/framework/blob/v12.78.0/src/Illuminate/Support/Str.php#L1720-L1732) calls the deprecated `mb_split()` from `Str::studly()`. Worker assignment and the per-process cache affect which tests report it. Using a supported pair in CI leaves that upstream call unchanged. To reassess a new 12.x patch, repeat the suite on PHP 8.6 with each major in separate checkouts and `error_reporting=-1` in the CLI configuration inherited by workers. Compare reported locations and the ten validation callbacks. Check standalone `Str::studly()`, container closure construction and HTTP session handling separately.

Other local checks include the following.

```sh
vendor/bin/pest --parallel
composer stan
composer stan:adapters
vendor/bin/phpstan analyse -c tests/Integration/laravel/phpstan-clock.neon
composer lint
composer validate --strict
php bin/reality-check
reuse lint
```

The ordinary suite includes manifest, architecture, registry, typed-failure and native generation contracts. The core and adapter PHPStan configurations include the clock rules. The separate clock check covers the Laravel casts and HTTP resources. Real Laravel applications check those files at the maximum PHPStan level with their framework dependencies installed. Pint requires extensionless bin scripts to be named in the lint and fix commands.

### Exception trace survey

Run `vendor/bin/pest tests/Contract/ExceptionTraceSurveyTest.php --parallel` for all five scenarios. To inspect the direct helper probes alone, make an instrumented copy from the repository root with development dependencies installed.

```sh
survey=$(mktemp -d)
php -r 'require "vendor/autoload.php"; Stdnum\Tests\Contract\TraceSurvey::copyLibrary(".", $argv[1], true);' "$survey"
php -d error_reporting=-1 -d zend.exception_ignore_args=0 \
    -d zend.exception_string_param_max_len=1000000 -d memory_limit=1G \
    tests/Contract/trace-survey.php . "$survey" helpers
```

Remove the temporary copy after inspection. The [survey](../../tests/Contract/trace-survey.php) counts attempts separately from observed entries. It checks the first body entered even when a helper throws, and inspects exception arguments. It probes locally declared concrete static methods of any visibility under `Algorithm`, `Support` and `Internal` with a named `string` first parameter and supported remaining required arguments. It skips `BundledData`, which takes a file path, and probes the function `modDecimalString` separately. The `entries` scenario checks frames throughout representative calls, including framework callbacks.

The error handler respects `error_reporting()`. With all levels enabled, it inspects deprecation traces and continues. Other reported errors throw. Keep the JSON private because it identifies the installation. PHPUnit receives one aggregate diagnostic grouped by scenario, source file, severity and line. It shows basenames with local ordinals for collisions and omits directories, messages and argument values.

## Generated files and fixtures

Edit the declaration or reviewed input, regenerate its output and inspect the diff. Include affected generated files and independent fixtures in the same contribution.

| Change | Regenerate | Check |
| --- | --- | --- |
| [Validation translations](translations.md) | `composer generate-translations` | `composer check-translations` and `python3 tests/Integration/test_translations.py` |
| Registry declaration or Doctrine type | `composer generate-manifest` | Inspect the registry manifest diff and run `composer check-doctrine-types`. |
| Registry capabilities or coverage gaps | `composer generate-inventory` | `composer check-inventory` |
| Native generation policy | `composer generate-faker-quality` | `composer check-faker-quality` |
| Enforced sub-SOURCED rule | `composer generate-provenance` | `composer check-provenance` and the [shape tests](../../tests/Registry/ProvenanceShapeTest.php) |
| IBAN profiles | `composer generate-iban-profiles` | `composer check-iban-profiles` |

When adding a selector:

1. Derive accepted and rejected vectors from the exact issuing field, exercise the typed rejection, and implement the value object and its NumberType metadata. Put the vectors in `tests/<CC>/<Type>/TestVectors.php`, class `Stdnum\Tests\<CC>\<Type>\TestVectors`. The [exception contracts](../../tests/Contract/InvalidInputs.php) also read its `VALID` and `INVALID` constants. Without that file they fall back to a country-level `tests/<CC>/TestVectors.php`, which is shared by every type of that country. Cite the rules, sources and grades in the identifier's provenance section of its [reference page](../reference/README.md) and link that section from the class documentation. No check reports a missing section. Record each enforced rule graded below SOURCED in [`src/Registry/Provenance.php`](../../src/Registry/Provenance.php), the source of the generated [provenance register](../../PROVENANCE.md).
2. Keep the explicit selector/class expectations in [IdentifierResolutionTest](../../tests/Registry/IdentifierResolutionTest.php), the independent contract samples and [kind examples](../../tests/Registry/KindFacetTest.php) aligned. Update the applicable [country and kind rosters](../../tests/Unit/ScaffoldTest.php), [all-types detection scope](../../tests/Detection/ScopeTest.php), [regional membership](../../tests/Unit/RegionTest.php) and [geographic registrations](../../tests/Geographic/RegistrationTest.php). Add a comparison fixture or document why no pinned oracle covers the field in [OracleFixtureTest](../../tests/Oracle/OracleFixtureTest.php). Keep the fixed [CommonSet comparison roster](../../tests/Differential/CommonSet/README.md) intact. Its current-population check reads the independently maintained `IdentifierSamples` row.
3. Add a row to `resources/registry/faker-quality.json` in registry order for every selector, including validator-only types. For a concrete example see `ad.codi_postal`: its lexical domain is AD + three digits, its generator draws one parish from 1–7 and formats AD followed by the parish and 00. Its control applicability is NONE and its clock policy is IGNORED. Record the source reference, construction subset, independent formation/control rules with scope and evidence grade, draw order, limitations and collision risk. For a validator-only class, give the missing-generation reason and omit fabricated construction rules.
4. Regenerate the registry, Doctrine types, inventory and Faker quality tables with the commands above. Regenerate the three framework fixtures below. Review the independent integration samples, Faker roster and typed reasons. When a selector or its rejection reasons change, regenerate the [reason matrix](../../tests/Contract/reason-taxonomy-matrix.txt) with `STDNUM_UPDATE_REASON_MATRIX=1 vendor/bin/pest tests/Contract/ReasonTaxonomyTest.php --filter='pins it against drift' --parallel`. Review the changed rows against the test vectors before committing.
5. Exercise the affected unit, scoped detection, contract, comparison and framework tests. The registry-driven contracts include the new type without further edits. Default to full masking. For a native Masked case, use `Stdnum\Support\MasksIdentifier` and set `private const MASK_FORMAT` to the format enum’s class name. The [mask test](../../tests/Unit/MaskSweepTest.php) fails for a visible character that its table does not list. It tries several lengths of a type, but not all of them. If your type accepts others, add a value to `moreMaskValues()`. Before you add a type to that table, check in the source what each visible character states. Any exception for a personal type needs a separate review, a documented reason and a test for the exact visible positions. [Tier-0 conformance](../../tests/Contract/Tier0ConformanceTest.php) parses the output of every non-masking `format()` case back, including `Separated`. The [representation contract](../../tests/Contract/RepresentationTest.php) round-trips string, JSON, presenter and native serialization output. Like the neighbouring value objects, use `Stdnum\Support\SerializesIdentifier` so that a restored object is validated again. Keep the canonical text in a `public string $value`. Only a [sensitive type](../../src/Contract/SensitiveIdentifier.php) hides it. A type validated against a reference date uses `Stdnum\Support\SerializesDatedIdentifier` and records that day, as the existing dated types do. A placeholder selector or unit fixture alone does not establish support.
6. Update the counts of identifiers, generators and types with encoded fields in the [README](../../README.md) and in the [components](../guide/components.md) and [FakerPHP](../integrations/fakerphp.md) guides. No check derives them. Record the user-visible change under Unreleased in the [changelog](../../CHANGELOG.md). After a registry change, regenerate the [comparison inventory](research.md#comparing-implementations).

For a new selector, supply samples independently to the [exception contracts](../../tests/Contract/InvalidInputs.php) and [integration fixtures](../../tests/Integration/Fixtures/IdentifierSamples.php). Regenerate Symfony attributes and DTOs and the Doctrine entity fixture from the updated registry.

```sh
python3 tests/Integration/symfony/run.py --generate-fixture
php -r 'require "vendor/autoload.php"; require "tests/Integration/doctrine/EntityFixtureGenerator.php"; echo Stdnum\Tests\Integration\DoctrineApplication\EntityFixtureGenerator::generate();' > tests/Integration/doctrine/entities/IdentifierRecord.generated.php
```

A type that lists `Kind::Person` and not `Kind::Vat` returns an empty array from `__debugInfo()`, so `print_r()` and `var_dump()` do not show the number. The [debug output contract](../../tests/Contract/DebugOutputTest.php) finds these types in the registry.

For native generation, maintain the [independent Faker roster and its reference dates](../../tests/Contract/FakeableContractTest.php) and the [reviewed domains](../../resources/registry/faker-quality.json). Record why a validator-only type lacks a generator. Run the identifier-specific fixture builders in check mode after changing their inputs. The CI configuration lists exact checks for data-backed schemes such as GS1 and DOI. [CI commands](../../.github/workflows/ci.yml)

### Changing an existing type or an adapter

Start with a failing test, as for a new selector. The places below belong to the same contribution.

| Change | Also update or run |
| --- | --- |
| National rule | The rule and its grade on the [reference page](../reference/README.md), [`Provenance.php`](../../src/Registry/Provenance.php) for a grade below SOURCED, and the [recorded comparison](../../tests/Oracle/README.md#recording-a-difference) if a verdict changes. Add [migration notes](releasing.md#version-and-compatibility-policy) when the type accepts less. |
| Encoded birth date or sex | Implement the [shared contracts](../reference/api.md#comparing-personal-fields) and return null when the number leaves the field open. Age checks and the framework rules read them without further changes. Add the selector to [CapabilityRoutesTest](../../tests/Semantic/CapabilityRoutesTest.php) and to the table and count in the API reference and the README. Regenerate the inventory. |
| Conversion | Follow the [relationship rules](architecture.md#explicit-relationships), test each direction and its null results in [`tests/Relationships`](../../tests/Relationships) and describe the operation in the [relationships guide](../guide/relationships.md). |
| Adapter | `vendor/bin/pest tests/Integration --parallel`, then `tests/FakerPHP` for the FakerPHP provider. Finish with `composer stan:adapters` and one [application host](#local-application-matrix) of that framework. |

## Test a local package

To test a checkout in a separate consumer, put a Composer path repository in that consumer's manifest. Set the URL to the checkout, keep other repositories required by the consumer and use `symlink: false` for a physical installation. This minimal manifest is sufficient for a core-only smoke test.

```json
{
    "name": "example/stdnum-consumer",
    "description": "Smoke test for a local php-stdnum checkout.",
    "license": "MIT",
    "require": { "php-stdnum/php-stdnum": "dev-main" },
    "repositories": [
        {
            "type": "path",
            "url": "/absolute/path/to/php-stdnum",
            "options": {
                "symlink": false,
                "versions": { "php-stdnum/php-stdnum": "dev-main" }
            }
        },
        { "packagist.org": false }
    ]
}
```

From the consumer, run `composer update --no-dev` and `composer check-platform-reqs --no-dev`. Use the consumer's own autoloader and record the checkout revision and resolved package metadata. To inspect what users receive in a dist installation, follow the [release checks](releasing.md).

## Workspaces

For integration and mutation runs, set `STDNUM_VERIFY_ROOT` to a writable data volume outside the checkout. The default is a sibling directory named `stdnum-verification`. Give each run a fresh workspace under that root. The manager sets child temporary directories, shares download caches and checks available space, inodes and output budgets. Keep incompatible runtimes, dependency graphs and databases separate. Inspect completion status and remove disposable installations after review once child processes have exited. [Workspace manager](../../tests/Integration/verification_storage.py)

After changing a Python tool in `tests/Integration/`, run its test file, for example `python3 tests/Integration/test_host_matrix.py`. The PHP 8.4 job in CI runs the tests of the host runners, workspace manager, package mirror, archive check, corpus builders and mutation tools. `test_mutation_resources.py` needs the pinned packages of the mutation workflow, so it runs only there.

## Behavioral comparisons and authority checks

Two-tree comparisons run each implementation in its own PHP process and verify both source paths. Give the runner a disposable physical baseline. It changes a known location to prove the observation responds and verifies the restored bytes. Compare verdicts, typed reasons, formats, detection order, values and generator state. [Comparison runner](../../tests/Differential/CommonSet/README.md)

Ordinary CI replays the committed authority corpora offline. The live checks use development-only probes excluded from distribution archives. They can submit a raw specimen even when a parser regression would prevent construction of a VAT object. [Routing](../../tests/Reality/VatRealityRouting.php) requires a registered national VAT delegate in an EU member state and explicit approval of its selector. Adding a parser alone cannot authorize a probe. [CorpusRouting](../../tests/Reality/CorpusRouting.php) lists every corpus file with its probe or with the reason why none asks about it. `bin/reality-check` stops before the replay and the live lookups when the files, this list and the approved selectors disagree. Its report separates the files that have a probe from the files on which it ran. The KBO probe runs in the live Pest group, so this report always shows zero runs for it. The core tests run independently of php-stdnum/online.

**Authority freshness** runs every Monday at 04:17 UTC and on manual dispatch. The VIES corpus replay reports confirmations, lapsed registrations and inconclusive lookups by corpus. The live Pest group also checks Belgium’s KBO register. The Belfiore check compares all T4 municipality codes and names with the committed snapshot. Each probe reports its own outcome in the job summary. [Authority workflow](../../.github/workflows/authority-freshness.yml) · [Corpus sources and terms](../../tests/Reality/corpora/README.md)

A live contradiction, a failed offline replay, a local execution failure or an invalid response fails the workflow. A temporary outage produces an inconclusive result and a warning. Read the confirmation and skip counts, including on a green run. A lapsed VIES registration supplies no evidence about the identifier’s structure. [Rules and evidence](research.md)

The Belfiore checker distinguishes these outcomes when run directly with `php bin/check-belfiore-freshness.php`.

| Exit | Result | Maintainer action |
| --- | --- | --- |
| 0 | All T4 codes and names match. | Record the observation date. |
| 1 | T4 added, removed or renamed a municipality. | Review the differences and verify the source change. |
| 2 | T4 is unavailable. | Retry when the service recovers. |
| 3 | T4 returned an unexpected or incomplete response. | Inspect the response and parser before refreshing. |
| 4 | A local prerequisite or the committed input failed. | Check cURL, mbstring and the local snapshot. |

For a confirmed change, fetch with `php bin/fetch-belfiore-comuni.php` into a temporary file. Review the completed output before replacing the snapshot and regenerating the table. The weekly workflow only compares data. [Belfiore sources](../../resources/it/README.md)

## Framework hosts

CI runs eight representative application hosts on manual dispatch and for each main push or pull request that changes `src/`, `resources/`, `composer.json`, `.gitattributes`, `bin/check-junit.php`, `tests/Integration/`, `tests/Contract/TraceSurvey.php`, `tests/Differential/Arm.php`, the shared `tests/RO/Cnp/TestVectors.php` fixture or the workflows. With hosts enabled, CI runs 15 jobs. The final `complete` job requires all four library suites, adapter analysis and the path selector to pass. It also checks that the application hosts passed when selected or were skipped when the selector excluded them.

| Application jobs | PHP | Selection |
| --- | --- | --- |
| Laravel | 8.4 | 12 and 13, with FakerPHP 1.24.1 on 13 |
| Laravel | 8.6 | 13 without the extra FakerPHP fixture |
| Symfony | 8.4 | 6.4, 7.4 and 8.2 |
| Doctrine | 8.4 | Symfony 8.2 and a pinned DBAL 4.6.0 graph on Symfony 8.1 |

The Laravel jobs resolve the current compatible patch for each major. List application profiles with `python3 tests/Integration/run-host-matrix.py --list`. Use the runner's `--help` for per-host arguments. Doctrine uses SQLite and selected PostgreSQL and MariaDB configurations. Install the matching PDO driver and local server tools for those profiles. Core and FakerPHP probes use isolated production installations. [Compatibility](../guide/compatibility.md) · [Core consumer](../../tests/Integration/core/README.md) · [FakerPHP runner](../../tests/Integration/fakerphp/run.py)

Each host checks its actual dependency graph, PHP platform, loaded sources, fixtures and applicable database behavior. It compares the installed library with the checkout before and after its tests and refuses a changed, missing or additional file. A deprecation, notice or warning in the application tests fails the host. PHPUnit leaves out diagnostics silenced with `@`, the form in which Symfony and Doctrine announce their deprecations, so a host does not show that an adapter uses a deprecated framework API.

### Local application matrix

The [local runner](../../tests/Integration/run-host-matrix.py) defines 53 application profiles. Eight cover Laravel, 15 Symfony and 30 Doctrine. The standard Laravel profiles pin 12.77.0 on PHP 8.3–8.5 and 13.46.0 on PHP 8.3–8.6. A separate PHP 8.4 profile resolves Laravel 13 with FakerPHP 1.24.1. On PHP 8.6 there is one Symfony profile with version 8.1, Forms and Serializer, and one Doctrine profile with DBAL 4.5 and ORM 3 on SQLite. CI resolves the requested Laravel majors independently.

For one profile, set up a [workspace](#workspaces) and run the following commands. Use a fresh directory for each run. The runner needs only the selected PHP binaries and their SQLite extensions. Use `--sqlite86` with a directory containing matching `pdo_sqlite.so` and `sqlite3.so` modules if PHP 8.6 does not load them by default.

```sh
python3 tests/Integration/run-host-matrix.py --list
python3 tests/Integration/run-host-matrix.py \
  --work-dir="$STDNUM_VERIFY_ROOT/laravel86" --only=laravel13-php8.6-current \
  --php86=php8.6 --allow-package-downloads
```

Omit `--only` for the full run. Supply `--tooling83`, `--tooling84` and `--tooling85` pointing to compatible development installations for the three separate no-dev consumers. Choose a short work path for the private database sockets. By default Composer uses cached downloads. Audits still require Packagist access. Check `passed` and `complete_matrix` in `execution-summary.json` after successful shutdown. A selected run skips the three consumers and leaves `complete_matrix` false.

A failed host stops the remaining ones. The runner then prints the last lines of the log that explains the failure. The exit status is 1 after a failure and 3 if every host passed but a private database did not stop cleanly. On SIGINT or SIGTERM a runner stops its child processes and databases first and then ends with that signal.

## Mutation testing

The Composer commands run native Pest mutations in parallel. Enable PCOV for PHP and child processes and limit CPU affinity to the available worker budget. The observer checks the installed versions and source bytes of the components it instruments.

Use a separate checkout with PHP 8.4. Run the full `composer update` command from **Resolve mutation dependencies** in the [mutation workflow](../../.github/workflows/mutation.yml), including all seven `--with` pins. An ordinary development install can resolve versions the observer cannot instrument.

```sh
python3 tests/Integration/mutation_schedule.py check
composer test:mutation:core
composer test:mutation
```

For an authorized hosted measurement, open **Actions → Mutation testing → Run workflow** and select the ref and scope. The default `core` measures Algorithm and Support. Select `full` explicitly to run all thirteen complementary shards and the collector. Both modes verify the partition and tooling against the resolved lock first. Find the artifacts on the workflow run's summary page. [Mutation workflow](../../.github/workflows/mutation.yml)

| Artifact | Contents | Retention |
| --- | --- | --- |
| `mutation-core-measurement` | Completed core measurement and non-kill identities | 30 days |
| `mutation-shard-N` | Sealed `shard.json` for one completed selection | 30 days |
| `mutation-diagnostic-core` or `mutation-diagnostic-N` | Available evidence from a failed, incomplete or cancelled measurement | 7 days |

The diagnostic JSON is limited to 96 KiB. It records the measurement command’s exit separately from the native process exit. It includes available source and lock identities, category counts, up to 32 unverified mutant IDs with recognized reasons, and resource-limit evidence. Missing observations stay unknown. For example, exit 255 identifies how the child terminated. Its cause requires further evidence.

The diagnostic scans the first and last 32 KiB of the retained process log for recognized PHP, PHPUnit and process messages. Arbitrary output, arguments and paths stay in the workspace. The report records available byte counts and flags truncation when the capture limit was reached or the excerpts omit the middle. An empty excerpt means the scanned bytes contained no recognized message.

A worker timeout that returns control to Pest can appear in the observer’s counts. Cancellation can leave a partial log, and forced termination at the hosted limit can prevent staging or upload altogether. Only sealed shard measurements enter the collector.

The collector requires a complete, verified set of shards. An interrupted or timed-out shard leaves the full population unmeasured, so there is no global score. The hosted execution time limit still applies. Composer preloads the procedural CNP wrappers before Pest can instrument them. Pass targeted paths as one comma-separated `--path` argument. Report assertion kills over the entire eligible population. Timeouts, errors, warnings and unobserved mutants earn zero assertion-kill credit. Review surviving behavior and retain regressions for relevant gaps.

## Performance

For the published core package, the release benchmark installs a clean Composer consumer and measures first use, warm operations, memory and installed footprint. Use its smoke mode to check the fixtures. [0.1.0 results and reproduction commands](../guide/performance.md)

For historical comparisons, the [comparison runner](../../tests/Performance/run.py) retains its pinned path-package graphs, Composer 2.11.3 PHAR and optional FPM lane. It needs one pinned logical CPU, at least 1 GiB available memory, a fresh external workspace and a compatible revision. The focused IBAN runner compares a baseline revision with a candidate checkout. Host qualification uses separate framework workloads. [IBAN regression comparison](../../tests/Performance/iban.py) · [Framework measurement probe](../../tests/Performance/measure.php)

## Identifier relationships

Run `vendor/bin/pest --parallel --processes=28 tests/Relationships` for direct projections and construction. Include independently specified targets, significant zeros, mismatching profiles, lossy reversals and explicit dates where relevant. Integration suites exercise conversions after casting, deserialization, hydration and fixture generation. [Relationships catalogue](../guide/relationships.md)
