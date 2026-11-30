# Estonian registry code expectations

The jurisdiction-supplied OECD Estonia TIN sheet names
the legal-person registration code and states eight numbers; current RIK REST
documentation names `registryCode` and describes the ordinary eight-digit
numeric representation. RIK's own published agency code `70000310` supplies a
bounded issued example without a live register request.

The tests exercise every decimal character at each of eight positions, zeros,
widths, ASCII trimming, invalid characters, safe typed errors and string APIs.
All final-digit variants and leading decimal digits are deliberately accepted:
the research did not acquire RIK's competent ordinary-code formation procedure,
an exhaustive historical domain, or its checksum exceptions. This is a documented
structural validator and checks eight ASCII digits. Its native Faker generates lexical examples.
No test treats broad lexical acceptance as registration or tax-register identity.

Maksukohustuslaste registri põhimäärus §59 has a separately issued code and a
7-3-1 control. Its rule does not source the commercial-register algorithm. Numeric
overlap cannot establish either issuing context. VAT and personal codes remain
separate identities. No generated number is sent to any authority.

```sh
php8.4 vendor/bin/pest tests/EE/Registrikood --parallel
python3 tests/EE/Registrikood/verify-faults.py --out=DISPOSABLE_DIRECTORY --php=php8.4
python3 tests/EE/Registrikood/build-issued.py --fetch --out=DISPOSABLE_DIRECTORY/issued.json
```

The fault controller loads an isolated class copy through an explicit Pest
bootstrap and verifies the path in each worker. Five defects exercise width,
ASCII `9`, leading zeros, masking and the input length bound before normalization.
Each must cause a behavioral assertion failure. After restoring the source,
the controller reruns the full test selection.

The issued-capture builder reads only RIK's official Contacts page and retains
only the agency code and source context. It never calls a register service.
The extractor is discriminated with a positive labelled specimen and missing
label, overlong code, duplicate code and wrong contact-context controls.

Sources, search scope, formation gaps, broader-acceptance costs and the
lexical generation limits are recorded in [ee registrikood provenance](../../../docs/reference/ee.md#ee-registrikood-provenance).
