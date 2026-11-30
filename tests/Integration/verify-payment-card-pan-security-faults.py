#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Prove focused PAN privacy regressions discriminate applied leaks in an isolated tree.

Reuses the established presentation-fault copy, mutation and JUnit instruments.
No application or dependency installation, remote lookup or main-tree mutation.
"""

import argparse
import importlib.util
import json
import os
from pathlib import Path
import shutil
import subprocess


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--tree', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--out', type=Path, required=True)
    parser.add_argument('--php', default='php8.5')
    parser.add_argument('--only', action='append', help='Run only the selected named check.')
    args = parser.parse_args()
    source, out = args.tree.resolve(), args.out.resolve()
    out.mkdir(parents=True, exist_ok=False)
    spec = importlib.util.spec_from_file_location('presentation_faults', source / 'tests/Integration/verify-presentation-faults.py')
    instrument = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(instrument)
    php = shutil.which(args.php)
    if php is None:
        raise RuntimeError('The requested PHP runtime is unavailable.')
    work = instrument.copy_tree(source, out / 'physical')
    shim = work / 'privacy-php-bin'
    shim.mkdir()
    (shim / 'php').symlink_to(php)
    environment = dict(os.environ, PATH=str(shim) + os.pathsep + os.environ['PATH'], COMPOSER_DISABLE_NETWORK='1')
    instrument.verify_source(php, work, work / 'src/Integration/IdentifierPresenter.php', environment)
    probe = r'''require 'vendor/autoload.php'; require 'tests/Integration/Fixtures/IdentifierSamples.php'; $paths=[]; foreach([Stdnum\Global\PaymentCardPan::class,Stdnum\Global\InvalidPaymentCardPanException::class,Stdnum\InvalidNumberException::class,Stdnum\Doctrine\Types\AbstractIdentifierType::class,Stdnum\Symfony\Form\DataTransformer\IdentifierToStringTransformer::class,Stdnum\Symfony\Serializer\IdentifierNormalizer::class] as $class) $paths[$class]=(new ReflectionClass($class))->getFileName(); echo json_encode(['classes'=>array_column(Stdnum\Registry\Registry::all(),'class'),'samples'=>array_keys(Stdnum\Tests\Integration\Fixtures\IdentifierSamples::all()),'paths'=>$paths],JSON_THROW_ON_ERROR);'''
    loaded = json.loads(subprocess.check_output([php, '-r', probe], cwd=work, env=environment, text=True))
    if loaded['classes'] != loaded['samples'] or not all(Path(path).is_relative_to(work / 'src') for path in loaded['paths'].values()):
        raise RuntimeError('The fault tree did not execute its own complete PAN sources.')
    originals = {}
    for folder in ['src', 'tests', 'resources']:
        for path in (work / folder).rglob('*'):
            if path.is_file() and '__pycache__' not in path.parts:
                relative = str(path.relative_to(work))
                if path.read_bytes() != (source / relative).read_bytes():
                    raise RuntimeError('Physical snapshot differs at ' + relative)
                originals[relative] = instrument.digest(path.read_bytes())
    (out / 'source-sha256.json').write_text(json.dumps(originals, indent=2) + '\n')
    pan = 'src/Global/PaymentCardPan.php'
    faults = [
        ('masked-json', pan, [('public function jsonSerialize(): string\n    {\n        return $this->format();', 'public function jsonSerialize(): string\n    {\n        return $this->format(PaymentCardPanFormat::Masked);')]),
        ('masked-string', pan, [('public function __toString(): string\n    {\n        return $this->format();', 'public function __toString(): string\n    {\n        return $this->format(PaymentCardPanFormat::Masked);')]),
        ('masked-default-format', pan, [('PaymentCardPanFormat $format = PaymentCardPanFormat::Raw', 'PaymentCardPanFormat $format = PaymentCardPanFormat::Masked')]),
        ('canonical-debug', pan, [("return ['pan' => $this->format(PaymentCardPanFormat::Masked)];", "return ['pan' => $this->compact()];")]),
        ('private-raw-export', pan, [('private SensitiveParameterValue $pan;', 'private string $pan;'), ('$this->pan = new SensitiveParameterValue($value);', '$this->pan = $value;'), ('$this->pan->getValue()', '$this->pan')]),
        ('raw-error-field', 'src/Global/InvalidPaymentCardPanException.php', [("return '[redacted]';", 'return $value;')]),
        ('inherited-error-hook-bypassed', 'src/InvalidNumberException.php', [('$this->value = $this->retainedInput($value);', '$this->value = Redact::label($value);')]),
        ('input-bearing-native-trace', pan, [('public function __construct(#[\\SensitiveParameter] string $value)', 'public function __construct(string $value)')]),
        ('masked-normalizer-default', 'src/Symfony/Serializer/IdentifierNormalizer.php', [("private string $defaultRepresentation = 'canonical'", "private string $defaultRepresentation = 'masked'")]),
        ('masked-presenter-default', 'src/Integration/IdentifierPresenter.php', [("string|UnitEnum $representation = 'canonical'", "string|UnitEnum $representation = 'masked'")]),
    ]
    if args.only:
        selected = set(args.only)
        if selected - {name for name, _, _ in faults}:
            parser.error('An unknown check was selected.')
        faults = [fault for fault in faults if fault[0] in selected]
    command = [php, 'vendor/bin/pest', 'tests/Integration/PaymentCardPanSecurityTest.php', '--parallel', '--processes=28', '--compact']
    rows = []
    for label, relative, replacements in faults:
        path = work / relative
        original = path.read_bytes()
        changed = original
        for before, after in replacements:
            text = changed.decode()
            expected = 3 if label == 'masked-presenter-default' else 1
            if text.count(before) != expected:
                raise RuntimeError('Fault target count changed: ' + label)
            changed = text.replace(before, after, 1).encode()
        if changed == original:
            raise RuntimeError('Fault was not constructed: ' + label)
        control = instrument.run(command, work, environment, out, label + '-control', 5, False)
        try:
            path.write_bytes(changed)
            if path.read_bytes() != changed or instrument.digest(changed) == instrument.digest(original):
                raise RuntimeError('Fault application readback failed: ' + label)
            red = instrument.run(command, work, environment, out, label + '-applied', 5, True)
        finally:
            path.write_bytes(original)
            if path.read_bytes() != original:
                raise RuntimeError('Exact restoration failed: ' + label)
        restored = instrument.run(command, work, environment, out, label + '-restored', 5, False)
        rows.append(dict(fault=label, path=relative, before_sha256=instrument.digest(original), applied_sha256=instrument.digest(changed), applied_readback=True, exact_restoration=True, control=control, red=red, restored=restored))
        (out / 'progress.json').write_text(json.dumps(rows, indent=2) + '\n')
    for relative, expected in originals.items():
        if instrument.digest((work / relative).read_bytes()) != expected:
            raise RuntimeError('Final physical source drift: ' + relative)
    result = dict(fault_count=len(rows), faults=rows, loaded_sources=loaded, exact_restoration=True, no_network=True, source_sha256=str(out / 'source-sha256.json'))
    (out / 'results.json').write_text(json.dumps(result, indent=2) + '\n')
    print(json.dumps(dict(faults_detected=len(rows), all_restored_exactly=True, results=str(out / 'results.json'))))


if __name__ == '__main__':
    main()
