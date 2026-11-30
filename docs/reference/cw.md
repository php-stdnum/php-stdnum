# Curaçao

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="cw-crib-provenance"></a>

## Curaçao CRIB-nummer

`cw.crib` · `Stdnum\CW\Crib`

**PARTIAL.** Belastingdienst Curaçao assigns the Centraal Registratie Informatie Belastingplichtige number to registered taxpayers. The authority says “Een CRIB-nummer is een uniek persoonsgebonden nummer voor iedereen die geregistreerd staat bij de Belastingdienst.” Curaçao's jurisdiction submission calls the same tax field the persoonsnummer and covers both natural and legal persons across tax types. Tax therefore has Company and Person facets. The December 2025 payroll specification lists CRIBNR separately from SVBNR and the employee's sédula. [Belastingdienst registration](https://belastingdienst.cw/particulier/themas/crib-nummer/) · [Curaçao TIN submission, §§I–II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/curacao-tin.pdf) · [Payroll import specification, p. 4](https://belastingdienst.cw/wp-content/uploads/2025/12/FIN_Verzamelloonstaat.pdf)

- **Nine decimal positions.** **SOURCED.** The jurisdiction's section II specifies nine digits, and the issuer's payment guide identifies the CRIB as “negen digits”. In its worked payment table the CRIB precedes the tax code, year and period. Accept the bare nine ASCII digits, preserving their positions. The payroll specification gives maximum field lengths. Its maximum alone cannot establish a shorter issued form. [Payment guide](https://belastingdienst.cw/particulier/themas/online-betalen/) · [TIN submission, §II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/curacao-tin.pdf).

- **DAC exchange profile.** **SOURCED for that profile.** The European Commission's DAC guidance lists Curaçao under the nine-digit CRIB. Its NL annex specifies island 1, type 1, 7 or 8, successive serial positions and a nonzero eighth digit. Weight the first eight digits 9 down to 2, take the remainder modulo 11 and map remainder 10 to check digit 0. The illustrated calculation uses Bonaire. [DAC guidance, NL annex](https://www.emta.ee/sites/default/files/documents/2021-06/juhis_iso_maatahiste_erisuste_kohta.pdf).

- **Universal allocation or checksum rejection.** **UNSOURCED across the issuer's published presentations.** The current payment guide's illustrative `123456789` has type digit 2 and terminal 9. The annex equation gives 156 modulo 11, or 2. This discrepancy concerns a teaching example and cannot establish how registered holders were allocated. Applying that allocation or equation universally would reject the issuer's worked payment field. No generation marker or shorter historical width was established in the issuer, payroll, OECD and DAC materials. [Payment guide](https://belastingdienst.cw/particulier/themas/online-betalen/) · [DAC guidance, NL annex](https://www.emta.ee/sites/default/files/documents/2021-06/juhis_iso_maatahiste_erisuste_kohta.pdf).

Fixtures distinguish the current payment example, synthetic numbers inside the DAC profile and values with other terminal digits. Unassigned numbers, transcription errors and values from other registries can pass the nine-digit grammar. Other historical presentations remain an open false-negative risk. No holder-existence check was performed and no reserved synthetic issuance pool was established. String conversion and JSON return canonical text. Select the masked format for display. Explicit disclosure preserves the canonical digits.

**Native test-data construction.** Curaçao island 1, DAC type 7, a five-digit zero-padded serial field and a nonzero eighth digit, followed by the DAC control. This sampled DAC class does not qualify the separate current payment presentation.
