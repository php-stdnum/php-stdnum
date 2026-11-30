# Independent IMEISV expectations

The sibling `../Imei/build-expectations.py` generates this directory's fixtures without PHP imports. RFC 7254 §4.1 page 9 publishes an IMEISV URN with TAC `90420156`, SNR `025763` and SVN `42`; native `9042015602576342` is an explicitly labelled field reconstruction. Six synthetic equipment bodies cover all 100 decimal SVNs (600 vectors), including ordinary `00`/`98` and reserved `99`. Another 144 vectors change each decimal position independently, without a fictitious checksum.

The 2,008 independent seed rows use 14 decimal body draws and one finite SVN draw `0`–`98`. Tests check exact outputs, all 99 ordinary SVNs, signed/extreme seed equivalence, draw counts, ignored hostile clocks and global RNG behaviour. Structural parsing accepts `99` and reports its reservation; Faker does not generate it. Arithmetic conversion preserves TAC+SNR and constructs the corresponding checked IMEI.

See the sibling [test commands](../Imei/README.md) and [global imeisv provenance](../../../docs/reference/international.md#global-imeisv-provenance). No fixture demonstrates actual TAC/software allocation, physical device identity, uniqueness or nonassignment, and no real-device registry is accessed.
