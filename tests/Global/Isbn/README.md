# Independent ISBN expectations

`build-expectations.py` imports no production code. Its ISBN10 expectation uses
ascending body weights 1..9 modulo 11, independently of production's descending
body 10..2 complement. ISBN13 uses separate odd/even sums. Whole-code and running
sums in the PHP tests check the results independently. The Python mulberry32
implementation uses unbounded integer products followed by explicit uint32 masks.

```sh
python3 tests/Global/Isbn/build-expectations.py --check
python3 tests/Oracle/build-global-isbn.py --check
vendor/bin/pest tests/Global/Isbn --parallel
```

The two fixtures freeze 2,008 seeds/type, every control outcome, 72 positional
constructions and 13 explicit 978 conversion pairs. Synthetic numbers are not
asserted allocated. Three agency/bibliographic illustrations are separately
attributed in `native.generated.json`; the current manual's specimen is 9789295055124.
Historical ISBN10 identity/control is documented by National Library of Canada's
1984 ISBN Users' Manual, pages 3–8, and the US ISBN Agency's historical X explanation.
Current ISBN13 control is International ISBN Agency Users' Manual 7, Appendix A1.1.

`observed-books.json` retains three minimal publication observations from two
actual publisher/issuer PDFs, separately from illustrations and generation:
National Library of Canada's 1984 manual and the digital/color-paperback ISBNs
of OpenStax's 2025 *Principles of Data Science*. Only ISBN/title/edition/publisher,
source URL/year/retrieval and reuse context are retained. No copyrighted book
text, cover, trademarks, ISBN range XML or publisher ranges are redistributed.
OpenStax's source work has CC BY-NC-SA 4.0 terms; this fact-only capture does not
relicense that work under MIT. Public observations are not an existence census,
allocation service or current availability assurance.

The bounded observation builder reads actual external bibliographic pages:

```sh
python3 tests/Global/Isbn/build-observed-books.py \
  --canada "$SOURCE_DIR"/isbn-canada-1984.raw.pdf \
  --openstax "$SOURCE_DIR"/principles-data-science-2025.pdf \
  --retrieved-at 2026-11-09T22:52:33.493355Z --check
```

All 48 prior reality corpora remain unchanged. There is no ISBN VIES route or
runtime publication lookup. Provenance, range-data restrictions and deliberate
allocation limitations are in [historical ISBN-10](../../../docs/reference/publications-and-products.md#global-isbn10-provenance), [ISBN-13 structural scope](../../../docs/reference/publications-and-products.md#global-isbn13-provenance) and `docs/reference/limitations.md`.
