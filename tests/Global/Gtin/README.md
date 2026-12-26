# Independent GS1 GTIN expectations

`build-expectations.py` reads no production PHP. It uses left-to-right whole-code
weighted sums and a finite search for the control digit, then independently
implements mulberry32 uint32 arithmetic for the chosen local digit sampling.

```sh
python3 tests/Global/Gtin/build-expectations.py --check
vendor/bin/pest tests/Global/Gtin --parallel
```

`native.generated.json` separates eight published GS1 illustrations from
constructed values: General Specifications 26.0.0 §2.1.7.2/table 2-17/page 98 and
2D-in-retail 1.1.0 §4.3/table 4-2. The latter supplies 95200002, 012345000058,
9521101530001 and all three zero-filled fourteen-character forms. Every width
has all ten controls, independent position/parity vectors, leading/all zeros
and special-prefix shapes. `faker.generated.json` freezes 2008 outputs per width,
including seeds 0..1999 and signed/extreme normalized seeds.

`observed-products.json` is one regulator-published real GS1 device identifier,
read at its attributed FDA GUDID/NLM URL/version/retrieval time. It is separate
from illustrative and generated samples. Only public product identifier,
labeler/brand/model and source facts are retained, without current status,
clinical claims, contacts, private/customer data or a universal allocation rule.

The UPC-E text 01234558 is the GS1 guideline's compressed GTIN-12 example and
also passes eight-digit MOD10. Numeric text alone cannot select its symbology.
Explicit Gtin8 preserves that text as a structural eight-digit string; Gtin12
requires the separately provided twelve digits. No barcode conversion occurs.

Source identity, per-rule grades, sampling quality and reality/allocation limits
are in [four length-specific GS1 GTIN representations](../../../docs/reference/publications-and-products.md#global-gtin-family), [GS1 GTIN-8](../../../docs/reference/publications-and-products.md#global-gtin8-provenance), [GS1 GTIN-12](../../../docs/reference/publications-and-products.md#global-gtin12-provenance), [GS1 GTIN-13](../../../docs/reference/publications-and-products.md#global-gtin13-provenance), [GS1 GTIN-14](../../../docs/reference/publications-and-products.md#global-gtin14-provenance). Larger protected-source acquisition evidence is outside Git.

The public observation can be rebuilt from its acquired actual page bytes:

```sh
python3 tests/Global/Gtin/build-observed-product.py \
  --capture "$SOURCE_DIR"/gudid.capture \
  --retrieved-at 2026-11-09T20:47:00.923078Z --check
```

`verify-source-fixture-faults.py` independently applies six physical source/data
faults against that collector and exact-restores them. `verify-faults.py` accepts
`--package`, `--php`, `--output` and requires a dependency-installed disposable
copy without `.git`; it proves native/faker/quality/source-fixture defects using
positive real JUnit assertion populations, rejecting errors or skipped tests.
