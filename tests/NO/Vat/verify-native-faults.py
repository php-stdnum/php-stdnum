#!/usr/bin/env python3
# SPDX-License-Identifier: MIT
"""Discriminate Norwegian native/Faker faults in an own-source physical copy.

Usage: python3 tests/NO/Vat/verify-native-faults.py OUTPUT [--php=PHP]
       [--vendor=COMPATIBLE_VENDOR] --baseline-tree=SOURCE

Only disposable sources change. Each fault is applied/read back, must produce
actual assertion failures with positive test counts and no errors/skips, then
restores byte-for-byte and passes. The old organisation Faker's golden values
are read from the selected baseline tree with its own autoloader;
they are preservation observations, not formation specimens or issued evidence.
No authority requests are made.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import xml.etree.ElementTree as ET

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("output", type=Path)
parser.add_argument("--php", default=shutil.which("php8.5") or "php")
parser.add_argument("--vendor", type=Path)
parser.add_argument("--baseline-tree", type=Path, required=True, help="Independent physical comparison tree")
args = parser.parse_args()
repo = Path(__file__).resolve().parents[3]
baseline_tree = args.baseline_tree.resolve(strict=True)
if baseline_tree == repo:
    parser.error("Provide a distinct physical baseline tree")
out = args.output.resolve()
if out == repo or repo in out.parents:
    raise RuntimeError("Use a new output directory outside the repository.")
out.mkdir(parents=True, exist_ok=False)
tree = out / "physical"
shutil.copytree(repo, tree, ignore=shutil.ignore_patterns(
    ".git", "vendor", "build", "var", ".phpunit.cache", ".pest", "__pycache__"))
vendor = (args.vendor or repo / "vendor").resolve()
# Hard-linked third-party files retain physical own-tree loader paths. Sources
# below src/ and tests/ are independent ordinary copies and never hard linked.
shutil.copytree(vendor, tree / "vendor", symlinks=False, copy_function=os.link)
env = os.environ.copy()
runtime = out / "runtime"
runtime.mkdir()
(runtime / "php").symlink_to(Path(args.php).resolve())
env["PATH"] = str(runtime) + os.pathsep + env["PATH"]
own = json.loads(subprocess.check_output([
    args.php, "-r", 'require "vendor/autoload.php"; echo json_encode(array_map('
    'fn($c)=>(new ReflectionClass($c))->getFileName(),'
    '[Stdnum\\NO\\Vat::class,Stdnum\\NO\\Organisasjonsnummer::class,'
    'Stdnum\\NO\\Internal\\OrganisationCheckDigit::class]));'
], cwd=tree, env=env, text=True))
assert own == [str(tree / p) for p in ["src/NO/Vat.php", "src/NO/Organisasjonsnummer.php",
                                      "src/NO/Internal/OrganisationCheckDigit.php"]], own

# Observe a separately loaded baseline, including the generator's shared dependencies.
old_paths = ["src/NO/Organisasjonsnummer.php", "src/NO/Internal/OrganisationFaker.php",
             "src/NO/Internal/OrganisationCheckDigit.php", "src/Support/Fake.php",
             "src/Support/Random.php"]
old_hashes = {}
for name in old_paths:
    path = baseline_tree / name
    if path.resolve() != path or not path.is_file():
        raise RuntimeError("Missing or indirect baseline source: " + name)
    old_hashes[name] = hashlib.sha256(path.read_bytes()).hexdigest()
probe = r'''require 'vendor/autoload.php'; $rows=[]; $paths=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
foreach($paths as $path) {
    $class='Stdnum\\'.str_replace('/','\\',substr($path,4,-4));
    if((new ReflectionClass($class))->getFileName()!==getcwd().'/'.$path) throw new RuntimeException('Wrong baseline source');
}
foreach([...range(0,31),42,-42,PHP_INT_MIN,PHP_INT_MAX] as $seed) {
    $rows[]=['seed'=>$seed,'value'=>Stdnum\NO\Organisasjonsnummer::fake(seed:$seed,now:new DateTimeImmutable('2026-11-08'))->value()];
}
echo json_encode($rows,JSON_THROW_ON_ERROR);'''
golden = subprocess.check_output([args.php, "-r", probe, json.dumps(old_paths)], cwd=baseline_tree, env=env)
golden_rows = json.loads(golden)
assert len(golden_rows) == 36 and all(len(r["value"]) == 9 for r in golden_rows)
(tree / "tests/NO/Vat/original-faker.json").write_bytes(golden)
(tree / "tests/NO/Vat/OriginalFakerPreservationTest.php").write_text('''<?php
declare(strict_types=1);
it('preserves exact initial organisation Faker observations', function (): void {
    $rows = json_decode(file_get_contents(__DIR__.'/original-faker.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($rows)->toHaveCount(36);
    foreach ($rows as $row) {
        expect(\\Stdnum\\NO\\Organisasjonsnummer::fake(seed: $row['seed'], now: new DateTimeImmutable('2026-11-08'))->value())->toBe($row['value']);
    }
});
''')


def run(label, red=False, selection=None):
    junit = out / (label + ".xml")
    command = [args.php, "vendor/bin/pest", "tests/NO/Vat", "--parallel", "--processes=28",
               "--log-junit=" + str(junit)]
    if selection:
        command.extend(["--filter", selection])
    with (out / (label + ".log")).open("wb") as log:
        process = subprocess.run(command, cwd=tree, env=env, stdout=log, stderr=subprocess.STDOUT)
    cases = ET.parse(junit).getroot().findall(".//testcase")
    counts = {"tests": len(cases), "assertions": sum(int(c.get("assertions", 0)) for c in cases),
              "failures": sum(len(c.findall("failure")) for c in cases),
              "errors": sum(len(c.findall("error")) for c in cases),
              "skips": sum(len(c.findall("skipped")) for c in cases)}
    assert counts["tests"] > 0 and counts["assertions"] > 0, (label, counts)
    assert counts["errors"] == counts["skips"] == 0, (label, counts)
    assert (process.returncode != 0 and counts["failures"] > 0) if red else (
        process.returncode == 0 and counts["failures"] == 0), (label, counts)
    return dict(exit=process.returncode, **counts)


vat = "src/NO/Vat.php"
checksum = "src/NO/Internal/OrganisationCheckDigit.php"
organisation = "src/NO/Organisasjonsnummer.php"
equation = "independently frozen organisation equation"
reasons = "reason precedence and original"
presentations = "preserves marked canonical text"
seed_sweep = "constructs 2000 independently"
faults = [
    ("reversed-checksum-weights", checksum, b"[3, 2, 7, 6, 5, 4, 3, 2]", b"[2, 3, 4, 5, 6, 7, 2, 3]", equation),
    ("wrong-residue-zero", checksum, b"0 => 0", b"0 => 1", equation),
    ("representable-residue-one", checksum, b"1 => null", b"1 => 0", equation),
    ("missing-mandatory-MVA", vat, b"]*)MVA(?:", b"]*)(?:MVA)?(?:", reasons),
    ("NO-prefix-made-mandatory", vat, br"]*)?([0-9", br"]*)([0-9", equation),
    ("VAT-only-token-accepted", vat, b"]*)MVA(?:", b"]*)(?:MVA|VAT)(?:", reasons),
    ("canonical-marker-stripped", vat, b"$this->value = $core.'MVA';", b"$this->value = $core;", presentations),
    ("leading-zeros-lost", vat, b"$this->value = $core.'MVA';", b"$this->value = (string) (int) $core.'MVA';", presentations),
    ("bad-native-mask", vat, b"Mask::window($core, 1, 7)", b"Mask::window($core, 1, 0)", "actual native mask"),
    ("wrong-length-reason-precedence", vat, b"throw InvalidVatException::invalidLength($core);", b"throw InvalidVatException::invalidFormat($core);", reasons),
    ("changed-wrapper-seed-forwarding", vat, b"Organisasjonsnummer::fake(seed: $seed, now: $now)",
     b"Organisasjonsnummer::fake(seed: $seed === null ? null : ($seed ^ 1), now: $now)", "forwards signed and normalized seeds"),
    ("extra-global-PRNG-draw", vat, b"return new static(Organisasjonsnummer::fake", b"mt_rand();\n        return new static(Organisasjonsnummer::fake", "global RNG side effects"),
    ("Faker-MVA-suffix-missing", vat, b"Organisasjonsnummer::fake(seed: $seed, now: $now)->value().'MVA'", b"Organisasjonsnummer::fake(seed: $seed, now: $now)->value()", seed_sweep),
    ("coupled-Faker-validator-wrong-equation", checksum, b"[3, 2, 7, 6, 5, 4, 3, 2]", b"[2, 3, 4, 5, 6, 7, 2, 3]", seed_sweep),
    ("existing-organisation-Faker-seed-changed", organisation, b"OrganisationFaker::build(Fake::rng($seed))",
     b"OrganisationFaker::build(Fake::rng($seed === null ? null : ($seed ^ 1)))", "preserves exact initial organisation Faker"),
]
originals = {name: (tree / name).read_bytes() for name in [vat, checksum, organisation]}
control = run("control")
results = []
for label, name, before, after, selection in faults:
    original = originals[name]
    assert original.count(before) == 1, (label, original.count(before))
    changed = original.replace(before, after, 1)
    assert changed != original
    path = tree / name
    try:
        path.write_bytes(changed)
        assert path.read_bytes() == changed
        failed = run(label + "-fault", True, selection)
    finally:
        path.write_bytes(original)
    assert path.read_bytes() == original
    restored = run(label + "-restored")
    assert restored == control, (label, control, restored)
    row = dict(fault=label, file=name, applied_sha256=hashlib.sha256(changed).hexdigest(),
               restored_sha256=hashlib.sha256(original).hexdigest(), read_back=True,
               exact_restoration=True, failed=failed, restored=restored)
    results.append(row)
    print(json.dumps(row), flush=True)
(out / "results.json").write_text(json.dumps(dict(
    baseline_tree=str(baseline_tree), own_source_paths=own, old_generator_source=old_hashes,
    old_generator_observations=golden_rows, control=control, faults=results), indent=2) + "\n")
