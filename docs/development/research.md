# Researching identifier rules

Start with the exact field on an issued document or in an issuing register. A personal number, a VAT registration and a business number can use the same digits and still have different rules. Link the relevant passages in the [jurisdiction or scheme reference](../reference/README.md).

## Establish the field and period

1. Record the issuing authority, document title, edition or date, URL and provision or page. Quote the passage naming the identifier and the passage stating the rule. Match the field name, width and issuing register.
2. Identify the period and document family covered. A repealed instrument can govern previously issued values. An embedded identifier, adjacent class or newer edition needs its own evidence.
3. Derive positive and discriminating negative vectors independently of the PHP implementation. Use synthetic constructions or published fictional personal specimens and record how the expected result was obtained.
4. Check rejecting rules against issued examples or an applicable authority service. A VIES positive on a locally rejected VAT number demonstrates a false negative. A VIES negative alone establishes no structural rule. Belgium's KBO distinguishes malformed and unallocated numbers. If an existence check for personal numbers is unavailable, state the missing test and risk.

## Evidence grades

| Grade | Meaning |
| --- | --- |
| SOURCED | A competent authority states the rule for this field and period. |
| CORROBORATED | Evidence supports the rule, with an identified gap in primary authority. Related implementations count as one witness. |
| UNSOURCED | The exact rule lacks adequate evidence. Describe the practical consequences of the enforced assumption or deliberately permissive boundary. |

Grade each rule or constant individually. Record the evidence searched, the cost of accepting and rejecting, and what would resolve the uncertainty. Recheck a claim that the authority has not published a rule before repeating it. Relax unsupported strictness. Preserve the stable rule ID, witnesses and searched sources for each enforced sub-SOURCED rule in the register. A separately issued class outside coverage belongs in the unsupported identifier inventory. [Provenance register](../../PROVENANCE.md) · [Coverage gaps](../../IDENTIFIERS.md#known-unsupported-identifiers)

## Comparing implementations

Use implementation comparisons to find disagreements. Resolve them against issuer evidence and record intentional differences in the divergence data and source reference. python-stdnum (LGPL-2.1+) serves only as a development oracle. Do not copy, translate, link or distribute its code in this package. [Oracle fixtures and procedures](../../tests/Oracle/README.md)

The maintained inventory maps python-stdnum 2.2 and stdnum-js 1.17.5 modules to PHP selectors. A partial match identifies a shared field. Accepted forms, controls, date limits, privacy and generation may differ. The inventory includes helper modules, JavaScript submodules and aliases. Some unregistered identifiers have a separate structured or transient PHP interface. [Reviewed identities](../../tests/Oracle/py-js-mappings.json) · [Generated comparison inventory](../../tests/Oracle/py-js-coverage.generated.json)

From stdnum-js 1.16.0 to 1.17.5 the validator modules, package subpaths and root catalogue entries stayed the same. The new `validateVat(country, value)` helper dispatches to existing validators. The upstream changes also include example and format metadata, a wider accepted IRD range in New Zealand, a checksum change for Korean alien registration numbers, revised Indian PAN holder flags, and formatting changes for Colombian NIT and New Zealand IRD. Dutch BTW and Swedish personnummer now handle empty input without throwing. Earlier differential fixtures retain the release on which their verdicts were measured. [Upstream changelog](https://github.com/koblas/stdnum-js/blob/v1.17.5/CHANGELOG.md) · [Tagged comparison](https://github.com/koblas/stdnum-js/compare/v1.16.0...v1.17.5)

To check the inventory, install this checkout's Composer dependencies and use Python 3 and Node.js. The builder verifies the size and SHA-256 digest of four pinned archives and compares the Python distribution with its upstream source snapshot.

```sh
python3 tests/Oracle/build-py-js-coverage.py --cache "${XDG_CACHE_HOME:-$HOME/.cache}/stdnum-oracles" --download --self-test --check
```

Omit `--download` for offline use with a populated cache. Omit `--check` to regenerate the inventory after reviewing a mapping or changing the registry.
