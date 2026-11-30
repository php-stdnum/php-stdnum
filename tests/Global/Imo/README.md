# Independent IMO ship vectors

Revenue AIS V2 (including CCI), version 3.09 dated 21 October 2026, BR7040 p34,
names the IMO ship identifier (N7), specifies weights 7,6,5,4,3,2 and modulo 10,
and works `IMO 7654329` to 139. The current IMO resolution A.1215(34), Annex
paragraph 5, printed p3, specifies seven digits but illustrates `IMO8712345`.
Its weighted sum is 128, requiring 8. Tests reject the conflicting illustration;
`8712348` is arithmetic construction, with no assignment claim. See the
[source reference](../../../docs/reference/international.md#global-imo-provenance) for source
versions, current qualifications, access and limitations.

The Python builder uses positional products. Native Pest tests and the Node
reader independently evaluate cumulative sums. Fixtures contain 60 body-position
vectors, all 10 control digits, 5 zero/width boundaries and the established 2008
seed population. Faker draws the first digit from 1..9, then five digits from 0..9:
a local ordinary subset qualified by the IMO-hosted extension FAQ p2. The
validator also accepts zero-leading arithmetic formations, without an allocation
claim. Neither the builder nor these tests invoke production PHP or a competing
implementation to derive expectations.

Run `python3 tests/Global/Imo/build-expectations.py --check` and
`node tests/Global/Imo/verify-independent.mjs --self-test`. The existing fixture
reader pattern proves three applied control/draw/seed corruptions fail and the
restored fixtures pass. Native and Faker tests run with Pest. The same builder
exports 108 independently adjudicated observations to the existing
`FixtureCorpusRunner`, without introducing a second checksum implementation.
Synthetic outputs may coincide with assigned numbers: they prove local formation,
never registration, existence, uniqueness, nonassignment or vessel status.
