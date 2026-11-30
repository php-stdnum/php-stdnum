# Independent IMEI and IMEISV expectations

`build-expectations.py` freezes the ETSI TS 23.003 V19.8.0 normative Annex B.3 example (printed pages 154–155), ten controls, 126 single-position bodies, ten significant-zero boundaries, and 2,008 exact 14-draw mulberry32 seeds. It also builds the sibling IMEISV fixtures. It imports no validator, Faker or competitor code. The PHP tests check the complete Luhn residue through a substitution table, independently of Python's decimal product splitting.

```sh
python3 tests/Global/Imei/build-expectations.py --self-test --check
node tests/Global/Imei/verify-independent.mjs
python3 tests/Oracle/build-global-imei.py --self-test --check
vendor/bin/pest tests/Global/Imei --parallel
vendor/bin/pest tests/Global/Imeisv --parallel
```

The Node verifier checks the fixtures independently. Builder self-tests reject five kinds of fixture corruption and accept the restored data. Native and Faker tests run the PHP implementation against those fixtures. The oracle corpus reader checks four kinds of source mismatch. Neither a checksum nor synthetic generation establishes allocation, device existence, nonassignment or authenticity.

[global imei provenance](../../../docs/reference/international.md#global-imei-provenance) records sources, versions, exact PDF digests, historical TAC/FAC, network zero-spare boundaries and privacy. No real-device dataset, registry download or lookup is used.
