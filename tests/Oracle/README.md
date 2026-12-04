# Comparing identifier implementations

The ordinary test suite replays committed fixtures offline. During development, contributors can compare those inputs with independent implementations to understand differences in accepted forms, controls and dates. The [identifier’s primary sources](../../docs/reference/README.md) determine its expected PHP behavior.

| Comparison | How to run it |
| --- | --- |
| python-stdnum (LGPL-2.1+) | Set `PYTHON_STDNUM_PATH` to an external python-stdnum checkout. The on-demand PHP harness runs Python in a separate process and prints both verdicts. Invoke it without arguments to see the supported identifiers. [Live comparison](live-differential.php) |
| python-stdnum 2.2 and stdnum-js 1.16.0 (MIT for stdnum-js) | Scheme-specific tools verify the pinned distributions and run Python and Node.js on the same fixtures. The JavaScript runner loads the compiled modules from the npm package. See the [Brazilian](../BR/README.md) and [Indian](../IN/README.md) comparisons for commands and required inputs. |

Before running a fixture comparison offline, populate its external cache once with the distributions used to record the verdicts.

```sh
python3 tests/Oracle/fixture_archives.py --cache "${XDG_CACHE_HOME:-$HOME/.cache}/stdnum-oracles" --download
```

Pass the same directory to the comparison's `--cache` option. The current module inventory and earlier fixture releases can share this cache. [Comparing implementations](../../docs/development/research.md#comparing-implementations)

## Recording a difference

1. Derive the expected result from the specification for the exact identifier and period. Use an issuer’s fictional specimen or construct a synthetic input independently from that rule. Include the expected typed reason for a rejected input where applicable.
2. Compare the implementations on that input. Record the observed difference, the rule or policy that explains the PHP result, and the source. Development comparisons keep python-stdnum separate from this MIT package. Do not copy its implementation into source or fixtures.
3. Keep the fixture with its source and comparison notes. Some corpora store structured `oracles` fields for the individual implementations. The [fixture provenance](fixtures/README.md) describes the sources and builders for each group.

The committed [Python verdict snapshot](oracle-verdicts.json) covers the fixture sets named in that file. The [divergence test](DivergenceRegisterTest.php) compares those observations with PHP and checks that measured differences have entries in the [divergence register](../../src/Registry/OracleDivergence.php). It also checks that registered witnesses still demonstrate their stated difference.

## Fixture format

Each JSON row defines `input` and the expected PHP `valid` result. An optional `reason` gives the string value of the type’s `InvalidReason`. This minimal example captures a format failure for German VAT.

```json
[
  { "input": "!", "valid": false, "reason": "invalid_format" }
]
```
