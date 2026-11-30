# Cabo Verde

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="cv-codigo-postal-provenance"></a>

## Cabo Verde national postal code

`cv.codigo_postal` · `Stdnum\CV\CodigoPostal`

`cv.codigo_postal` identifies the postal routing field of the named administration. Article 2 of Decreto-Regulamentar n.º 5/2020 defines the Código Postal Nacional as “sete caracteres numéricos” and assigns the first digit values 1–9. Two pairs identify municipality and zone or neighbourhood. A hyphen precedes three digits for the postal area. The annex includes 1176-001. Articles 7 and 8 repeal the 1999 regulation from the day after publication on 4 March 2020. Correios lists 7937-049 and 9117-001 at its offices. Its FAQ and the 2014 UPU sheet describe the earlier four-digit code, including 7600. Those sources cannot define current acceptance. [UPU addressing profile](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cpvEn.pdf) · [Boletim Oficial, articles 2 and 7–8 and annex](https://boe.incv.cv/Bulletins/Download/3143) · [Correios, office codes](https://www.correios.cv/contactos) · [Correios, earlier FAQ](https://www.correios.cv/faq)

**SOURCED.** Seven ASCII digits starting with 1–9, compact or grouped 4-3 with one hyphen. Current national code from 5 March 2020. The four-digit predecessor survives in older address material. The first-position check corroborates an island code from the statutory range. The parser keeps significant zeros as text. Lexical acceptance includes unassigned values.

**Generation.** One inclusive draw from 0 through 999 using the template `1176%03d`. The optional clock has no effect. A generated value can coincide with an assigned code. Delivery, locality and address matching require operator data.
