<!-- SPDX-License-Identifier: MIT -->

# PAN and GSTIN structural contracts

`Gstin/UinTest.php` exercises the source-qualified separate-identity classifier.
Sources and acceptance limitations are recorded in [Indian Permanent Account Number structure](../../docs/reference/in.md#in-pan-provenance) and [Indian GSTIN structural envelope and separate UIN contexts](../../docs/reference/in.md#in-gstin-provenance). All
values are synthetic structures or explicitly published field illustrations.

Run the native tests with `php8.4 vendor/bin/pest tests/IN --parallel`.
`verify-faults.py --type=Pan|Gstin --php=php8.4 --out=<fresh-data-directory>`
checks the loaded class path in each worker. The controller verifies that each
applied source change causes a behavioral test to fail and that the restored
source passes. Use `--fault=<name>` to select one control.

`compare-oracles.py --cache=<pinned-public-oracle-cache> --php=php8.4
--out=<fresh-data-directory>` verifies the established Python 2.2/JS 1.16.0 archive
pins and runs their actual validators on fixed source-independent probes.
Each arm must distinguish a synthetic positive control from forbidden punctuation.
The GSTIN positive control is an instrument control, not a normative formula
reference. Recorded differences describe the restricted structural contract;
they do not upgrade an oracle into an authority. Oracle execution is offline.
