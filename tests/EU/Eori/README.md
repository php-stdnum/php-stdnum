# EORI independent fixtures

`source-vectors.json` distinguishes four fully acquired official illustrations
(the EC's Polish example and Czech TIR example, HMRC's GB example and Finnish Customs' hyphenated FI example) from five explicitly
constructed structural examples. The XI example follows HMRC's prefix rule;
it is not labelled an independently published XI specimen. Romanian foreign/TIR
examples follow Article 12 of the 2023 technical norms; no validity of an embedded
CNP, CUI, foreign identifier or TIR authorization is asserted.

`build-expectations.py` builds 8,942 envelope/prefix/width rows and 2,009 independent
mulberry32 seed outputs, using twelve decimal draws for ordinary GB/XI bodies. EU rows cover every ASCII graphic at widths 1,15,16; UK rows separately reject nondigits.
It imports no package implementation. Generation targets the sourced twelve-digit
subset; the validator's conservative extended numeric envelope is separate.
`verify-independent.mjs` reads the fixtures with an independent `Math.imul` and
`BigInt` implementation to check the expected rows. `verify-runtime.php` compares
the PHP implementation against the independent expectations and records
the source file/hash that executed. No generated value is looked up.

```sh
python3 tests/EU/Eori/build-expectations.py --check
node tests/EU/Eori/verify-independent.mjs
php tests/EU/Eori/verify-runtime.php
python3 tests/EU/Eori/verify-fixture-faults.py
```

The six fixture controls apply defects in temporary copies, read back each change,
require its specific assertion failure and verify that the restored fixtures pass.
They cover space-containing source specimens, changed canonical values/reasons, seed
values and truncated populations. The tests retain independent native values, seeded outputs and width boundaries.
The current-law and source qualifications live in [EORI envelope and qualified UK construction](../../../docs/reference/eu.md#eu-eori-provenance) and `docs/reference/national-examples.md#eori`.
