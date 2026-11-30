<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Reality;

use JsonSerializable;
use RuntimeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

/**
 * A set of identifiers an **issuing authority** vouches for, replayed against the
 * validator that models them.
 *
 * This is deliberately not the same thing as `tests/Oracle/fixtures/*.json`.
 * Those corpora encode *our* verdict cross-checked against another
 * implementation; when the implementation and the fixture share a premise they
 * agree with each other and both are wrong. A reality corpus encodes what the
 * *authority* published, so it can contradict us.
 *
 * Three expectations. All three require the validator to agree with the
 * authority; what differs is what the agreement proves:
 *
 *   - {@see EXPECT_ISSUED} — the authority documents actual issuance at the
 *     recorded observation or historical period. Our validator **must accept
 *     every one**. Historical issuance does not imply current registration.
 *   - {@see EXPECT_WELL_FORMED} — the authority published these as correctly
 *     formed identifiers of this type while saying they are assigned to nobody
 *     (Skatteverket's published test numbers). Our validator **must still accept
 *     every one**: the issuer calls them correct.
 *   - {@see EXPECT_STRUCTURALLY_INVALID} — the authority says these are
 *     malformed (not merely unallocated). Our validator **must reject every
 *     one**. Acceptance is a false positive.
 *
 * The `source` block records the authority, endpoint and observation time. The
 * Brreg variant additionally validates structured source/licence metadata and
 * corporate VAT observations; original VIES evidence remains unchanged.
 *
 * @phpstan-type ViesEvidence array{source_url: string, retrieved: string, vies: array<string, scalar|null>, note?: string}
 * @phpstan-type BrregEvidence array{authority: 'brreg', source_url: string, retrieved: string, brreg: array{organisasjonsnummer: string, organisasjonsform: 'AS'|'ASA', registrertIMvaregisteret: true, observed_at: string}}
 * @phpstan-type BfsVatEvidence array{authority: 'bfs-vat', source_url: string, retrieved: string, bfs: array{uid: string, name: string, legal_form: '0106 - Aktiengesellschaft (AG)'|'0117 - Institut des öffentlichen Rechts', vat_number: string, vat_status: 'Aktiv', observed_at: string}}
 * @phpstan-type HmrcVatEvidence array{authority: 'hmrc-public-vat', source_url: string, retrieved: string, hmrc: array{vat_number: string, registered_name: string, checked_at_display: string, company_number: string, company_name: string, company_type: 'Public limited Company'|'Private limited Company', company_url: string, company_retrieved: string, valid: true, observed_at: string}}
 * @phpstan-type CraGstHstEvidence array{authority: 'cra-simplified-gst-hst', source_url: string, retrieved: string, cra: array{account_number: string, legal_name: string, effective_registration_date: string, effective_deregistration_date: string|null, recorded_status: 'deregistered'|'listed-without-deregistration-date', company_abn: string, company_name: string, company_type: 'Australian Private Company', company_url: string, company_retrieved: string, registration_context: 'simplified', ordinary_registration_status: 'not-observed', observed_at: string}}
 * @phpstan-type GleifRecordEvidence array{authority:string,source_url:string,retrieved:string,gleif:array<string,string>}
 * @phpstan-type IsinInstrumentEvidence array{authority:string,publisher:string,source_url:string,retrieved:string,instrument:array<string,string>}
 * @phpstan-type InseeRecordEvidence array{authority:string,source_url:string,retrieved:string,insee:array<string,string>}
 * @phpstan-type Evidence ViesEvidence|BrregEvidence|BfsVatEvidence|HmrcVatEvidence|CraGstHstEvidence|GleifRecordEvidence|IsinInstrumentEvidence|InseeRecordEvidence
 */
final class RealityCorpus implements JsonSerializable
{
    public const EXPECT_ISSUED = 'issued';

    /**
     * The authority published these as correctly-formed identifiers of this
     * type while stating they are assigned to nobody.
     *
     * Skatteverket publishes its test numbers
     * saying "Personnumret är rätt definitionsmässigt, där kontrollsiffran
     * exempelvis stämmer, men det kommer aldrig att användas till riktiga
     * personer" and "Skatteverket spärrar alla nummer som tas fram som
     * testpersonnummer" — correct by construction, permanently blocked from
     * assignment. A successful replay establishes structural compatibility.
     */
    public const EXPECT_WELL_FORMED = 'well_formed';

    public const EXPECT_STRUCTURALLY_INVALID = 'structurally_invalid';

    /** The expectations under which the validator must ACCEPT every value. */
    public const MUST_ACCEPT = [self::EXPECT_ISSUED, self::EXPECT_WELL_FORMED];

