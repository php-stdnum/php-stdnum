# Argentina CBU independent expectations

`python3 tests/AR/Cbu/build-expectations.py --check` reproduces the native,
Faker and ten-row corpus fixtures without importing PHP or external libraries.
The builder enumerates candidate controls against full-block grouped numeric
congruences. It verifies the published complete example, the separate worked
account block, and incorrect controls before producing expectations. 

- [BCRA A2741](https://www.bcra.gob.ar/archivos/Pdfs/comytexord/a2741.pdf),
  27 July 1998, section III 1.3.2, printed p21: illustrative CBU
  `01101382` + `02011100377664`. This is a published example, not customer data.
- [BCRA CIMPRA016](https://www.bcra.gob.ar/archivos/Pdfs/Medios_pago/SNP3016.pdf),
  3 April 1998, last-modification footer 9 February 2015, section 4, pp23–24:
  explicit rightmost-body weights 3,1,7,9 and worked body `0205134291005`
  with sum 134 and control 6.
- [Current consolidated services rules](https://www.bcra.gob.ar/archivos/Pdfs/Texord/t-snp-spd.pdf),
  served on 12 November 2026 with cover date 18 August 2025, last incorporated
  A8303; section 1 version 2 effective 20 August 2025: current CBU widths and
  two independent controls. Section 2.3.1.1 designates 000 as the virtual-key
  marker; CBU exclusion is the identity-separation inference documented in
  [ar cbu provenance](../../../docs/reference/ar.md#ar-cbu-provenance).

Synthetic expectations contain 20 control rows, 20 body-position rows, five
leading-zero/field-boundary rows, three virtual-marker constructions and 72
independent seeded Faker strings. Institution 001..999, branch 0000..9999 and
all 13 account digits describe the broad mathematical generation domain;
they make no assignment, nonassignment, uniqueness, ownership, existence or
payment-eligibility claim. The 000 marker is excluded even when both controls
are correct; this does not implement CVU or validate its PSP/reserved fields.
No public account-existence oracle is used. The official illustrative specimen
is the rejecting-rule witness, with the broader issued-population risk recorded
in the source reference. Native code deliberately accepts only the 22-digit raw
envelope; Raw/Masked presentation imposes no invented display convention.

The fixed Faker expectations use 18 mulberry32 draws: one institution 1..999,
four branch digits and 13 account digits, followed by independent block controls.
They cover 64 ordinary seeds plus eight signed/uint32/platform seams and all
ten control values in each block. Explicit-seed global RNG isolation,
one-draw null seed behavior, ignored/hostile clocks and safe typed boundaries
are checked separately. No Faker-to-validator round trip substitutes for the
numeric expectations.
