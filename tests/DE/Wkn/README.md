<!-- SPDX-License-Identifier: MIT -->

# Independent WKN fixtures

Rules come from WM Datenservice's July 2012
[formation document](https://www.wmdatenservice.com/wp-content/uploads/2022/10/Vergaberegeln_WKN.pdf),
corroborated by its current
[custom request page](https://www.wmdatenservice.com/de/wkn-isin/wunsch-wkn/).
The seven public examples are attributed in [German Wertpapierkennnummer](../../../docs/reference/de.md#de-wkn-provenance). All other inputs are
independent lexical constructions, with no assigned-instrument claim.

```sh
python3 tests/DE/Wkn/build-expectations.py --check
vendor/bin/pest tests/DE/Wkn --parallel
python3 tests/DE/Wkn/verify-faults.py --source . --out "$work_dir"/wkn-controls --php "$(command -v php8.3)" --php "$(command -v php8.4)" --php "$(command -v php8.5)"
```

The builder has no dependency on production PHP or another identifier library.
It covers 204 allowed character/position combinations, 12 numeric legacy
boundaries, six explicit broad-acceptance values and 72 independently calculated
portable RNG expectations. Native tests also exercise excluded characters,
widths, input bounds, masking, exact strings and safe actual type-error traces.
Faker tests verify exact values, source-qualified digit-led shape, seed
equivalence, global-MT draw counts and ignored clocks. There is no checksum.
Allocation conditions beyond lexical structure are documented exposure, and
all-letter acceptance never denotes assignment eligibility.

The source-only observer reuses these fixtures for six focused physical faults:
excluded-letter admission, historical-zero rejection, mask disclosure, extra
local/global RNG draws and clock-dependent output. Each applied body is read
back and syntax checked, then an actual assertion fails and exact restoration
passes. These controls qualify the observer; they supply no native MSI credit.