    /**
     * @param  class-string  $identifier
     * @param  array<string, scalar|null>  $source
     * @param  list<string>  $values
     * @param  array<string, Evidence>  $evidence  optional per-value record of where each value was found, keyed by value
     */
    public function __construct(
        public readonly string $identifier,
        public readonly ?string $country,
        public readonly string $expectation,
        public readonly array $source,
        public readonly array $values,
        public readonly ?string $file = null,
        public readonly array $evidence = [],
        public readonly ?string $scheme = null,
    ) {
        if (! in_array($expectation, [self::EXPECT_ISSUED, self::EXPECT_WELL_FORMED, self::EXPECT_STRUCTURALLY_INVALID], true)) {
            throw new RuntimeException(sprintf('Unknown reality expectation: %s', $expectation));
        }

        $this->assertUsable();
    }

    /**
     * The fields the replay acts on must mean something: a corpus with no values
     * checks nothing, one naming an unregistered type tests nothing, and the
     * country is the member state the live check asks VIES about.
     */
    private function assertUsable(): void
    {
        $where = $this->file === null ? $this->identifier : basename($this->file);

        if ($this->values === []) {
            throw new RuntimeException(sprintf(
                'Reality corpus %s carries no values. A corpus that checks nothing reports OK, which is the failure this harness exists to catch.',
                $where,
            ));
        }

        $entry = null;
        foreach (Registry::all() as $candidate) {
            if ($candidate['class'] === $this->identifier) {
                $entry = $candidate;

                break;
            }
        }

        if ($entry === null) {
            throw new RuntimeException(sprintf(
                'Reality corpus %s names "%s", which is not a registered number type. A corpus about nothing evidences nothing.',
                $where,
                $this->identifier,
            ));
        }

        if ($this->scheme !== ($entry['scheme'] ?? null)
            || ($this->scheme !== null && ($this->scheme !== 'global' || $this->country !== null))) {
            throw new RuntimeException('Reality corpus scheme must match its registered global identity with no national jurisdiction.');
        }

        if ($this->scheme === null && ($this->country === null || Iso::tryFrom($this->country) === null)) {
            throw new RuntimeException(sprintf(
                'Reality corpus %s declares country "%s", which is not an ISO 3166-1 country. The field is used to address the authority (VIES is asked about country %s), so an invented code silently probes nobody.',
                $where,
                $this->country,
                $this->country,
            ));
        }

        if ($this->country !== $entry['iso']) {
            throw new RuntimeException(sprintf(
                'Reality corpus %s declares country "%s" for %s, which the registry says is issued by "%s". An authority can only vouch for identifiers it issues.',
                $where,
                $this->country,
                $this->identifier,
                $entry['iso'],
            ));
        }

        $this->assertNoNaturalPersonFormCommitted($where);
        $this->assertBrregCorpus($where);
        $this->assertBfsVatCorpus($where);
        $this->assertHmrcVatCorpus($where);
        $this->assertCraGstHstCorpus($where);
        GleifEvidence::assertCorpus($this);
        IsinEvidence::assertCorpus($this);
        InseeEvidence::assertCorpus($this);
    }

    /**
     * A privacy content-filter, on the load path — not only where the corpus is
     * built.
     *
     * `bin/reality-check --refresh-lt` filters VMI's taxpayer register to the
     * nine-digit form before writing anything for review, warning in those words
     * that "twelve-digit codes may belong to natural persons and must NOT be
     * committed". Nothing re-checked that on the way back IN: `load()` applied
     * no content predicate, so a twelve-digit LT code that reached a committed
     * corpus by any route would replay, and be probed live, unremarked.
     *
     * The Lithuanian VAT number is nine digits for legal entities and twelve for
     * temporarily-registered payers and natural persons (`src/LT/Vat.php`, VAT number (PVM mokėtojo kodas)).
     * The committed corpus is legal entities only, by its own `personal_data`;
     * this makes that a checked invariant rather than a described intention. It
     * is keyed on the identifier because the twelve-digit natural-person form is
     * a fact about `LT\Vat` specifically, not a shape shared across types.
     */
    private function assertNoNaturalPersonFormCommitted(string $where): void
    {
        if ($this->identifier !== 'Stdnum\\LT\\Vat') {
            return;
        }

        foreach ($this->values as $value) {
            if (strlen(preg_replace('/\D/', '', $value) ?? $value) === 12) {
                throw new RuntimeException(sprintf(
                    'Reality corpus %s carries the twelve-digit Lithuanian VAT form, which may belong to a natural person and must never be committed (bin/reality-check --refresh-lt filters it out for exactly this reason; VAT number (PVM mokėtojo kodas)). Commit only the nine-digit legal-entity form.',
                    $where,
                ));
            }
        }
    }

    public static function load(string $file): self
    {
        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new RuntimeException(sprintf('Unable to read reality corpus: %s', $file));
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException(sprintf('Reality corpus must be a JSON object: %s', $file));
        }

        foreach (['identifier', 'country', 'expectation', 'source', 'values'] as $key) {
            if (! array_key_exists($key, $decoded)) {
                throw new RuntimeException(sprintf('Reality corpus %s is missing "%s".', $file, $key));
            }
        }

