<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

/**
 * The facet describing what a number identifies.
 *
 * Declared once per number via {@see \Stdnum\Attribute\NumberType} and queried
 * through {@see \Stdnum\Registry\Registry::byKind()} (e.g. "every VAT number").
 * Extend as new categories are needed.
 */
enum Kind: string
{
    case Person = 'person';
    case Company = 'company';
    case Tax = 'tax';
    case Vat = 'vat';
    case Bank = 'bank';
    case Security = 'security';
    case Product = 'product';
    case Recording = 'recording';
    case MusicalWork = 'musical_work';
    case PublicIdentity = 'public_identity';
    case AudiovisualWork = 'audiovisual_work';
    case Object = 'object';

    /** Customs registration purpose, without asserting a person or company holder. */
    case Customs = 'customs';

    /** Identifies a document; its number alone proves neither holder nor authenticity. */
    case Document = 'document';

    /** Postal routing within an issuing postal system. */
    case PostalRouting = 'postal_routing';

    /** Classifies an economic activity within an identified statistical classification. */
    case EconomicActivity = 'economic_activity';
}
