# Canadian lexical generation checks

`FakerTest.php` fixes the five format-only generation contracts independently of
production methods. Every expected generated value comes from
`build-expectations.py`, which uses Python integer arithmetic for the documented
mulberry32 transition and inclusive-range mapping. It never calls a PHP Faker,
validator or `Random` class. The artifact records seeds 0–1999 plus eight signed,
normalized and extreme seeds for all five types.

These expectations establish library construction policy. They establish no
unknown issuer control, assignment, non-assignment, reservation, uniqueness,
fictional holder or current status. Generated strings may coincide with issued
identifiers and must never be submitted to an authority service.

```sh
python3 tests/Faker/CaLexical/build-expectations.py --check
php vendor/bin/pest tests/Faker/CaLexical/FakerTest.php --parallel
python3 tests/Faker/CaLexical/verify-faults.py /tmp/ca-lexical-faults \
  --php=php8.5 --vendor=/path/to/runtime-compatible/vendor
```

The seed sweep checks exact constructive outputs, lexical grammar, repeatability
and canonical parse closure. Other cases separate the parser's endpoint and
placeholder acceptance from the chosen generation subset, preserve leading zeros,
exercise exact MT state and ignored clocks, read captured typed-failure arguments,
refuse wrong native objects and check masked presentation. The quality check reads
the generated machine metadata; every Canadian format-only row remains exactly
`LEXICAL_ONLY`, with no formation or control guarantee.

The physical-fault runner reads its loaded source paths and applied bytes before
executing assertions. Each defect must cause positive assertion failures with
zero errors/skips and the exact selected test population. It restores exact bytes
and executes all 45 independent tests after every fault. Failed, empty or
truncated execution cannot qualify. The parser endpoint cases do not imply every
endpoint is reachable from a particular finite seed sweep.
