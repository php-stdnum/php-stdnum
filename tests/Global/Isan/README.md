# ISAN and V-ISAN independent expectations

`python3 tests/Global/Isan/build-expectations.py --check` reproduces the numeric
fixtures using the agency's v2.0 calculation, checked independently by exhaustive
completion through a full transition table. Production code is never imported.
Five literal primary examples, every control character, every hexadecimal body
position and seven version boundaries are frozen. Four defective illustrations
remain negative cases: RFC 4246's two examples, ISO 15706-1:2023 §6.4's second
example, and the 2016 guide's XML check attributes. Computed corrections are
synthetic arithmetic counterexamples, never relabelled official examples.

`faker.generated.json` contains 2008 independent mulberry32 seed cases, including
signed/extreme/uint32 equivalents, with 24 words per row. ISAN consumes the first 16;
V-ISAN consumes all 24. No registration, reservation, non-issuance or uniqueness
claim follows from the local synthetic values.

The standalone `verify-native.php ROOT` and `verify-runtime.php ROOT` use an own
source loader without Composer or dependencies. Run them with PHP 8.3/8.4/8.5.
`verify-faults.py --source ROOT --out OUT --php php8.3 --php php8.4 --php php8.5`
proves 24 physically applied faults produce behavioral assertions, verifies applied
bytes, and reruns both complete populations after exact restoration in private
copies. Neither worktree nor framework dependencies are mutated.

`verify-external-oracle.py --oracle-root EXTRACTED_PYTHON_STDNUM --out OUT` invokes
external python-stdnum 2.2 as a dev-only oracle. It compares 4744 positive values,
2592 control alternatives, 600 body substitutions and four defective/corrected
illustration pairs: 7944 checks. An appended always-valid fault proves the reader
can disagree before exact restoration. No LGPL implementation is shipped.
Its unchecked 16/24-digit input support differs deliberately from this library's
checked 17/26-character text contract. The source-adjudicated corpus builder is
`python3 tests/Oracle/build-global-isan.py --check` (1592/1718 rows).

Source identity, exact URLs/versions/clauses, current private-version treatment
and unread normative annexes are recorded in [International Standard Audiovisual Number](../../../docs/reference/publications-and-products.md#global-isan-provenance), [ISAN version identifier](../../../docs/reference/publications-and-products.md#global-visan-provenance). None of these fixtures
claims registry existence or a complete issued-number census.
