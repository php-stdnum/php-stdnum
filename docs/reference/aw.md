# Aruba

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="aw-persoonsnummer-provenance"></a>

## Aruban persoonsnummer

`aw.persoonsnummer` · `Stdnum\AW\Persoonsnummer`

Aruba's Departamento di Impuesto assigns a *persoonsnummer* to each individual or legal entity on its taxpayer register. A sole proprietorship uses its owner's number. The individual registration guide calls it “een uniek identificatienummer, waaronder u als particulier geregistreerd staat in het klantenbestand”. The registry includes Tax, Person and Company purposes. [Personal registration](https://www.impuesto.aw/persoonsnummer-aanvragen) · [Business registration](https://www.impuesto.aw/persoonsnummer-onderneming)

**Input.** Supply seven or eight contiguous ASCII digits. Preserve leading zeros and the original width. Both registration guides state “Het persoonsnummer bestaat uit zeven of acht cijfers.” The 2017 return instructions also give both widths. Aruba's OECD submission describes eight digits, so using that source alone would exclude the shorter form. The tax authority's vehicle-tax instructions explicitly use the hypothetical `0001234`. Its longer payment reference is a separate field. The accepted widths and significant zeros are **SOURCED**. [2017 return guide, p. 3](https://www.impuesto.aw/_flysystem/media/toelichting_aangifte_inkomstenbelasting_2017_-verkorte_versie.pdf) · [Aruba TIN submission, §§I–II](https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/aruba-tin.pdf) · [Payment instructions](https://www.impuesto.aw/betalen-via-internet-banking)

**Generation and limits.** The **LEXICAL_ONLY** generator draws one number from 0 through 9,999,999 and pads it to seven digits. The issuer material gives no mandatory prefix, control arithmetic, reserved test range, grouped presentation or exhaustive historical allocation. Such restrictions are **UNSOURCED**. A typo or an unassigned number can pass, and generated text can coincide with a real registration. No taxpayer-existence check is available here.

**Privacy.** String conversion and JSON return canonical text. Select the masked format for display. Typed framework fields support editing and persistence. Explicit disclosure preserves every digit.
