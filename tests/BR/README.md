# Brazilian CPF and CNPJ fixtures

The pinned dev-only comparison and fixture export need no registry lookup:

```sh
python3 tests/BR/compare-oracles.py --source=HEAD_TREE --out=ORACLE_OUTPUT --cache=EXTERNAL_CACHE --download --php=php8.4 --export-fixtures
python3 tests/BR/export-oracle-fixtures.py --observations=ORACLE_OUTPUT/result.json --check
```

The source-first expectations cover 43 CPF and 147 CNPJ rows, including all 121
CNPJ remainder pairs. External labels annotate the comparison and cannot choose
PHP's expected answer. Python 2.2 and stdnum-js 1.16.0 both already accept the
uppercase alphanumeric CNPJ specimens. Observed differences concern broader
case/separator/Unicode normalization, CPF repeated sequences, JS's all-zero CNPJ
acceptance and its rejection of the complete six-ASCII-whitespace envelope.
PARTIAL mapping means identifier identity only, without semantic parity.

The ordinary offline reality replay also retains RFB's expressly published first
alphanumeric CNPJ. Its reproducible acquisition reads the announcement, with
source identity/specimen/date failure controls, without a registration request:

```sh
python3 tests/BR/Cnpj/build-issued.py --fetch --self-test --out=FRESH_CORPUS_JSON
```

Only the minimal company identifier fact and attribution are retained. CPF has
no real-person corpus or status lookup; its source reference records the personal
reality-test risk and the corroborated repeated-digit exclusion.
