# Chile

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

- [Chilean código postal](#cl-codigo-postal-provenance)
- [Chilean ordinary electronic passport numbers](#cl-passport-provenance)
- [Chilean Rol Único Tributario](#cl-rut-provenance)

<a id="cl-codigo-postal-provenance"></a>

## Chilean código postal

`cl.codigo_postal` · `Stdnum\CL\CodigoPostal`

`cl.codigo_postal` represents CorreosChile’s código postal. The operator’s October 2026 ChileAtiende sheet calls it a “número identificatorio de siete dígitos”. The UPU country profile specifies “7 digits to the left of the commune name”. Examples include 8720019 for Quilicura and 8340648 for Santiago. **SOURCED** for seven contiguous digits. The first three identify a postal distribution area, usually a commune. The remaining four identify a block face when one is coded. The sheet also explains the commune-level fallback and the use of the post office’s code for a post-office box. [CorreosChile via ChileAtiende](https://www.chileatiende.gob.cl/fichas/892/1/pdf) · [UPU Chile, pp. 1–2](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/chlEn.pdf)

**Presentation and generation.** The UPU diagram visually groups 3+4 to explain the fields. Its address examples print all seven digits together. The package preserves that domestic operator/UPU spelling. The lexical Faker draws one integer in 1000000–9999999. The parser preserves all seven digits including leading zeros without an area allocation restriction. Neither function checks which block face or delivery office serves an address.

<a id="cl-passport-provenance"></a>

## Chilean ordinary electronic passport numbers

`cl.passport` · `Stdnum\CL\Passport`

**PARTIAL / FORMAT_ONLY, reviewed 24 November 2026.** The printed number
accepts nine ASCII bytes in either of two lexical families. The pre-redesign
national e-passport description gives `[A-Z][0-9]{8}`. For the R series of
the design introduced on 16 December 2024, the published visual-field
envelope is `R[A-Z0-9]{8}`. The eight positions preserve zeros. A value can
fit both descriptions. The parser makes no generation inference. The
LEXICAL_ONLY Faker uses historical `P` and eight local decimal draws.

**Field identity and generation boundaries.**

- **2002 ordinary passport.** PRADO identifies CHL-AO-01001 as an ordinary
  passport first issued on 2 May 2002. Under Registro Civil Resolution
  1.010 of 22 April 2002, §2.1(e) identifies the visual field as “Número
  pasaporte o documento de viaje, según corresponda (RUN)”. Section 2.1(i)
  separately lists the booklet number that §1(d) perforates and barcodes.
  Section 2.2 lists distinct machine-readable controls. The resolution
  establishes the identity of this historical field. Its text leaves the
  visual width, zero padding and punctuation unresolved. This model remains
  outside the implemented electronic families. [Resolution 1.010](https://www.bcn.cl/leychile/navegar?idNorma=197434),
  [PRADO CHL-AO-01001](https://www.consilium.europa.eu/prado/es/CHL-AO-01001/index.html).
- **2013 electronic design.** Registro Civil Resolution 862 of 29 August
  2013, §§1(j), 2.1 and 2.2, identifies a separate electronic booklet
  number, “un número único alfanumérico, con secuencia semi aleatoria”.
  The visual page labels the number separately from document type P and the
  holder's RUN. The lower machine-readable line lists “Número de Pasaporte
  (9 caracteres)”. Sections 6–8 preserve earlier books until expiry and
  supersede the 2002 resolution for new issues. Mónica Peralta's 26 April
  2024 illustrated examination of the Chilean national e-passport identifies
  its issuer, polycarbonate data page and “Numbering sequence: a letter
  followed by eight digits”. This is an independent description of the
  pre-redesign shape. The accompanying image masks the number.
  [Resolution 862](https://www.bcn.cl/leychile/navegar?idNorma=1053880),
  [Peralta, Chile section](https://securedocumentnews.com/news/2024/apr/27/the-evolution-of-latam-passports-tradition-meets-innovation/).
- **December 2024 electronic design.** Registro Civil Resolution 467 of
  26 November 2024, §1, specifies the “pasaporte electrónico ordinario”.
  Its visual inspection zone, §2.1, labels the field “Número de pasaporte
  (9 Caracteres Alfanuméricos)”. Section 2.2 gives the corresponding
  machine-readable field. Document type P, the holder's RUN and security
  controls have distinct functions. Sections 6–8 preserve the earlier
  design until expiry and replace Resolution 862 as new issuance begins.
  Chile's consular service confirms rollout on 16 December 2024 in Chile and
  abroad. The Chamber of Deputies records the Registro Civil director's
  14 January 2025 evidence about an American processing issue involving
  “la nomenclatura ‘R’ de la serie del nuevo pasaporte”. His testimony
  identifies the R series. The regulation leaves the interior letter and
  digit positions unspecified. [Resolution 467, official gazette](https://www.diariooficial.interior.gob.cl/publicaciones/2024/12/07/44018/01/2580494.pdf),
  [consular rollout](https://www.consulado.gob.cl/registro-civil-conoce-los-nuevos-documentos-de-identificacion),
  [Chamber of Deputies](https://www.camara.cl/cms/2025/01/14/analizan-problemas-de-pasaporte-y-visa-waiver/),
  [director’s hearing testimony as reported by La Tercera](https://www.latercera.com/nacional/noticia/director-del-registro-civil-entrega-balance-de-fallo-en-nuevo-sistema-la-complejidad-presentada-era-de-caracter-tecnico/JZYGX6TRVFEX3NXS27LNDXSNVA/).

**Grades and limits.**

- **Pre-redesign letter and eight decimals.** CORROBORATED, `cl-passport-historical-positions`. The 2013 instrument supplies the alphanumeric identifier and machine-readable width. Peralta independently describes the positions on the pre-redesign national model. Allowing any initial can accept unallocated letters and numbers belonging to other document classes.

- **R-series initial and width.** SOURCED, `cl-passport-r-series`. The 2024 instrument gives the nine-character alphanumeric visual field. The director identifies the new series in the parliamentary hearing. Unresolved constraints on the following eight characters can admit values the issuer would never assign. A different later series can be refused.

- **Uppercase ASCII and significant positions.** CORROBORATED, `cl-passport-display-alphabet`. Both electronic specifications describe the same alphanumeric identifier in the visual and machine-readable zones. The published uppercase R and P agree with the bare ASCII representation. Leading zeros occupy positions in the lexical form. The documents establish no allocation policy for zero runs.

- **Historical P plus eight digits for generation.** CORROBORATED for LEXICAL_ONLY generation. A holder interviewed during the change describes two pre-redesign passports beginning with P. The contemporary Chilean national document examination independently gives the eight-decimal suffix. This selects one historical construction. It supplies no current R-series tail distribution. [Contemporaneous holder interview](https://www.pauta.cl/actualidad/2024/12/31/por-que-no-se-puede-acceder-a-visa-waiver-con-los-nuevos-pasaportes-chilenos.html).

- **Universal syntax, allocation, historical RUN display.** UNSOURCED, `cl-passport-allocation-history`. The current resolutions, PRADO, the consular rollout and the January hearing leave the 2002 visual grammar, historical series allocation and any tighter R-suffix rule unresolved. Reports mentioning D and F alongside P do not classify those initials as ordinary series. The separate diplomatic/official regulation describes D and S for those classes. [Decree 232, article 9](https://www.bcn.cl/leychile/navegar?idNorma=236497).

Facets are Document and Person, based on an individually held ordinary travel
document. A Chilean identity-card serial, tax RUT, application or tracking
reference and a TD3 control digit have separate purposes. An unrelated number
can match by coincidence. Neither parsing nor generation establishes
issuance, authenticity, allocation, nonassignment, uniqueness, holder
identity, status, expiry or travel eligibility. No personal-population
existence check was available. No holder number enters the tests.

<a id="cl-rut-provenance"></a>

## Chilean Rol Único Tributario

`cl.rut` · `Stdnum\CL\Rut`

**PARTIAL.** The Servicio de Impuestos Internos (SII) registers entities and taxpayers who need a RUT. Chileans with a RUN and residents with a foreigner's identity card are registered automatically using their RUN. This yields a personal overlap within a tax register that also includes companies. The Tax, Person and Company facets belong to one RUT contract. Accepting a RUT cannot establish a Registro Civil RUN, nationality, tax liability or current registration. [SII registration guidance](https://www.sii.cl/destacados/educacion/ciclo_vida_contribuyente/paso_01.html)

- **Width, alphabet and display.** **SOURCED.** In SII's DTE archive, `SiiTypes_v10.xsd` names `RUTType` “Rol Unico Tributario (99..99-X)”. Its pattern permits decimal digits or K at the check position. X is a diagram placeholder. Its 3–10 character length with one hyphen gives a one- to eight-digit body. Resolution 57/2021 accepts lower-case k in the verifier field. Form 3500 specifies a positive numeric body. The 2026 payroll manual demonstrates point grouping and zero padding of a six-digit body in fixed-width transport. Compact output preserves supplied zeros and uppercases k. Input can be compact, hyphenated, or grouped in thousands with a final hyphen. [SII DTE schema ZIP](https://www.sii.cl/factura_electronica/factura_mercado/schema_dte.zip), [Resolution 57, Annex 1](https://www.sii.cl/normativa_legislacion/resoluciones/2021/reso57.pdf), [Form 3500](https://www.sii.cl/declaraciones_juradas/ingreso_upload_f3500.html), [SII 2026 manual, p. 9](https://www.sii.cl/declaraciones_juradas/manual_nominas_externas_at2026.pdf).

- **Check position.** **SOURCED** for mandatory MOD 11 in SII's fields. **CORROBORATED** for the coefficients and remainder map (`cl-rut-mod11-equation`). The official PAES examination, form 191, question 3, explicitly names the RUT and gives the full weighted sum. Apply 2,3,4,5,6, 7 cyclically from the right. Subtract the remainder from eleven, representing 11 by 0 and 10 by K. The statistical office's ENUSC 2022 questionnaire implements the same equation on its RUT input. SII's declared fictitious reporting value 55.555.555-5 satisfies it. The payroll padding example 637.985-4 has remainder zero, which requires verifier 0. The example documents width and padding. Both readings are in the fixtures. It is unresolved whether every historical registration follows the arithmetic. No taxpayer records were consulted. [PAES question 3](https://demre.cl/publicaciones/pdf/2026-25-06-16-paes-invierno-oficial-matematica2-p2026.pdf), [INE questionnaire, appendix B](https://www.ine.gob.cl/docs/default-source/seguridad-ciudadana/formularios/2022/cuestionario-19-enusc-2022.pdf), [SII Circular 77](https://www.sii.cl/documentos/circulares/1997/circu77.htm).

**UNSOURCED** for exhaustive historical allocation and entity-specific ranges. A checksum-valid RUT can be unassigned. The documented dummy identifiers are operational reporting sentinels for unknown or unregistered persons. The library does not generate them as taxpayer identities. String conversion and JSON return canonical text. Select the masked format for display. Both pinned `cl.rut` modules and the JavaScript `cl.run` path are compared on the same independent inputs. Their shared computation does not identify the register or prove semantic parity.

**Native test-data construction.** Positive eight-digit body 10000000–19999999 followed by its decimal or K control. This interval omits the documented SII reporting sentinels.
