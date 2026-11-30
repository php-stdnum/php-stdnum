<!-- SPDX-License-Identifier: MIT -->

# OGM/VCS independent expectations

`build-expectations.py` imports no
stdnum or PHP implementation: Python arbitrary integers compute the Febelfin
control independently, and a separately written mulberry32 function supplies
208 seed expectations. `--check` verifies exact fixture regeneration.

The source is Febelfin AOS1 version 1.2, Final, 27 July 2017, pages 1–3; the
published positive is `010806817183` / `+++010/8068/17183+++`. Full source
identity and limitations are in [be ogm vcs provenance](../../../docs/reference/be.md#be-ogm-vcs-provenance).
The website's `+++123/1234/12345+++` is a layout illustration with a wrong
control and is tested as such.

Fixtures contain all 97 modulo outcomes; native tests try every control pair
`00..99` on those bodies. There are also 100 positional cases (ten body
positions times ten digits), nine explicit endpoints/examples and 208 seed
cases (0..199, signed/uint32 seams and 64-bit extremes). The Faker cases
observe all ten digits at every body position; this is sample coverage, not
an exhaustive Faker population. Ten draw order, global MT, hostile clock,
typed argument and redaction contracts have direct tests.

The later 122-row ordinary-suite corpus derives from these independent source
expectations. No published personal data or real invoice/payment records are
included. Exact local syntax/control acceptance
does not establish allocation or payment status.
