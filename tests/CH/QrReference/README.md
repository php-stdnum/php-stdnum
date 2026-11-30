<!-- SPDX-License-Identifier: MIT -->

# Swiss QR Reference expectations

`build-expectations.py` imports no PHP
or stdnum code. Its full transition matrix comes from visual inspection of the
exact SIX IG QR-bill v2.3 Annex B Figure 21, p61, and v2.4 Annex B Figure 21, p60.
The builder follows that two-dimensional matrix and its final check column,
independently of the compact transition implementation. `--check` verifies exact
reproducibility of all three committed fixtures.

Published positive instructional specimens, from both editions:

| Value | Location |
|---|---|
| `000008207791225857421286694` | Annex A example 1, table 17 |
| `210000000003139471430009017` | Annex A example 2; Annex B v2.3 p62/v2.4 p61 |

The native tests exercise 100 matrix transitions, ten control outcomes and each
of their nine alternate controls, 26 positions × nine nonzero single digits,
nonzero domain endpoints, all-zero rejection, strict grouping, ASCII characters,
widths and original-input bounds. The 365-row Oracle fixture contains independently
adjudicated observations, not an assertion of complete Python `ch.esr` parity.
Short historical ESR representations remain outside the qualified QR domain.

The 264 independently reproduced mulberry32 expectations cover seeds 0..255,
signed/uint32 seams and 64-bit extremes. They test exactly 26 decimal draws,
all ten control outcomes and all ten first digits. All-zero body fallback changes
the final body digit to 1 without another draw. Explicit seeds preserve global MT;
null seeds draw once globally and hostile clocks remain uninspected.

These are finite, synthetic test populations without issuance or uniqueness claims. Sources and
contextual QR-IBAN/CHF limits are in
[ch qr reference provenance](../../../docs/reference/ch.md#ch-qr-reference-provenance).
