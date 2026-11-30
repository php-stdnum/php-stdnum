<!-- SPDX-License-Identifier: MIT -->

# ABA routing-number expectations

`build-expectations.py` imports only Python standard-library modules.
It enumerates the unique decimal control satisfying a grouped positional equation;
it never calls PHP, php-stdnum or an external implementation.

Rebuild with `python3 tests/US/Rtn/build-expectations.py`; append `--check` for drift.
The corpus covers all 100 prefixes against three serial patterns, every check digit,
six serial positions, significant zeros and 2,008 independent mulberry32 seed cases.
The existing 2,000-seed convention is retained without another population increase.
`verify-standalone.php <tree> native|runtime` loads that tree's own source without
Composer and compares it to these independent fixtures.

The fixture's 11 published examples come from:

- [First Citizens NACHA specifications](https://www.firstcitizens.com/content/dam/firstcitizens/pdfs/commercial/commercial-advantage/nacha-file-specs.pdf),
  revision February 2024, printed p14/physical PDF p15: data `07640125`, weighted
  total 109 and check digit 1. This is a worked arithmetic example, not an assertion
  that the bank currently owns or uses that routing number.
- [Federal Reserve Regulation CC Appendix A](https://www.federalreserve.gov/frrs/regulations/appendix-a-routing-number-guide-to-next-day-availability-checks-and-local-checks.htm),
  government and Federal Reserve examples `000000505`, `000000518`, `000001193`,
  `000008002`, `011000015`, `125000011`.
- [Federal Reserve Check Services key](https://www.frbservices.org/resources/service-fees/check-key-check-routing-numbers/),
  the four explicitly printed 80-series specimens `800000080`, `800000035`,
  `800000019`, `800000051`.

Formation sources were retrieved on 12 November 2026:

- [ABA policy](https://www.aba.com/news-research/analysis-guides/routing-number-policy-procedures)
  and the [registrar's current PDF](https://risk.lexisnexis.com/-/media/files/financial%20services/articles/routing%20number%20policy_2026.pdf).
  The PDF's footer says **Revised 09/25**, despite its filename. Section IV names
  the identifier explicitly; [US ABA Routing Transit Number](../../../docs/reference/us.md#us-rtn-provenance) retains its identifying sentence. It gives
  the 4+4+1 fields and accepted prefix
  series; Sections II.B/C separate ETIs and travelers' checks from regular-bank
  transaction uses. The [older PDF](https://risk.lexisnexis.com/-/media/files/financial%20services/articles/lnrs-routing_number_policy-v2.pdf)
  says Revised 9/20; its Section IV domains match. The 2025 update changes transfer
  administration, without changing these numerical rules. The live ABA page could
  return HTTP 403; the registrar PDF is the inspected current-policy authority.
- [Federal Reserve Bank of Chicago circular 2629](https://fraser.stlouisfed.org/files/docs/historical/frbchi/circ/frbchi_circ_19771019_c2629.pdf),
  19 October 1977, p1; [New York circular 8203](https://fraser.stlouisfed.org/title/federal-reserve-bank-new-york-circulars-466/8203-addition-check-digit-routing-number-field-checks-496539/fulltext),
  same date: the last routing digit uses MOD10 with repeating weights 3,7,1.
  First Citizens supplies the current exact orientation and worked example.
- [Python-stdnum 2.2 documentation](https://arthurdejong.org/python-stdnum/doc/2.2/stdnum.us.rtn)
  is a separate comparison target only. Actual execution over all 351 fixture rows
  agrees on 161 verdicts; it accepts 186 reserved-prefix strings, three outer-space/
  newline forms and one fullwidth-digit form that this strict ASCII API refuses.
  `compare-python.py --oracle-path <external-2.2-tree> --out <evidence.json>`
  reproduces this comparison and refuses unexplained differences; optional
  `--snapshot-entry <entry.json>` rebuilds the committed snapshot's `us-rtn` entry
  (345 distinct inputs from the 351 executed rows). The package's
  pinned distribution SHA256 is
  `e95fcfa858a703d4a40130cb3eaac133c60d8808a7f3c98efeedac968c2479b9`;
  the executed `stdnum/us/rtn.py` SHA256 is
  `43b3571ea22e17200098d893cab9040ae5e6b28478a937338a91f017fb8079b7`.
  No LGPL code or generated PHP-derived expectations are used here.

The API preserves historical 21–32 series, whose new assignment stopped in 1985.
Obsolete 90–91 non-par numbers, fractional forms and pre-July-1978 eight-digit check
forms are outside its declared nine-digit/current-prefix scope. A series label
describes the prefix; it establishes neither the present holder nor bank status.
No restriction is invented for the four-digit routing-symbol tail, institution
identifier, all-zero data, assignment count, geography or retirement state.

The [Federal Reserve directory](https://www.frbservices.org/resources/routing-number-directory/)
redirects to its E-Payments directory. Its own description separates FedACH/Fedwire
data and daily updates. Individual directory links presented an agreement limiting
reuse; no agreement was accepted and no directory dataset was harvested. Published
authority specimens supply a bounded reality check, not a census or a proof that
no issued number could ever be rejected. ETI-wide and historical-population coverage
remain unmeasured. No generated number was submitted to any service.

Faker draws a regular prefix 01–12, then a six-digit serial, then computes its
control. Only synthetic shape/arithmetic are promised. Assignment, nonassignment,
uniqueness, bank identity and ACH/Fedwire/transaction eligibility are unqualified.
