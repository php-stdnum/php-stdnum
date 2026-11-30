# SEDOL independent expectations

`build-expectations.py` uses the explicit LSEG character table and enumerates the
ten complete seven-character congruences to select a control. It imports no PHP
or stdnum implementation and contains no licensed database extract.

Source: LSEG Service & Technical Guide v8.9, October 2026, sections 9.1–9.5
(pages 16–19), downloaded from the issuer on 2026-11-12. The issuer's public
documentation index links this edition. Its positive and negative arithmetic
illustrations are independent witnesses for the builder. The prior v8.8 wording
omitted control 9 from the total for B1F3M59; v8.9 explicitly corrects the total
to 170 and also explains B1H54P6 versus B1H54P7.

The bounded population covers 176 modern position/character rows, every decimal
control, thirteen numeric historical shapes and four modern boundaries. Legacy
synthetic shapes do not assert historic assignment, and acceptance of their
leading digits makes no allocation inference. Seventy-two independent Mulberry32
seed rows qualify modern synthetic generation, separate from validator acceptance.
Published examples are arithmetic illustrations, not active-status evidence.

Regenerate with `python3 tests/Global/Sedol/build-expectations.py`; verify the
committed bytes with the same command plus `--check`. Run the native, Faker and
corpus tests with Pest in parallel. Neither generation nor local validation grants assignment,
uniqueness, unallocated status or licensing authorization.
