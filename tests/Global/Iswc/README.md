# Independent ISWC expectations

The numeric fixtures distinguish the exact ISO/RA structural illustration
`T0345246801` from independently constructed control, position, width and domain
vectors. No generated value is represented as issued, unissued or reserved.
The three separately attributed first-party work observations are in
`observed-works.json`, never mixed into these synthetic numeric vectors.

`build-expectations.py` uses exact integer mulberry32 arithmetic, one inclusive
positive work-number draw, nine-position decimal padding and a brute-force final
control selected by divisibility. The PHP tests use complete aggregate sums;
`verify-independent.mjs` uses separate JavaScript Math.imul/BigInt operations.
None imports the production Iswc validator, helper or Faker.

```sh
python3 tests/Global/Iswc/build-expectations.py --check
node tests/Global/Iswc/verify-independent.mjs
vendor/bin/pest tests/Global/Iswc --parallel
```

Native expectations cover canonical and the two qualified grouped input shapes,
literal uppercase `ISWC `, ASCII lowercase prefix tolerance, 128-byte
bound, positive nine-digit domain, all ten controls, every weighted position,
zero preservation, typed failures, safe traces and exact output formats.
Faker expectations freeze seeds 0–1999 plus signed/uint32/extreme seeds, one local
draw, explicit/null global MT effects, ignored clocks and structural-only quality.
The exact equation's source grade is CORROBORATED; the ISO preview's structure and
positive domain are SOURCED. Quality dimensions do not promote those grades.

Two deterministic seed vectors cover the inclusive work-number boundaries.
Seed 2463401483 produces `T0000000010` and seed 3543772583 produces
`T9999999994`. Python and JavaScript compute the anchors independently.
`python3 tests/Global/Iswc/build-endpoints.py --check` reproduces these expectations.

The Composer-free runtime and native probes replay 2,010 frozen seeds and
246 source-adjudicated vectors. Their fault runner requires
behavioral assertion failures and complete restoration, rejecting bootstrap errors:

```sh
php tests/Global/Iswc/verify-runtime.php
php tests/Global/Iswc/verify-native.php
python3 tests/Global/Iswc/verify-faults.py --source "$PWD" \
  --out /external/new-iswc-fault-run --php "$(command -v php8.3)" \
  --php "$(command -v php8.4)" --php "$(command -v php8.5)"
```

The source-observation builder reads three work codes from the first-party
composition catalogue linked in `observed-works.json`. To refresh them, save
the catalogue HTML as `publisher-work-table.html`. In the same directory
create `publisher-receipt.json` with the source `url`, actual ISO 8601 UTC
`retrieved_utc`, SHA-256 digest `sha256`, and integer byte length `bytes` of
that file. Run `build-observed-works.py --sources DIRECTORY` and review the
new observations. Use `--check` to replay the same captures and metadata.

```sh
python3 tests/Global/Iswc/build-observed-works.py --sources "$SOURCE_DIR"/sources --check
python3 tests/Oracle/build-global-iswc.py --check
python3 tests/Global/Iswc/verify-fixture-faults.py --sources "$SOURCE_DIR"/sources \
  --evidence-out /external/iswc-fixture-faults.json
```

The optional dev witness is the actual official PyPI Django Music Publisher
26.9.1 release, acquired outside Git and imported by an external Python virtualenv
containing Django. No external implementation is included here. This command
checks complete populations and a physical checksum fault before clean agreement:

```sh
/external/venv/bin/python tests/Global/Iswc/verify-external-oracle.py \
  --oracle-root /external/django_music_publisher-26.9.1 --physical-fault \
  --evidence-out /external/iswc-oracle-results.json
```

The witness's arithmetic-correct zero body is a documented domain difference;
the native positive boundary follows ISO. Python-stdnum 2.2 has no ISWC module.
No independent ancestry between the technical author and oracle is asserted.

The current usage webpage's illustrative `T-345246800-1` disagrees with weighted
arithmetic: prefix-inclusive sum 147 requires control 3. Its hyphen-only component
shape is qualified; its control is not ratified. `T3452468003` is an independent
construction, never a claim that a corrected illustrative code was allocated.
