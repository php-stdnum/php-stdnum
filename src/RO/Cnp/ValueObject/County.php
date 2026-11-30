<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\ValueObject;

use Stdnum\RO\Cnp\Enum\CountyKind;

final readonly class County
{
    public function __construct(
        public string $code,
        public string $name,
        public string $nameAscii,
        public ?string $isoCode,
        public CountyKind $kind,
    ) {
    }

    /**
     * @return array{code: string, name: string, nameAscii: string, isoCode: string|null, kind: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'nameAscii' => $this->nameAscii,
            'isoCode' => $this->isoCode,
            'kind' => $this->kind->value,
        ];
    }
}
