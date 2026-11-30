# Independent ISRC expectations

`build-expectations.py` writes the frozen structural inputs and exact mulberry32
outputs without importing production. `--check` refuses any fixture drift.
`node tests/Global/Isrc/verify-independent.mjs .` uses separate JS arithmetic.
There are 228 functional agency tokens from IFPI's October 2026 list (229 rows;
DG occurs twice), all 676 two-letter combinations tested, and 2,010 seed rows:
0–1,999, two designation endpoints and eight signed/extreme/uint32 cases.

The actual 2021 handbook fabricates `AA6Q72000047`; the structure webpage uses
`AA6QZ2000047`. Both illustrate syntax and fail agency membership. Neither is an
issued recording observation. Other vectors are independent local constructions.
No source directory names, territory mappings, protected document or third-party
implementation is bundled. Source decisions and remaining limits are in [International Standard Recording Code](../../../docs/reference/publications-and-products.md#global-isrc-provenance).

The Faker policy is `USAAA20` plus one draw over 00000–99999, with no checksum.
Neither the five-character prefix allocation nor any assignment or rights are
claimed. Structural parser closure cannot establish those facts.
