# Changelog

Changes follow [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed

- Link package users to the searchable catalogue and hosted documentation. Expand the IBAN, CNP, ISBN and Swiss AHV references with callable examples.
- Add worked guides to onboarding EU suppliers, importing identifiers from CSV and reproducing seeded test fixtures.
- Document 0.1.0 performance, memory and installed footprint with a reproducible Composer consumer benchmark.

### Fixed

- Romanian CNP age calculations and age-based validation now use the reference's local calendar date throughout the birthday. Omitting the reference still uses the current UTC day.
- Detection now honors the supplied reference date for Chinese resident identity cards, South Korean resident registration numbers, Mexican CURPs and Taiwanese tax codes.
- Romanian CNP validation accepts county code 47 without a historical birth-date cutoff. Inferred birth dates and detection confidence can change. County 48 retains its legacy acceptance rules, and native generation keeps its historical date limit for explicit 47 and 48. [Migration guidance](docs/reference/ro.md#migrating-county-code-handling-from-v010)

## [0.1.0] - 2026-12-03

### Added

- Validate, parse and format 606 standardized identifiers on 64-bit PHP 8.3, 8.4, 8.5 and 8.6. The core requires no third-party packages. [Identifier inventory](IDENTIFIERS.md)
- Inspect typed reasons for invalid input, normalize identifiers to canonical text and rank possible matches within an explicit country, region or kind.
- Generate deterministic test data for 594 identifiers with native Fakers. The inventory describes each generation domain and the 12 validator-only contracts.
- Use Laravel validation, Eloquent casts and HTTP resources, Symfony validation, Forms and Serializer, and Doctrine DBAL types. FakerPHP applications can register an optional provider.
- Read and store registered identifiers canonically through native PHP and framework integrations. Select a mask explicitly for display. Validation errors and diagnostic surfaces retain their input protections.
- Check eligible VAT registrations with an optional VIES client. Offline validators document their source rules, scope and known limitations. [Provenance register](PROVENANCE.md)
