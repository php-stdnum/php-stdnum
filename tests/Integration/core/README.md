# Framework-free production consumer

The runner uses [managed verification storage](../../../docs/development/testing.md#workspaces)
by default. Keep concise summaries and remove raw consumers after acceptance/local
commit. `verification_storage.py core --help` exposes pinned-lock reuse and budgets.

Set `VERIFY_DIR` to an external directory on a filesystem with room for the test hosts. Run a physical production installation and the complete registered-type probe:

```sh
bash tests/Integration/core/run.sh php8.3 "$VERIFY_DIR"/core83
bash tests/Integration/core/run.sh php8.4 "$VERIFY_DIR"/core84
bash tests/Integration/core/run.sh php8.5 "$VERIFY_DIR"/core85
```

Use separate consumer directories for independent runtimes. The path repository
mirrors source rather than symlinking it. Composer runs with network disabled and
installs only production requirements. The probe loads that installation's own
sources, resolves every stable ID, parses the shared synthetic fixtures through
the codec and checks matching objects, normalization and negative controls. It exercises
the framework-neutral Presenter for the full Registry, checking canonical and masked output,
explicit metadata, null preservation and EU VAT full redaction. It
rejects incomplete populations, unexpected production packages and loaded optional
framework classes or interfaces. Shared test specimens are read explicitly without loading the
repository's development autoloader.

The ordinary fixture contract compares selector and class declarations in the source
attributes with the generated Registry and checks each class against its independently
maintained integration specimen. Run its two omission controls in a disposable copy:

```sh
php tests/Integration/Fixtures/discriminate.php "$VERIFY_DIR"/population-controls
```

The command removes the Swiss AHV fixture, restores it, then removes the `ch.ahv`
Registry entry. Each omission must produce its own named assertion failure. Between
omissions and again at the end, it checks restored bytes and file modes and reruns
the intact population test. Give each PHP runtime a fresh output directory.

Prove the byte comparison responds to a changed installed source file (the command
changes and restores only that disposable consumer):

```sh
php8.4 tests/Integration/core/probe.php "$VERIFY_DIR"/core84 --prove-source-comparison
```

The control and restored probes each execute every registered type. The intervening probe
must fail specifically on the applied source mismatch; every changed byte is
restored before returning.

An optional third argument selects compatible development tooling for six real
installation tests, including applied/read-back/restored changes to the
installed PHP requirement and forbidden mandatory Symfony, Illuminate and Doctrine
requirements, plus a source-directory symlink escaping the physical installation:

```sh
bash tests/Integration/core/run.sh php8.3 "$VERIFY_DIR"/core83 /path/to/php83-development-tree
```

The suite uses Pest with 28 parallel processes when the selected external tooling
contains it, otherwise ParaTest with 28 processes. A skipped, incomplete or
risky test fails the run with either runner. The suite checks
both the exact platform-only requirement keys and values. Its child probes still
use only the physically installed production autoloader; test tooling does not
enter the consumer graph.
