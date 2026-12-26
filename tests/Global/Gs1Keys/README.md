# Independent GLN and SSCC expectations

`build-expectations.py` reads no production PHP. Complete-code weighted sums and
finite control search establish the expected controls for both widths independently of
JavaScript's reversed body accumulators. The eight named GS1 illustrations are
separate from synthetic controls, positions, zeros, prefix-shaped samples and
extension digits. GS1's generic 18-digit worked control is not an SSCC assignment.

```sh
python3 tests/Global/Gs1Keys/build-expectations.py --check
python3 tests/Oracle/build-global-gs1-keys.py --check
node tests/Global/Gs1Keys/verify-independent.mjs --php php8.4
vendor/bin/pest tests/Global/Gs1Keys --parallel
```

The optional `--package PATH` points the independent verifier at a physical tree.
It checks actual PHP parser observations over 20,000 independent arithmetic bodies
and their invalid controls, 2,008 exact seed cases/type, and loaded native source
paths/digests. Large signed seeds are read as literal tokens before JS Number
can round them. The PHP probe only reports observations; JS decides expectations.

GLN illustrations: GS1 General Specifications 26.0.0 §1.4.2/p70,
§2.6.6/figure 2-9/p170 and §5.11.2/figure 5-54/p393. SSCC illustrations: GS1
Denmark's SSCC guidance, seven through eleven-digit local prefix examples. This
local subset is not a universal prefix-length rule; primary §1.2.3.3/p27 gives
4–12. Shared MOD10 is §7.9.1/tables 7-8/7-9, pp544–545. No registry or
assignment follows.

`verify-faults.py --package PATH --php PHP --output FRESH_DIRECTORY` uses an
independent dependency-installed copy without a `.git` directory. Each of its
24 source faults must cause a behavioral assertion failure. The controller
restores the source bytes and reruns the checks.

The 342 source-adjudicated Oracle rows are rebuilt from frozen numeric facts,
without executing an external library. [GS1 Global Location Number](../../../docs/reference/publications-and-products.md#global-gln-provenance), [GS1 Serial Shipping Container Code](../../../docs/reference/publications-and-products.md#global-sscc-provenance) and the GS1 guide record source
grades, variable partitions, representations, collision and allocation limits.
Full protected acquisitions stay outside Git; no generated key is queried live.
