<!-- SPDX-License-Identifier: MIT -->

# RFC verification

`NativeTest.php` uses the
SAT sources recorded in [mx rfc provenance](../../../docs/reference/mx.md#mx-rfc-provenance).
`TestVectors.php` retains the two official structural illustrations, four generic
keys and fixed synthetic lexical/date probes. A positive expectation means the
documented technical contract, never SAT registration or full ordinary formation.

```sh
php8.5 vendor/bin/pest tests/MX/Rfc --parallel
python3 tests/MX/Rfc/verify-faults.py --php php8.5 --out /DATA/NEW-RFC-FAULTS
python3 tests/MX/Rfc/compare-oracles.py --php php8.5 --cache /DATA/PINNED-PUBLIC-ORACLES --out /DATA/NEW-RFC-ORACLES
```

The fault controller uses a private class copy with explicit worker bootstrap and
path proof, bounded logs, applied-byte readback, real assertion failures and exact
restoration. Its six defects cover `Ñ`, terminal grammar, zero month, day 32,
foreign-person generic recognition and mask disclosure. Root source/dependencies
are never mutated. The oracle recipe uses the existing pinned-archive reader,
loads both real modules offline and requires their positive/negative controls;
Python/stdnum-js outcomes cannot authorize a rejecting rule. Temporary outputs
and extracted development oracles are ephemeral and removed after local acceptance
and commit in a disposable directory. No new framework or source-prose gate is introduced.
