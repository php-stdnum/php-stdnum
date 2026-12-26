# Slovenian matična tests

The fixed synthetic vectors were calculated from the competent decree before
the PHP implementation. For `00000d`, the body sum is `2d`; `123455` has sum 75
(remainder 9/control 2), `123456` sum 77 (excluded remainder 0), and `999999` sum 243
(remainder 1/control 0). Control mutations independently distinguish all usable
residues. No real personal identifier is present.

The January 2026 AJPES developer manual publishes the FRUCTAL d.o.o. entity and
three unit specimens. Their complete ten-position identities remain distinct.
The minimal Reality corpus retains only these corporate identity facts and
attribution. Its builder reads a fixed documentation PDF without a registry
request; guards reject omissions of the document identity, date or values.
See [si maticna provenance](../../../docs/reference/si.md#si-maticna-provenance) for source versions,
the 2025 transition, seven-digit shorthand and alpha-unit limitations.

```sh
php vendor/bin/pest tests/SI/Maticna --parallel
python3 tests/SI/Maticna/reference-seeds.py
python3 tests/SI/Maticna/build-issued.py --self-test --out=/data/new-si-observation.json
python3 tests/SI/Maticna/verify-faults.py --out=/data/new-si-faults --php="$(command -v php8.4)"
```

Choose fresh paths on the data filesystem. Source observations have acquisition
timestamps and are never silently overwritten. The seed reference is independent
Python arithmetic with no production import; seed 42 rejects its first six-digit
body and therefore consumes twelve local draws. Faker tests use a modest 48-seed
sample, direct weighted congruences, exact anchors, clock ignorance and existing
global-RNG contracts. They do not use successful parsing as their formation proof.

The fault controller copies the source and checks Composer metadata and loaded
paths. Each applied defect must cause a behavioral assertion failure, and the
suite must pass after the original bytes are restored.
It covers the first weight, both exceptional remainders, masking, retained unit
identity and the Faker entity suffix. Two raw helper contracts additionally
require textual/null controls and complete ten-position entity construction
before parsing can normalize an incomplete value. The controller uses a disposable directory.
