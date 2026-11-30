<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

return [
    'invalid_identifier' => 'The :attribute is not a valid identifier.',
    'invalid_format' => 'The :attribute has an invalid format.',
    'invalid_length' => 'The :attribute has an invalid length.',
    'invalid_checksum' => 'The :attribute has an invalid checksum.',
    'invalid_component' => 'The :attribute has an invalid component.',
    'invalid_date' => 'The :attribute has an invalid date.',
    'invalid_gender' => 'The :attribute has an invalid component.',
    'invalid_county' => 'The :attribute has an invalid component.',
    'defunct_county' => 'The :attribute has an invalid component.',
    'invalid_sequence' => 'The :attribute has an invalid component.',
    'invalid_type' => 'The :attribute must be a string or an identifier of the selected type.',
    'identifier_object_required' => 'The :attribute must be a registered identifier object.',
    'wrong_identifier_type' => 'The :attribute is an identifier of a different type.',
    'unsupported_identifier_class' => 'The :attribute belongs to an unsupported identifier class.',
    'input_too_large' => 'The :attribute exceeds the input size this library will inspect.',
    'unsupported_representation' => 'The identifier presentation format is not supported.',
    'invalid_target' => 'The identifier target must be an exact registered class.',
    'invalid_context' => 'The identifier presentation configuration is invalid.',
    'presentation_failed' => 'The identifier could not be presented safely.',
    'serializer_unavailable' => 'Install symfony/serializer before enabling stdnum.serializer.enabled.',
];
