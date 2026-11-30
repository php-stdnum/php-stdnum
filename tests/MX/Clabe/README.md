<!-- SPDX-License-Identifier: MIT -->

# CLABE independent expectations

The official CLABE specimen is `002180032240946700`, printed at the end of
[Banxico Circular 12/2018 Annex 4](https://www.banxico.org.mx/marco-normativo/normativa-emitida-por-el-banco-de-mexico/circular-12-2018/%7BA6023AE0-8135-44ED-04DA-2068117ED5FD%7D.pdf),
DOF 10 September 2018, PDF page 22. The table has seventeen body digits, weights
3,7,1 repeating from the left, reduced-product sum 50, and control 0. The full
unreduced weighted sum is 200. The source names CLABE-type accounts and credits
ABM's control procedure. It covers IFPE institution/product semantics, whereas
[Banxico's banking FAQ](https://www.banxico.org.mx/footer-es/preguntas-frecuentes-dudas-ba.html)
and the [ABM FAQ](https://www.abm.org.mx/preguntas-frecuentes/index.htm) supply
ordinary bank/plaza semantics. Source identity, dated currency review and residual
risks are in [mx clabe provenance](../../../docs/reference/mx.md#mx-clabe-provenance).

`build-expectations.py` imports no PHP or external validator. It groups positions
into three independent sums, adds the final control with coefficient one and
tries all ten candidates for the full-code congruence. This differs from the
production weighted/complement construction. The official specimen and exact
unreduced sum independently pin the orientation. Fixtures were built before the
validator; all other positive inputs are synthetic arithmetic values.

The builder retains ten controls, 170 positional values, every three-digit
institution and plaza/product shape separately (2,000 rows), zeros and maximum
body, 39 adjudicated corpus rows, and 2,008 seeded Faker rows. The Faker oracle
uses Python arbitrary integers, uint32 masking and seventeen decimal draws.
It does not invoke the PHP RNG or checksum helper. Explicit signed/extreme seeds,
uint32-equivalent seeds, ignored/hostile clocks, MT effects and type/trace privacy
have native tests. No vector claims bank allocation or account existence.

Rebuild/check:

```sh
python3 tests/MX/Clabe/build-expectations.py
python3 tests/MX/Clabe/build-expectations.py --check
vendor/bin/pest tests/MX/Clabe --parallel
vendor/bin/pest tests/Oracle/MxClabeCorpusTest.php --parallel
```

The published specimen supplies bounded authority evidence; there is no live
account-status oracle here. Generated strings are never submitted to a bank,
payment service or registry. They may coincide with real CLABEs and are not
promised unassigned, unique or payment eligible.
