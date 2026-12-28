# Central European company number fixtures

The pinned dev-only comparison and fixture export are reproducible without a
registry lookup:

```sh
python3 tests/CentralEuropeanCompanyIdentifiers/compare-oracles.py --source=HEAD_TREE --out=ORACLE_OUTPUT --cache=EXTERNAL_CACHE --download --php=php8.4
python3 tests/CentralEuropeanCompanyIdentifiers/export-oracle-fixtures.py --observations=ORACLE_OUTPUT/result.json --check
```

The export consumes actual measured external observations. It requires that
explicit input rather than running in the ordinary offline builder set. Its
native verdict/reason expectations are frozen source-first contracts; external
labels annotate the comparison and cannot choose the PHP answer. Python 2.2 has
no `cz.ico`; JS 1.16.0 has no `si.maticna`. Python already accepts 7/10-position
Slovenian codes but canonicalizes entity 000 to 7, unlike PHP's ten positions.
