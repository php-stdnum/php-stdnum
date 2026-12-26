# Finnish Business ID expectations

The independent reference builder imports neither PHP nor python-stdnum/stdnum-js. Its weights are powers
of two modulo 11 read right to left from Vero §1.1 and Decree 288/2001 §3; it
enumerates decimal controls rather than calling the validator's control helper.
The PHP reference uses repeated doubling and the final complete-code equation.

`native.generated.json` has 19 body/remainder cases: every residue 0..10,
single-position weight probes, significant zeros and both endpoints. The 195-row
Oracle corpus includes all ten candidate controls and the PRH 1234567-1 specimen.
YTJ's 1234567-8 is a format illustration and fails the published control equation;
it is a recorded negative, not a licence to bypass the checksum.

`faker.generated.json` has 134 independently computed seed expectations:
0..127, signed/uint32 boundaries and both PHP 64-bit extremes. The public Faker
contract uses two local draws: prefix 0..999999 padded to 6, then selection from the
ordered usable final-body 0..9 candidates. The seed 42 expectation is 60110340.
Tests also check control construction independently of parser acceptance,
normalised seeds, global MT effects, null seeds and ignored hostile clocks.

The direct checksum tests qualify its seven-ASCII-digit body precondition,
all nineteen independent body/control cases, every shorter width, overlong
boundaries and invalid characters at each position. Misuse is refused before
weighted calculation. Unexpected exceptions on required successes become
explicit assertion failures; warnings, errors and timeouts receive no mutation
credit, and no warning handler or suppression is installed.

Rebuild or check the committed synthetic expectations:

```sh
python3 tests/FI/Ytunnus/build-expectations.py
python3 tests/FI/Ytunnus/build-expectations.py --check
php8.4 vendor/bin/pest tests/FI/Ytunnus --parallel
```

The separate Reality corpus contains only Vero's own government-body ID,
explicitly named on its official page. Its leading zero is issued evidence,
distinct from synthetic unit values. The minimal capture is reproducible:

```sh
python3 tests/FI/Ytunnus/build-issued.py --fetch --out=/data/fi-ytunnus-issued.json
```

This reads one public authority page without sending any identifier. It stores
only the agency name/ID, source version and retrieval context. One positive is
bounded reality evidence; historical/all-issued coverage remains an open risk.
No external-library execution or semantic parity is claimed by these fixtures.

Sources and limitations: [fi ytunnus provenance](../../../docs/reference/fi.md#fi-ytunnus-provenance).
