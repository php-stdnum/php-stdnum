# BIC independent expectations

`ABCDBE22` is ISO TC68's
published fictional MyBank SA illustration in [What is BIC?](https://committee.iso.org/sites/tc68/home/articles/content-left-area/articles/what-is-bic.html)
(31 August 2020); all other positive strings are independently constructed lexical
specimens. None is claimed assigned, unassigned, reserved or connected.

ISO 9362:2022 (edition 5, April 2022) identifies organisations, including financial
and non-financial institutions. SWIFT's actual **BIC Policy, 31 March 2026**, §1.2
separates the ISO alphanumeric prefix from SWIFT's narrower implementation. The
native tests intentionally permit numeric party-prefix characters and suffix
characters `0`, `1`, `I` and `O`; no FIN-address or connectivity claim follows.
Both eight- and eleven-character forms retain their exact text, including `XXX`.

The bounded Faker is a library lexical construction policy: four `A..Z` draws,
selected `DE` or `RO`, then two draws over `0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ`.
It makes no registration, bank affiliation, service-status or issuer-formation
promise. `now` is ignored. `build-expectations.py` uses independent integer-only
mulberry32 arithmetic and never imports PHP production or a BIC parser:

```sh
python3 tests/Global/Bic/build-expectations.py --check
vendor/bin/pest --parallel tests/Global/Bic
```

The generated fixture covers seeds `0..1999` and eight signed, normalized and
extreme seeds for both qualified country selectors. Parser closure supplements
the exact independent outputs; it is not construction or assignment evidence.
No generated string is queried against a live bank or directory service.

The
repository includes only minimum independently expressed format facts and this
source-attributed illustrative example; ISO/SWIFT publications are not relicensed.
