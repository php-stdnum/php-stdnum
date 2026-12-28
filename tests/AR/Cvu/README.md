<!-- SPDX-License-Identifier: MIT -->

# Argentina CVU independent expectations

`python3 tests/AR/Cvu/build-expectations.py --check` reproduces the native,
Faker and fourteen-row corpus fixtures without importing PHP or external
libraries. It enumerates full-block congruences rather than using the production
checksum helper. Published CBU arithmetic witnesses and incorrect controls prove
that this calculation discriminates before it constructs any CVU expectation.


- [BCRA current SNP Servicios de Pago](https://www.bcra.gob.ar/archivos/Pdfs/Texord/t-snp-spd.pdf),
  reviewed 12 November 2026, section 2.3: first block `000` + four PSP positions +
  control; second block reserved `0` + twelve customer positions + control.
  Section 2 page 1 is A7533 version 1, effective 30 June 2022; page 2 is A8303
  version 2, effective 20 August 2025. Its controls explicitly refer to CBU.
- [BCRA CIMPRA016](https://www.bcra.gob.ar/archivos/Pdfs/Medios_pago/SNP3016.pdf),
  3 April 1998, section 4 pp23–24, last-modification footer 9 February 2015:
  rightmost-body weights 3,1,7,9 and worked account body `0205134291005`, control 6.
  [A2741](https://www.bcra.gob.ar/archivos/Pdfs/comytexord/a2741.pdf),
  section III 1.3.2 p21, supplies complete illustrative CBU
  `0110138202011100377664`. These qualify the shared arithmetic; they are not
  CVU examples.
- [BCRA CVU page](https://www.bcra.gob.ar/clave-virtual-uniforme-cvu/) names
  the 22-digit identifier. Its diagram shows fields, without a complete numeric
  specimen. No complete CVU specimen was found in the reviewed current rules,
  A7533, A6510 or this information page. The official CIMPRA518 index link
  returned 404; its body is not claimed as reviewed. See
  [ar cvu provenance](../../../docs/reference/ar.md#ar-cvu-provenance) for the bounded sourcing
  and open reality-evidence risk.

All CVU expectations are independently constructed synthetic values, never
collected accounts or presented as official specimens. The populations are 20
control rows, 16 free-field position rows, five boundary rows, 27 incorrect
marker rows and nine incorrect reserved-position rows. Invalid component rows
have recalculated valid controls, so checksums cannot hide missing component
validation. Every possible control is exercised in each block; individual digit
substitutions, swapped controls, significant zeros, widths, Unicode/ASCII
boundaries, safe reasons and full masking are checked separately. All-zero PSP
and customer fields are accepted as mathematical structure, without an invented
allocation restriction. CBU and CVU remain distinct selected identities.

Seventy-two fixed Faker expectations use 16 mulberry32 decimal draws in field
order: four PSP digits and twelve customer digits, followed by the two controls.
They cover 64 ordinary seeds and eight signed/uint32/platform seams and all ten
possible controls. Explicit-seed MT isolation, the single null-seed MT draw,
ignored hostile clocks and typed safe boundaries are separate tests. Neither
Faker-to-validator round trips nor a presumed PSP range provide numeric truth.
The generated domain has `10^16` free-field combinations. No generation or parse
claims assignment, nonassignment, authorization, ownership, account existence,
uniqueness or transaction eligibility. Values can coincide with real accounts;
they are never submitted to any account, registry or payment service.

`verify-faults.py` loads isolated source copies and verifies their autoload paths.
Each applied defect must cause a behavioral assertion to fail. The controller
restores the original bytes and reruns the native and Faker checks.
