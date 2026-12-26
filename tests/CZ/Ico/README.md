# Independent Czech IČO expectations

The source identity and historical acceptance decision are recorded in
[cz ico provenance](../../../docs/reference/cz.md#cz-ico-provenance). `47117061` is the official
ROS worked example; `00025593` is the institutional IČO printed on that
publication's ČSÚ cover. Other native strings are synthetic constructions,
including deliberately nonconforming controls. No synthetic historical example
is claimed to have been assigned.

`build-expectations.py` imports no PHP implementation or comparison oracle.
It independently enumerates controls through modular congruences, covers all 11
remainders and every body position, and computes 38 bounded seeded outputs using
unsigned 32-bit arithmetic. The runtime `TestVectors::hasControl` uses a separate
full-code equation. A Faker returning a parser-accepted shape with the wrong
ordinary control still fails these tests.

Run `python3 tests/CZ/Ico/build-expectations.py --check` and
`php vendor/bin/pest tests/CZ/Ico --parallel` from the repository.
Fixtures are frozen source-first data. The parser is intentionally broader than
ordinary checksum generation because the authority documents historical
nonconforming IČOs without a value-based discriminator.

One minimal historical institutional fact is replayed through the existing
Reality harness in `tests/Reality/corpora/cz-ico-issued.json`. Reproduce a fresh
observation with `python3 tests/CZ/Ico/build-issued.py --out FRESH_CORPUS`
(or pass `--pdf` for an already obtained official publication). It never queries
an identifier. The worked 47117061 stays an illustration, not an issued claim.

Run `python3 tests/CZ/Ico/verify-faults.py --out DISPOSABLE_DIRECTORY --php PHP`
for ten focused source controls. It copies mutable sources, verifies their
autoload paths and uses the installed dependencies read-only. Each defect must
fail a behavioral assertion, and the tests must pass after restoring the source.
