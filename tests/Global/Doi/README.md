# DOI source vectors and Unicode reference

`build-expectations.py` builds 53 positive canonical/URI rows (six minimal
primary illustrations plus 47 independently constructed grammar cases) and
2,008 independent integer-mulberry32 seed rows. It imports no production code,
competitor code or tests. Negatives in NativeTest are source-category/grammar
failures or explicitly selected representation/safety boundaries.

`build-unicode-expectations.py` parses Unicode 17's official extracted
DerivedGeneralCategory file, expanding numeric category ranges into one bit per
code point. Production instead parses UnicodeData's First/Last records. These
are different published formats and independent parsers. Expected complete
population: 1,114,112 points, 159,629 Graphic, 6,154 category-boundary samples.

```sh
python3 tests/Global/Doi/build-expectations.py --check
python3 tests/Global/Doi/build-unicode-expectations.py --check
python3 tests/Global/Doi/build-graphic-table.py --download --check
php tests/Global/Doi/verify-independent.php
python3 tests/Oracle/build-global-doi.py --check
vendor/bin/pest tests/Global/Doi --parallel
```

The Unicode builders accept an explicit source file (`--source` for the reference,
`--unicode-data` for production) so the pinned, digest-checked
inputs can be replayed offline. Native/Faker tests use committed fixtures only.
The standalone verifier checks every Unicode code point, exact URI expectations,
all independent seeds/words and draw counts. Neither unit nor reference checks
resolve any DOI or assert existence, assignment, prefix authorization, persistence
or ownership. Faker→validator closure is supplemental to independent vectors.

Source editions, quoted identifier identity, rule grades, encoding examples,
interpretation gaps and length/representation limits are in
[global doi provenance](../../../docs/reference/publications-and-products.md#global-doi-provenance).
