# Independent ISNI expectations

ISO 27729:2024, edition 2, Section 4 and complete public-preview Annex A source
sixteen ASCII characters, the final MOD 11-2 control and four groups of four.
The Annex A arithmetic illustration is `1422458635730476`: body sum 314,
control 6, complete sum 320, remainder 1 modulo 11. It is an illustration,
not evidence of assignment to a public identity. No protected PDF is bundled.

Exhaustive
weighted completion over eleven controls and a separate bounded recurrence
must agree before fixtures are written. The fixture includes all eleven controls
and body residuals, 150 positional vectors, sixteen zero/width boundaries and
2,008 independent mulberry32 seed rows, including seeds 0 through 1,999. The
Faker samples fifteen decimal positions using fifteen finite local draws, then
appends a control. It promises no reserved, unissued, unique or fictional identity.

`verify-independent.mjs` separately derives weights as powers of two using
BigInt, computes an iterative control and uses Math.imul for the seeded stream.
It checks 10,000 arithmetic bodies and every frozen seed. None of these builders
imports the production validator, checksum helper, Faker or an external library.

```sh
python3 tests/Global/Isni/build-expectations.py --check
node tests/Global/Isni/verify-independent.mjs
python3 tests/Oracle/build-global-isni.py --check
vendor/bin/pest tests/Global/Isni --parallel
```

The source-adjudicated Oracle fixture contains 360 expected observations, with
no external-library execution or assignment claim. The original 128-byte bound,
exact grouping/marker, final lowercase-x tolerance, interior-X refusal, Unicode,
zero preservation, typed errors, actual TypeError traces, selected HTTP masks,
public-identity kind and explicit ORCID separation are verified. Numeric overlap
with ORCID confers no ISNI assignment; URI and hyphenated ORCID input is refused.

The Composer-free native and runtime probes use their selected source tree's
complete registry. They check all 360 observations and 2,008 expected outputs,
exact local/global RNG effects, ignored hostile clocks, safe native/helper traces
and the source/quality metadata. Explicit endpoint rows within the required
population include seed 10 → `5968442009913340` and seed 39 → `075086029797852X`.

```sh
php tests/Global/Isni/verify-native.php
php tests/Global/Isni/verify-runtime.php
python3 tests/Global/Isni/verify-faults.py --source "$PWD" \
  --out /external/new-isni-fault-run --php "$(command -v php8.3)" \
  --php "$(command -v php8.4)" --php "$(command -v php8.5)"
python3 tests/Global/Isni/verify-fixture-faults.py \
  --out /external/new-isni-fixture-controls.json
```

Physical faults change private copies, verify applied bytes/modes, require
behavioral assertion failures or strict malformed-data rejection, restore exact
bytes/modes and repeat full positive populations. Syntax/bootstrap errors and
incomplete children receive no behavioral credit. No actual person metadata,
identity directory, bulk registry corpus or generated authority query is used.
