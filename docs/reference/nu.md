# Niue

[Reference index](README.md) · [Rule grades](../development/architecture.md#authority-and-scope)

<a id="nu-postcode-provenance"></a>

## Niuean postcode

`nu.postcode` · `Stdnum\NU\Postcode`

Niue Development Bank, which operates the postal service, describes obtaining “a country code (9974) for Niue”. The September 2017 UPU profile calls it a “Single postcode for the whole territory” and labels 9974 as the postcode on urban, rural, organization and post-office-box addresses. The government-commissioned Pacific Islands Forum assessment dates the local launch to 1 October 2017 and describes its use in last-mile delivery. The Niue Tourism Office publishes it on its own Alofi postal address. This independently administered field lets a checkout distinguish the sole Niuean value from another country's four-digit code. [Niue Development Bank postal services](https://www.niuedevelopmentbank.com/blank-1) · [UPU Niue](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/niuEn.pdf) · [National E-commerce Assessment, transport infrastructure](https://pacificecommerce.org/wp-content/uploads/2022/06/NIUE-ECommerce-Assessment.pdf) · [Niue Tourism Office](https://www.niueisland.com/contact)

**SOURCED.** `nu.postcode` accepts exactly the four ASCII digits 9974. Raw and separated presentations are identical. Another four-digit value fails with InvalidComponent. The value precedes the destination country and covers every locality. The 2014 New Zealand UPU sheet lists Niue among territories and predates the Niuean launch. Its domestic sort-area rules provide no authority for accepting other values in Niue. Pre-launch addressing, parcel tracking and locality matching remain outside the contract. [UPU New Zealand](https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/nzlEn.pdf) · [New Zealand postcode](nz.md#nz-postcode-provenance)

The native Faker initializes the usual seed and returns the published 9974 for every clock and seed, with zero local draws. There is no other value to generate. Detection uses lexical evidence alone, and a structural match cannot establish which country a four-digit input belongs to. [Postal routing](routes.md#postal-routing)
