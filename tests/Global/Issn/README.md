# Independent ISSN expectations

`build-expectations.py` imports no production code. It freezes five competent
ISSN illustrations, all eleven controls, 28 positional vectors, zero/leading-9
boundaries, 80 explicit 977 conversions and 2,008 exact seven-draw mulberry32
seeds. Python uses arbitrary-precision products and explicit uint32 masks. PHP
checks complete eight-character running sums independently of body completion.
Constructed numbers establish no actual allocation, title or publication status.

```sh
python3 tests/Global/Issn/build-expectations.py --check
python3 tests/Oracle/build-global-issn.py --check
vendor/bin/pest tests/Global/Issn --parallel
```

The ISSN Centre identification page publishes `0317-8471` and `1050-124X`.
The Manual December 2024 edition, both the May 2025 compilation and the current
November 2026 compilation, publishes `1092-003X`, `21623546` and `15487180`.
These are structural illustrations, not current issued/activity observations.
The exact GS1 article's `0174736X` fails ISSN MOD11 (sum 118 requires 3), while
its `9770174736005` commercial representation independently passes GS1 MOD10.
The corrected ISSN is an arithmetic construction, never a corrected source quote.

No public ISSN registry export is redistributed. Released Portal data is
available under CC BY-NC-SA. Complete data has separate subscriber terms. The
library performs no runtime registry lookup. Published specimens give bounded
examples of the rules. Historical coverage, current assignment and activity
remain unverified.
[International Standard Serial Number (ISSN)](../../../docs/reference/publications-and-products.md#global-issn-provenance) records the source versions, controls, conservative Faker domain,
ISSN-L/H boundaries and allocation limitations.
