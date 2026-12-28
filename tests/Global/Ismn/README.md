# Independent ISMN expectations

The native vectors and 2,008 exact Faker outputs come from independent calculations. `build-expectations.py` imports no PHP or third-party validator:
it uses separate body arithmetic and integer mulberry32. `verify-independent.mjs`
reads the generated files with whole-code sums, enumerated controls and JavaScript
Math.imul/BigInt arithmetic. These are structural tests, not issuance checks.

Five illustrations come from the International ISMN Agency and the Library of
Congress. The old `M-345-24680-5` grouping conflicts with the same historical
manual's registrant ranges; the current manual correctly prints
`979-0-3452-4680-5`. The digits and control agree. Tests reject the inconsistent
grouping while accepting the compact and correctly grouped forms. See [One International Standard Music Number, two representations](../../../docs/reference/publications-and-products.md#global-ismn-provenance).

`observed-publications.json` separately retains two minimal first-party Henle
publication observations. Its offline builder requires the actual acquired HTML
and retrieval receipts; no score, image, catalogue prose or full directory is
bundled. These two observations do not prove exhaustive issued coverage.

```sh
python3 tests/Global/Ismn/build-expectations.py --check
node tests/Global/Ismn/verify-independent.mjs .
php tests/Global/Ismn/verify-runtime.php .
python3 tests/Global/Ismn/verify-runtime-fault.py --package /path/to/disposable/package --php /path/to/php --out /path/to/evidence
python3 tests/Oracle/build-global-ismn.py --check
python3 tests/Global/Ismn/verify-normalization.py --package . --php /path/to/php --out /path/to/evidence.json
python3 tests/Global/Ismn/build-observed-publications.py --sources /path/to/acquired/sources --check
python3 tests/Global/Ismn/verify-source-fixture-faults.py --sources /path/to/acquired/sources --out /path/to/evidence
```

To refresh the publisher observations, save the two product pages linked in
`observed-publications.json` as `henle-hn9800.html` and `henle-hn971.html`.
In the same directory, create `receipts.json` with a JSON array containing
one object per download. Set `file` to its saved filename, `url` to the product
URL, and `retrieved_utc` to its actual ISO 8601 UTC retrieval time. Run
`build-observed-publications.py --sources DIRECTORY` and review the new observations.
Use `--check` to replay the same captures and metadata against the saved fixture.

The source fixture is adjudicated from the specifications and independently
constructed values. No external-library oracle execution is claimed. Historical
and modern representations belong to one identifier; the explicit GTIN13 view
has identical digits but remains a distinct object type. Fixed first body digit 3
is a Faker sampling policy, not a reserved or unassigned range.
