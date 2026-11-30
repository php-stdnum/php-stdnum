<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

/**
 * Lithuanian State Tax Inspectorate (VMI) taxpayer register, via the national
 * open-data platform.
 *
 * The dataset publishes `ja_kodas` (legal-entity code) and `pvm_kodas` (VAT
 * payer code) as **separate fields**. That separation is the whole of the
 * Lithuanian VAT false negative: a rule sourced from a document about `ja_kodas`
 * was applied to `pvm_kodas`, and it rejected live registrations. Anything derived
 * from this register must therefore say which field it came from — {@see FIELD_VAT}
 * is the only one this library validates as a Lithuanian VAT number.
 *
 * The endpoint is not dependable: while this harness was written it served
 * 20-row queries and returned nginx 500s for anything larger. Fetch failures
 * are reported as such and never silently reduce the corpus, because a corpus
 * that shrinks under load looks like a passing gate.
 */
final class VmiRegister
{
    public const FIELD_ENTITY = 'ja_kodas';

    public const FIELD_VAT = 'pvm_kodas';

    public const DATASET = 'https://data.gov.lt/datasets/607/';

    private const CSV_ENDPOINT = 'https://get.data.gov.lt/datasets/gov/vmi/mm_registras/MokesciuMoketojas/:format/csv?_select=pvm_kodas,pvm_isregistruota&_limit=%d';

    public function __construct(private readonly RealityHttp $http)
    {
    }

    public static function endpoint(int $limit): string
    {
        return sprintf(self::CSV_ENDPOINT, $limit);
    }

    /**
     * Currently-registered VAT codes: rows whose deregistration date is blank.
     *
     * @return list<string>|null null when the register could not be read at all
     */
    public function activeVatCodes(int $limit = 20000): ?array
    {
        $csv = $this->http->get(self::endpoint($limit), useCache: false);
        if ($csv === null || ! str_starts_with(ltrim($csv), 'pvm_kodas')) {
            return null;
        }

        $lines = preg_split('/\R/', trim($csv)) ?: [];
        array_shift($lines);

        $seen = [];
        $codes = [];
        foreach ($lines as $line) {
            $cells = str_getcsv($line, ',', '"', '\\');
            $code = trim((string) ($cells[0] ?? ''));
            $deregistered = trim((string) ($cells[1] ?? ''));

            if ($code === '' || ! ctype_digit($code) || $deregistered !== '' || isset($seen[$code])) {
                continue;
            }

            $seen[$code] = true;
            $codes[] = $code;
        }

        return $codes;
    }
}