        /** @var class-string $identifier */
        $identifier = self::asString($decoded['identifier'], 'identifier', $file);
        /** @var array<string, scalar|null> $source */
        $source = is_array($decoded['source']) ? $decoded['source'] : [];

        $values = [];
        foreach (is_array($decoded['values']) ? $decoded['values'] : [] as $index => $value) {
            $values[] = self::asString($value, sprintf('values[%s]', (string) $index), $file);
        }

        return new self(
            $identifier,
            $decoded['country'] === null ? null : self::asString($decoded['country'], 'country', $file),
            self::asString($decoded['expectation'], 'expectation', $file),
            $source,
            $values,
            $file,
            self::evidenceFrom($decoded['evidence'] ?? [], $file),
            array_key_exists('scheme', $decoded) ? self::asString($decoded['scheme'], 'scheme', $file) : null,
        );
    }

    /**
     * @return array<string, Evidence>
     */
    private static function evidenceFrom(mixed $raw, string $file): array
    {
        if (! is_array($raw)) {
            throw new RuntimeException(sprintf('Reality corpus %s: "evidence" must be an object keyed by value.', $file));
        }

        $evidence = [];
        foreach ($raw as $value => $row) {
            $value = (string) $value;
            if (! is_array($row)) {
                throw new RuntimeException(sprintf('Reality corpus %s: evidence for %s must be an object.', $file, $value));
            }
            if (array_key_exists('insee', $row) || ($row['authority'] ?? null) === 'insee-sirene-public') {
                $evidence[$value] = InseeEvidence::record($value, $row);

                continue;
            }
            if (array_key_exists('gleif', $row) || ($row['authority'] ?? null) === 'gleif') {
                $evidence[$value] = GleifEvidence::record($value, $row);

                continue;
            }
            if (array_key_exists('instrument', $row) || ($row['authority'] ?? null) === 'isin-public-instrument') {
                $evidence[$value] = IsinEvidence::record($value, $row);

                continue;
            }
            if (array_key_exists('cra', $row) || ($row['authority'] ?? null) === 'cra-simplified-gst-hst') {
                $evidence[$value] = self::craGstHstEvidence($value, $row, $file);

                continue;
            }
            if (array_key_exists('hmrc', $row) || ($row['authority'] ?? null) === 'hmrc-public-vat') {
                $evidence[$value] = self::hmrcVatEvidence($value, $row, $file);

                continue;
            }
            if (array_key_exists('bfs', $row) || ($row['authority'] ?? null) === 'bfs-vat') {
                $evidence[$value] = self::bfsVatEvidence($value, $row, $file);

                continue;
            }
            if (array_key_exists('brreg', $row) || array_key_exists('authority', $row)) {
                $evidence[$value] = self::brregEvidence($value, $row, $file);

                continue;
            }
            $vies = $row['vies'] ?? null;
            if (! is_array($vies)) {
                throw new RuntimeException(sprintf('Reality corpus %s: evidence for %s records no "vies" reply.', $file, $value));
            }
            $reply = [];
            foreach ($vies as $key => $field) {
                if (! is_scalar($field) && $field !== null) {
                    throw new RuntimeException(sprintf('Reality corpus %s: evidence for %s has a non-scalar vies.%s.', $file, $value, (string) $key));
                }
                $reply[(string) $key] = $field;
            }

            $entry = [
                'source_url' => self::asString($row['source_url'] ?? null, "evidence[{$value}].source_url", $file),
                'retrieved' => self::asString($row['retrieved'] ?? null, "evidence[{$value}].retrieved", $file),
                'vies' => $reply,
            ];
            if (array_key_exists('note', $row)) {
                $entry['note'] = self::asString($row['note'], "evidence[{$value}].note", $file);
            }
            $evidence[$value] = $entry;
        }

        return $evidence;
    }

    /** Validate the disjoint corporate authority variant on every entry path. */
    private function assertBrregCorpus(string $where): void
    {
        if ($this->identifier !== 'Stdnum\\NO\\Vat') {
            foreach ($this->evidence as $row) {
                if (array_key_exists('brreg', $row)) {
                    throw new RuntimeException('Brreg VAT evidence requires the Norwegian VAT identifier.');
                }
            }

            return;
        }

        if ($this->expectation !== self::EXPECT_ISSUED || $this->country !== 'NO') {
            throw new RuntimeException('Brreg VAT evidence requires issued Norwegian observations.');
        }
        foreach ([
            'authority' => 'Brønnøysundregistrene',
            'endpoint' => 'https://data.brreg.no/enhetsregisteret/api/enheter',
            'api_media_type' => 'application/vnd.brreg.enhetsregisteret.enhet.v2+json;charset=UTF-8',
            'licence' => 'NLOD-2.0',
            'licence_url' => 'https://data.norge.no/nlod/no/2.0',
        ] as $field => $expected) {
            if (($this->source[$field] ?? null) !== $expected) {
                throw new RuntimeException(sprintf('Reality corpus %s: invalid Brreg source.%s.', $where, $field));
            }
        }
        foreach (['attribution', 'modifications', 'personal_data'] as $field) {
            if (! is_string($this->source[$field] ?? null) || trim($this->source[$field]) === '') {
                throw new RuntimeException(sprintf('Reality corpus %s: missing Brreg source.%s.', $where, $field));
            }
        }
        self::utcTimestamp($this->source['retrieved'] ?? null, $where);
        if (count(array_unique($this->values)) !== count($this->values)
            || count($this->evidence) !== count($this->values)
            || array_diff($this->values, array_keys($this->evidence)) !== []) {
            throw new RuntimeException(sprintf('Reality corpus %s: Brreg records must correspond one to one to unique canonical values.', $where));
        }
        foreach ($this->values as $value) {
            self::brregEvidence($value, $this->evidence[$value], $where);
        }
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return BrregEvidence
     */
    private static function brregEvidence(string $value, array $row, string $file): array
    {
        $bad = static function () use ($file): never {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid or mixed Brreg corporate VAT evidence.', $file));
        };
        $record = $row['brreg'] ?? null;
        if (($row['authority'] ?? null) !== 'brreg' || array_key_exists('vies', $row) || ! is_array($record)
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'brreg']) !== []
            || array_diff(array_keys($record), ['organisasjonsnummer', 'organisasjonsform', 'registrertIMvaregisteret', 'observed_at']) !== []
            || ! is_string($record['organisasjonsnummer'] ?? null)
            || preg_match('/\A[0-9]{9}\z/D', $record['organisasjonsnummer']) !== 1
            || ! \Stdnum\NO\Organisasjonsnummer::isValid($record['organisasjonsnummer'])
            || $value !== $record['organisasjonsnummer'].'MVA'
            || ! in_array($record['organisasjonsform'] ?? null, ['AS', 'ASA'], true)
            || ($record['registrertIMvaregisteret'] ?? null) !== true
            || ($row['source_url'] ?? null) !== 'https://data.brreg.no/enhetsregisteret/api/enheter/'.$record['organisasjonsnummer']) {
            $bad();
        }
        self::utcTimestamp($row['retrieved'] ?? null, $file);
        if (($record['observed_at'] ?? null) !== $row['retrieved']) {
            $bad();
        }

        return [
            'authority' => 'brreg',
            'source_url' => self::asString($row['source_url'], 'Brreg source URL', $file),
            'retrieved' => self::asString($row['retrieved'], 'Brreg retrieval timestamp', $file),
            'brreg' => [
                'organisasjonsnummer' => $record['organisasjonsnummer'],
                'organisasjonsform' => $record['organisasjonsform'],
                'registrertIMvaregisteret' => true,
                'observed_at' => self::asString($record['observed_at'], 'Brreg observation timestamp', $file),
            ],
        ];
    }

    private static function utcTimestamp(mixed $value, string $file): void
    {
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?Z\z/D', $value) !== 1) {
            throw new RuntimeException(sprintf('Reality corpus %s: Brreg observation must be a UTC timestamp.', $file));
        }
        $normalized = str_contains($value, '.') ? substr($value, 0, 20).str_pad(substr($value, 20, -1), 6, '0').'Z' : substr($value, 0, -1).'.000000Z';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $normalized, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s.u\Z') !== $normalized) {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid Brreg observation timestamp.', $file));
        }
    }

    /** Validate the disjoint, dated corporate VAT publication on every entry path. */
    private function assertBfsVatCorpus(string $where): void
    {
        if ($this->identifier !== 'Stdnum\\CH\\Vat') {
            foreach ($this->evidence as $row) {
                if (array_key_exists('bfs', $row)) {
                    throw new RuntimeException('BFS VAT evidence requires the Swiss VAT identifier.');
                }
            }

            return;
        }
        if ($this->expectation !== self::EXPECT_ISSUED || $this->country !== 'CH'
            || ($this->source['authority'] ?? null) !== 'Swiss Federal Statistical Office (BFS), public UID register; VAT data supplied by ESTV'
            || ($this->source['endpoint'] ?? null) !== 'https://www.uid.admin.ch/'
            || array_key_exists('licence', $this->source)) {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid BFS VAT source or observation scope.', $where));
        }
        foreach (['attribution', 'reuse_basis', 'modifications', 'personal_data'] as $field) {
            if (! is_string($this->source[$field] ?? null) || trim($this->source[$field]) === '') {
                throw new RuntimeException(sprintf('Reality corpus %s: missing BFS source.%s.', $where, $field));
            }
        }
        self::utcTimestamp($this->source['retrieved'] ?? null, $where);
        if (count(array_unique($this->values)) !== count($this->values)
            || count($this->evidence) !== count($this->values)
            || array_diff($this->values, array_keys($this->evidence)) !== []) {
            throw new RuntimeException(sprintf('Reality corpus %s: BFS VAT records must correspond one to one to unique canonical values.', $where));
        }
        foreach ($this->values as $value) {
            self::bfsVatEvidence($value, $this->evidence[$value], $where);
        }
    }

    /**
     * The observed VAT number, rather than the holder's UID, establishes the
     * corpus value. BFS documents branch/group cases where the two differ.
     *
     * @param  array<array-key, mixed>  $row
     * @return BfsVatEvidence
     */
    private static function bfsVatEvidence(string $value, array $row, string $file): array
    {
        $bad = static function () use ($file): never {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid or mixed BFS corporate VAT evidence.', $file));
        };
        $record = $row['bfs'] ?? null;
        if (($row['authority'] ?? null) !== 'bfs-vat' || ! is_array($record)
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'bfs']) !== []
            || array_diff(array_keys($record), ['uid', 'name', 'legal_form', 'vat_number', 'vat_status', 'observed_at']) !== []
            || ! is_string($record['uid'] ?? null) || preg_match('/\ACHE[0-9]{9}\z/D', $record['uid']) !== 1
            || ! \Stdnum\CH\Uid::isValid($record['uid'])
            || ! is_string($record['name'] ?? null) || trim($record['name']) === ''
            || ! in_array($record['legal_form'] ?? null, ['0106 - Aktiengesellschaft (AG)', '0117 - Institut des öffentlichen Rechts'], true)
            || ($record['vat_status'] ?? null) !== 'Aktiv'
            || ! is_string($record['vat_number'] ?? null)
            || preg_match('/\ACHE-[0-9]{3}\.[0-9]{3}\.[0-9]{3} MWST\z/D', $record['vat_number']) !== 1
            || $value !== str_replace(['-', '.', ' '], '', $record['vat_number'])
            || ! \Stdnum\CH\Uid::isValid(substr($value, 0, 12))
            || ($row['source_url'] ?? null) !== 'https://www.uid.admin.ch/Detail.aspx?uid_id='.$record['uid'].'&lang=de') {
            $bad();
        }
        self::utcTimestamp($row['retrieved'] ?? null, $file);
        if (($record['observed_at'] ?? null) !== $row['retrieved']) {
            $bad();
        }

        return [
            'authority' => 'bfs-vat',
            'source_url' => self::asString($row['source_url'], 'BFS source URL', $file),
            'retrieved' => self::asString($row['retrieved'], 'BFS retrieval timestamp', $file),
            'bfs' => [
                'uid' => $record['uid'], 'name' => $record['name'], 'legal_form' => $record['legal_form'],
                'vat_number' => $record['vat_number'], 'vat_status' => 'Aktiv',
                'observed_at' => self::asString($record['observed_at'], 'BFS observation timestamp', $file),
            ],
        ];
    }

    /** Public HTML evidence is separate from both restricted APIs and VIES. */
    private function assertHmrcVatCorpus(string $where): void
    {
        if ($this->identifier !== 'Stdnum\\GB\\Vat') {
            foreach ($this->evidence as $row) {
                if (array_key_exists('hmrc', $row)) {
                    throw new RuntimeException('HMRC VAT evidence requires the scoped GB VAT identifier.');
                }
            }

            return;
        }
        if ($this->expectation !== self::EXPECT_ISSUED || $this->country !== 'GB'
            || ($this->source['authority'] ?? null) !== 'HM Revenue & Customs (HMRC), public Check a UK VAT number service'
            || ($this->source['endpoint'] ?? null) !== 'https://www.tax.service.gov.uk/check-vat-number/enter-vat-details'
            || ($this->source['method'] ?? null) !== 'public HTML form; unverified search; no requester VAT or authentication'
            || array_key_exists('licence', $this->source)) {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid public HMRC source or observation scope.', $where));
        }
        foreach (['attribution', 'reuse_basis', 'modifications', 'personal_data'] as $field) {
            if (! is_string($this->source[$field] ?? null) || trim($this->source[$field]) === '') {
                throw new RuntimeException(sprintf('Reality corpus %s: missing HMRC source.%s.', $where, $field));
            }
        }
        self::utcTimestamp($this->source['retrieved'] ?? null, $where);
        if (count(array_unique($this->values)) !== count($this->values)
            || count($this->evidence) !== count($this->values)
            || array_diff($this->values, array_keys($this->evidence)) !== []) {
            throw new RuntimeException(sprintf('Reality corpus %s: HMRC records must correspond one to one to unique canonical values.', $where));
        }
        $latest = null;
        foreach ($this->values as $value) {
            self::hmrcVatEvidence($value, $this->evidence[$value], $where);
            $observed = new \DateTimeImmutable($this->evidence[$value]['retrieved']);
            if ($latest === null || $observed > $latest) {
                $latest = $observed;
            }
        }
        if ($latest === null || new \DateTimeImmutable(self::asString($this->source['retrieved'], 'HMRC source timestamp', $where)) != $latest) {
            throw new RuntimeException(sprintf('Reality corpus %s: HMRC source observation must equal the latest retained result.', $where));
        }
    }

    /**
     * Corporate form is read separately from Companies House. HMRC supplies
     * VAT status/holder name, not company form or a unique company identifier.
     * LTD/LIMITED spelling correspondence is explicit; no address is retained.
     *
     * @param  array<array-key, mixed>  $row
     * @return HmrcVatEvidence
     */
    private static function hmrcVatEvidence(string $value, array $row, string $file): array
    {
        $bad = static function () use ($file): never {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid or mixed public HMRC corporate VAT evidence.', $file));
        };
        $record = $row['hmrc'] ?? null;
        if (($row['authority'] ?? null) !== 'hmrc-public-vat' || ! is_array($record)
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'hmrc']) !== []
            || array_diff(array_keys($record), ['vat_number', 'registered_name', 'checked_at_display', 'company_number', 'company_name', 'company_type', 'company_url', 'company_retrieved', 'valid', 'observed_at']) !== []
            || ! is_string($record['vat_number'] ?? null) || preg_match('/\A[0-9]{9}\z/D', $record['vat_number']) !== 1
            || $value !== 'GB'.$record['vat_number'] || ($record['valid'] ?? null) !== true
            || ! is_string($record['registered_name'] ?? null) || trim($record['registered_name']) === ''
            || ! is_string($record['company_name'] ?? null) || trim($record['company_name']) === ''
            || ! in_array($record['company_type'] ?? null, ['Public limited Company', 'Private limited Company'], true)
            || ! is_string($record['company_number'] ?? null) || preg_match('/\A[0-9]{8}\z/D', $record['company_number']) !== 1
            || ($record['company_url'] ?? null) !== 'https://find-and-update.company-information.service.gov.uk/company/'.$record['company_number']
            || ! is_string($record['checked_at_display'] ?? null) || trim($record['checked_at_display']) === ''
            || ($row['source_url'] ?? null) !== 'https://www.tax.service.gov.uk/check-vat-number/known') {
            $bad();
        }
        $suffix = $record['company_type'] === 'Public limited Company' ? '/\A.+ PLC\z/D' : '/\A.+ (?:LTD|LIMITED)\z/D';
        if (preg_match($suffix, $record['registered_name']) !== 1 || preg_match($suffix, $record['company_name']) !== 1
            || preg_replace('/ (?:LTD|LIMITED)\z/D', '', $record['registered_name']) !== preg_replace('/ (?:LTD|LIMITED)\z/D', '', $record['company_name'])) {
            $bad();
        }
        self::utcTimestamp($row['retrieved'] ?? null, $file);
        self::utcTimestamp($record['company_retrieved'] ?? null, $file);
        if (($record['observed_at'] ?? null) !== $row['retrieved']) {
            $bad();
        }
        // The public service may return a previously completed search. Preserve
        // its minute separately, while refusing a future or different-day result
        // in this qualified same-day corporate observation variant.
        $searched = self::hmrcSearchTime($record['checked_at_display'], $file);
        $retrieved = new \DateTimeImmutable(self::asString($row['retrieved'], 'HMRC retrieval timestamp', $file));
        if ($searched > $retrieved || $searched->format('Y-m-d') !== $retrieved->format('Y-m-d')
            || new \DateTimeImmutable(self::asString($record['company_retrieved'], 'Company retrieval timestamp', $file)) > $retrieved) {
            $bad();
        }

        return [
            'authority' => 'hmrc-public-vat',
            'source_url' => self::asString($row['source_url'], 'HMRC public source URL', $file),
            'retrieved' => self::asString($row['retrieved'], 'HMRC retrieval timestamp', $file),
            'hmrc' => [
                'vat_number' => $record['vat_number'], 'registered_name' => $record['registered_name'],
                'checked_at_display' => $record['checked_at_display'], 'company_number' => $record['company_number'],
                'company_name' => $record['company_name'], 'company_type' => $record['company_type'],
                'company_url' => $record['company_url'],
                'company_retrieved' => self::asString($record['company_retrieved'], 'Company retrieval timestamp', $file),
                'valid' => true, 'observed_at' => self::asString($record['observed_at'], 'HMRC observation timestamp', $file),
            ],
        ];
    }

    /** The displayed minute is source data, distinct from HTTP retrieval UTC. */
    private static function hmrcSearchTime(mixed $value, string $file): \DateTimeImmutable
    {
        $invalid = static function () use ($file): never {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid public HMRC displayed search time.', $file));
        };
        if (! is_string($value)
            || preg_match('/\ASearch completed on ([0-9]{1,2} [A-Z][a-z]+ [0-9]{4} at [0-9]{1,2}:[0-9]{2}[ap]m) \(GMT\)\.\z/D', $value, $parts) !== 1) {
            $invalid();
        }
        $format = 'j F Y \\a\\t g:ia';
        $date = \DateTimeImmutable::createFromFormat('!'.$format, $parts[1], new \DateTimeZone('UTC'));
        if ($date === false || $date->format($format) !== $parts[1]) {
            $invalid();
        }

        return $date;
    }

    /** CRA full-account issuance is offline, dated and separate from normal registration. */
    private function assertCraGstHstCorpus(string $where): void
    {
        if ($this->identifier !== 'Stdnum\\CA\\GstHst') {
            foreach ($this->evidence as $row) {
                if (array_key_exists('cra', $row)) {
                    throw new RuntimeException('CRA GST/HST evidence requires the complete Canadian program-account identifier.');
                }
            }

            return;
        }
        if ($this->expectation !== self::EXPECT_ISSUED || $this->country !== 'CA'
            || ($this->source['authority'] ?? null) !== 'Canada Revenue Agency (CRA), public simplified GST/HST registry'
            || ($this->source['endpoint'] ?? null) !== 'https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses/digital-economy-gsthst/confirming-simplified-gst-hst-account-number.html'
            || ($this->source['method'] ?? null) !== 'bounded public HTML observation; no account query or authentication'
            || ($this->source['registry_updated'] ?? null) !== '2026-11-03'
            || ($this->source['page_modified'] ?? null) !== '2026-11-04'
            || ($this->source['registration_context'] ?? null) !== 'simplified'
            || array_key_exists('licence', $this->source)) {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid CRA source, version or observation scope.', $where));
        }
        foreach (['attribution', 'reuse_basis', 'modifications', 'personal_data'] as $field) {
            if (! is_string($this->source[$field] ?? null) || trim($this->source[$field]) === '') {
                throw new RuntimeException(sprintf('Reality corpus %s: missing CRA source.%s.', $where, $field));
            }
        }
        self::utcTimestamp($this->source['retrieved'] ?? null, $where);
        if (count($this->values) !== 4 || count(array_unique($this->values)) !== count($this->values)
            || count($this->evidence) !== count($this->values)
            || array_diff($this->values, array_keys($this->evidence)) !== []) {
            throw new RuntimeException(sprintf('Reality corpus %s: all four unique fixed CRA account observations required.', $where));
        }
        $latest = null;
        foreach ($this->values as $value) {
            self::craGstHstEvidence($value, $this->evidence[$value], $where);
            $observed = new \DateTimeImmutable($this->evidence[$value]['retrieved']);
            if ($latest === null || $observed > $latest) {
                $latest = $observed;
            }
        }
        if (new \DateTimeImmutable(self::asString($this->source['retrieved'], 'CRA source timestamp', $where)) != $latest) {
            throw new RuntimeException(sprintf('Reality corpus %s: CRA source observation must equal the latest retained result.', $where));
        }
    }

    /**
     * Corporate form is separately observed in ABR. No suffix inference or
     * ordinary registration status is accepted from the simplified registry.
     *
     * @param  array<array-key, mixed>  $row
     * @return CraGstHstEvidence
     */
    private static function craGstHstEvidence(string $value, array $row, string $file): array
    {
        $bad = static function () use ($file): never {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid, mixed or misdated full CRA account evidence.', $file));
        };
        $keys = ['account_number', 'legal_name', 'effective_registration_date', 'effective_deregistration_date', 'recorded_status', 'company_abn', 'company_name', 'company_type', 'company_url', 'company_retrieved', 'registration_context', 'ordinary_registration_status', 'observed_at'];
        $record = $row['cra'] ?? null;
        if (($row['authority'] ?? null) !== 'cra-simplified-gst-hst' || ! is_array($record)
            || array_diff(array_keys($row), ['authority', 'source_url', 'retrieved', 'cra']) !== []
            || array_diff(array_keys($record), $keys) !== [] || array_diff($keys, array_keys($record)) !== []
            || ! is_string($record['account_number'] ?? null) || preg_match('/\A[0-9]{9}RT[0-9]{4}\z/D', $record['account_number']) !== 1
            || $value !== $record['account_number']
            || ($record['registration_context'] ?? null) !== 'simplified'
            || ($record['ordinary_registration_status'] ?? null) !== 'not-observed'
            || ! is_string($record['legal_name'] ?? null) || trim($record['legal_name']) === ''
            || ! is_string($record['company_name'] ?? null) || strtoupper($record['legal_name']) !== $record['company_name']
            || ($record['company_type'] ?? null) !== 'Australian Private Company'
            || ! is_string($record['company_abn'] ?? null) || preg_match('/\A[0-9]{11}\z/D', $record['company_abn']) !== 1
            || ($record['company_url'] ?? null) !== 'https://abr.business.gov.au/ABN/View?abn='.$record['company_abn']
            || ($row['source_url'] ?? null) !== 'https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses/digital-economy-gsthst/confirming-simplified-gst-hst-account-number.html') {
            $bad();
        }
        self::utcTimestamp($row['retrieved'] ?? null, $file);
        self::utcTimestamp($record['company_retrieved'] ?? null, $file);
        if (($record['observed_at'] ?? null) !== $row['retrieved']) {
            $bad();
        }
        $registered = self::craCalendarDate($record['effective_registration_date'] ?? null, $file);
        $deregistered = $record['effective_deregistration_date'] === null ? null : self::craCalendarDate($record['effective_deregistration_date'], $file);
        $observed = new \DateTimeImmutable(self::asString($row['retrieved'], 'CRA retrieval timestamp', $file));
        $companyObserved = new \DateTimeImmutable(self::asString($record['company_retrieved'], 'ABR retrieval timestamp', $file));
        if ($registered > $observed || $observed->format('Y-m-d') < '2026-11-04'
            || $companyObserved < $observed || $companyObserved->format('Y-m-d') !== $observed->format('Y-m-d')
            || ($record['recorded_status'] ?? null) !== ($deregistered === null ? 'listed-without-deregistration-date' : 'deregistered')
            || ($deregistered !== null && ($deregistered < $registered || $deregistered >= $observed))) {
            $bad();
        }

        return [
            'authority' => 'cra-simplified-gst-hst',
            'source_url' => self::asString($row['source_url'], 'CRA source URL', $file),
            'retrieved' => self::asString($row['retrieved'], 'CRA retrieval timestamp', $file),
            'cra' => [
                'account_number' => $record['account_number'], 'legal_name' => $record['legal_name'],
                'effective_registration_date' => $registered->format('Y-m-d'),
                'effective_deregistration_date' => $deregistered?->format('Y-m-d'),
                'recorded_status' => $record['recorded_status'], 'company_abn' => $record['company_abn'],
                'company_name' => $record['company_name'], 'company_type' => 'Australian Private Company',
                'company_url' => $record['company_url'], 'company_retrieved' => self::asString($record['company_retrieved'], 'ABR retrieval timestamp', $file),
                'registration_context' => 'simplified', 'ordinary_registration_status' => 'not-observed',
                'observed_at' => self::asString($record['observed_at'], 'CRA observation timestamp', $file),
            ],
        ];
    }

    private static function craCalendarDate(mixed $value, string $file): \DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value) !== 1) {
            throw new RuntimeException(sprintf('Reality corpus %s: complete CRA effective date required.', $file));
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException(sprintf('Reality corpus %s: invalid CRA effective calendar date.', $file));
        }

        return $date;
    }

    /**
     * Every committed corpus, in a stable order.
     *
     * @return list<self>
     */
    public static function all(?string $directory = null): array
    {
        $directory ??= __DIR__.'/corpora';
        $files = glob(rtrim($directory, '/\\').'/*.json');
        if ($files === false) {
            return [];
        }

        sort($files);

        return array_map(self::load(...), $files);
    }

    /**
     * The corpora whose identifier is a registered type of a given {@see Kind}
     * facet — the only correct way to ask "every VAT corpus".
     *
     * Selecting by spelling instead (`str_contains($corpus->identifier, '\Vat')`)
     * is what kept `Stdnum\IT\PartitaIva\PartitaIva` out of the live VIES gate
     * altogether: Italy's VAT number is a `Kind::Vat` type whose class is not
     * spelled `Vat`, so 26 of the 27 national VAT corpora were probed, and the
     * one that was not looked exactly like the ones that were. The registry is
     * the only thing that knows what a VAT number is; a class name only knows
     * how somebody typed it.
     *
     * @param  list<self>  $corpora
     * @return list<self>
     */
    public static function ofKind(Kind $kind, array $corpora): array
    {
        $classes = [];
        foreach (Registry::byKind($kind) as $entry) {
            $classes[$entry['class']] = true;
        }

        return array_values(array_filter(
            $corpora,
            static fn (self $corpus): bool => isset($classes[$corpus->identifier]),
        ));
    }

    /**
     * Every committed corpus for one identifier, looked up by the class itself
     * rather than by a filename spelling.
     *
     * @param  class-string  $identifier
     * @param  list<self>|null  $corpora  defaults to every committed corpus
     * @return list<self>
     */
    public static function forIdentifier(string $identifier, ?array $corpora = null): array
    {
        return array_values(array_filter(
            $corpora ?? self::all(),
            static fn (self $corpus): bool => $corpus->identifier === $identifier,
        ));
    }

    /**
     * A corpus is evidence, so a malformed one must fail loudly rather than be
     * coerced into something that happens to parse.
     */
    private static function asString(mixed $value, string $field, string $file): string
    {
        if (! is_string($value)) {
            throw new RuntimeException(sprintf('Reality corpus %s: "%s" must be a string.', $file, $field));
        }

        return $value;
    }

    public function write(string $file): void
    {
        $json = json_encode($this, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($file, $json) !== strlen($json)) {
            throw new \RuntimeException("could not write {$file}");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'identifier' => $this->identifier,
            'country' => $this->country,
            'expectation' => $this->expectation,
            'source' => $this->source,
            'values' => $this->values,
        ] + ($this->evidence === [] ? [] : ['evidence' => $this->evidence])
            + ($this->scheme === null ? [] : ['scheme' => $this->scheme]);
    }
}
