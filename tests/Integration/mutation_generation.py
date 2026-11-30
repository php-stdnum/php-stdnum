# SPDX-License-Identifier: MIT
"""Bound the native Pest generation storage and identify equal-body mutation occurrences."""
import hashlib
import json
import os
from pathlib import Path
from mutation_resources import CORE_FLAGS, OUTPUT_CAP, MutationResourceError
from verification_storage import IGNORED, digest, signature

RUNNER = 'vendor/pestphp/pest-plugin-mutate/src/Tester/MutationTestRunner.php'

RUNNER_SHA256 = '337af74d1afc84ea25190e53d85bb55747a11f6b2807917675a9ac0e92d53cdf'

HERE = Path(__file__).resolve().parent


def require(condition, message):
    if not condition:
        raise MutationResourceError(message)

GENERATION_CACHE_SETUP = r'''
        $container = Container::getInstance();
        $originalStore = $container->get(CacheInterface::class);
        $generationCache = \Pest\Mutate\Support\MutationCache::class;
        if (get_class($originalStore) !== \Pest\Mutate\Cache\FileStore::class ||
            (new \ReflectionProperty($generationCache, 'instance'))->getValue() !== null) {
            throw new \RuntimeException('Generation cache must be configured before its first use');
        }
        try {
            $remaining = (new \Pest\Mutate\Support\Configuration\CliConfiguration)->fromArguments(['--no-cache']);
            $store = $container->get(CacheInterface::class);
            if ($remaining !== [] || get_class($store) !== \Pest\Mutate\Cache\NullStore::class ||
                (new \ReflectionProperty($generationCache, 'cache'))->getValue($generationCache::instance()) !== $store) {
                throw new \RuntimeException('Native generation cache isolation failed');
            }
        } finally {
            $container->add(CacheInterface::class, $originalStore);
        }
        if ($container->get(CacheInterface::class) !== $originalStore) {
            throw new \RuntimeException('Native result cache changed');
        }
        $proof = fopen(__DIR__.'/generation-cache.sha256', 'xb');
        if ($proof === false || fwrite($proof, hash_file('sha256', __FILE__)) !== 64 || !fclose($proof)) {
            throw new \RuntimeException('Generation cache readback could not be recorded');
        }
'''


def verify_generation_cache(work):
    receipt = work / 'generation-cache.sha256'
    runner = work / 'ObservedMutationTestRunner.php'
    sealed = json.loads((work / 'identity.json').read_bytes())['generation']['private_runner_sha256']
    require(receipt.is_file() and not receipt.is_symlink() and receipt.read_text() == sealed == digest(runner),
            'Missing or changed generation-cache readback from the native parent')


def patch_native(source, work, observed, *, bypass_generation_cache=False, spool_renders=False):
    """Extract the native filter algorithm once, preserving it in both the actual child and the readback path."""
    runner_file = source/RUNNER
    require(digest(runner_file)==RUNNER_SHA256, 'Unqualified native parallel dispatcher')
    runner = runner_file.read_text()
    point = '        $this->runningTests = array_fill(1, $processes, null);'
    require(runner.count(point)==1 and '__DIR__' not in runner and '__FILE__' not in runner,
            'Unexpected native parallel dispatch seam')
    if bypass_generation_cache:
        before_generation = '        $this->clearCacheIfPluginVersionChanged();\n'
        require(runner.count(before_generation) == 1, 'Unexpected native generation cache setup')
        runner = runner.replace(before_generation, before_generation + GENERATION_CACHE_SETUP)
    runner = runner.replace(point,r'''        $tests = \Stdnum\Tests\Integration\MutationGenerationSelector::select(
            $tests, $coveredLines, Container::getInstance()->get(TelemetryRepository::class)->getInitialTestSuiteDuration()
        );

'''+point)
    start='        $filters = [];'
    end='        $filters = array_unique($filters);'
    timeout_decl='    private function calculateTimeout(): int'
    timeout_call='            timeout: $this->calculateTimeout(),'
    require(all(observed.count(anchor)==1 for anchor in (start,end,timeout_decl,timeout_call)),
            'Unexpected native filters or worker timeout seam')
    native=(source/'vendor/pestphp/pest-plugin-mutate/src/MutationTest.php').read_text()
    require(all(native.count(anchor)==1 for anchor in (start,end)), 'Unexpected native test selection')
    algorithms=[]
    for text in (native,observed):
        begin=text.index(start);finish=text.index(end,begin)+len(end)
        algorithms.append(text[begin:finish])
    require(algorithms[0]==algorithms[1], 'Observed child selector differs from the qualified native algorithm')
    patched=observed.replace(algorithms[0],'        $filters = $this->observedNativeFilters($coveredLines);',1)
    methods=('    public function observedNativeFilters(array $coveredLines): array\n    {\n'+algorithms[0]+
             '\n\n        return $filters;\n    }\n\n    public function observedNativeTimeout(): int\n    {\n'+
             '        return $this->calculateTimeout();\n    }\n\n')
    patched=patched.replace(timeout_decl,methods+timeout_decl,1).replace(timeout_call,
        r'            timeout: \Stdnum\Tests\Integration\MutationGenerationSelector::workerTimeout($this->calculateTimeout()),',1)
    if spool_renders:
        require(bypass_generation_cache, 'Bounded render storage requires the native generation cache bypass')
        from mutation_render_spool import stage
        patched = stage(source, work, patched)
    private=work/'ObservedMutationTestRunner.php'
    with private.open('x') as out:out.write(runner)
    (work/'MutationTest.php').write_text(patched)
    return private

GENERATOR = 'vendor/pestphp/pest-plugin-mutate/src/Support/MutationGenerator.php'

GENERATOR_SHA256 = 'eaa76b5e1b8f451e6dba7484c5a89104512a46d1bdf6595f6ab708917455f5a0'


def occurrence_generator(source):
    path = source/GENERATOR
    require(digest(path) == GENERATOR_SHA256, 'Unqualified native mutation generator')
    stock = path.read_text()
    end = '                        modifiedAst: $modifiedAst,\n                    );'
    require(stock.count(end) == 1 and '__DIR__' not in stock and '__FILE__' not in stock,
            'Native mutation creation seam changed')
    probe = r'\Stdnum\Tests\Integration\MutationGenerationSelector::recordSourceSpan(end($newMutations), $this->originalNode);'
    return stock.replace(end, end+'\n                    '+probe)


def capture_material(source):
    return {'stock_generator_sha256':GENERATOR_SHA256,
            'private_generator_sha256':hashlib.sha256(occurrence_generator(source).encode()).hexdigest(),
            'selector_sha256':digest(HERE/'mutation_generation_selector.php'),'observer_sha256':digest(HERE/'mutation_observation.php'),
            'transport_sha256':digest(Path(__file__))}


def patch_occurrence_worker(private_test):
    """Change only the independent observer key used by the existing child proof."""
    text = private_test.read_text()
    env_id = "'STDNUM_MUTATION_CHILD_ID' => $this->mutation->id"
    point = '    public function observedNativeTimeout(): int'
    require(text.count(env_id) == 1 and text.count(point) == 1, 'Changed private occurrence dispatch seam')
    private_test.write_text(text.replace(env_id, "'STDNUM_MUTATION_CHILD_ID' => $this->observationKey()")
        .replace(point, '    public function observationKey(): string\n    {\n'
                 r'        return \Stdnum\Tests\Integration\MutationGenerationSelector::observationKey($this);'
                 +'\n    }\n\n'+point))


def scheduled_flags(source, lane):
    from mutation_schedule import definitions, flags
    return flags(definitions(source)[lane-1])


def attach_scheduled_measurement(command, env, source, session, lane):
    """Record a fresh CI lane on its actual host. No checkpoint or skipped observations are accepted."""
    require(lane in (1, 2) and command[2:] == scheduled_flags(source, lane), 'Unexpected fresh scheduled measurement')
    work = session / 'mutation-resources'
    identity = json.loads((work/'identity.json').read_bytes())
    runtime = json.loads((work/'parent-runtime.json').read_bytes())
    require(command[:2] == [runtime['binary'], str(source/'vendor/bin/pest')] and identity['vendor_modified'] is False,
            'Foreign scheduled observer or command')
    if lane == 1:
        from mutation_render_spool import scientific
        identity['render_spool'] = scientific(source)
    else:
        require(identity['observer_sha256']==digest(HERE/'mutation_observation.php'), 'Unqualified occurrence observer')
        identity['occurrence_capture'] = capture_material(source)
    from verification_storage import source_identity
    binding = {'lane': str(lane), 'physical_source': str(source), 'flags': list(command[2:]),
               'source_sha256': signature(source_identity(source)), 'runtime_sha256': signature(runtime), 'cpu_affinity': sorted(os.sched_getaffinity(0))}
    install_selector(source,work,identity,binding,lane == 1)


def install_selector(source,work,identity,binding,spool):
    meta=work/'identity.json'
    helper=HERE/'mutation_generation_selector.php'
    private_test=work/'MutationTest.php';original_digest=digest(private_test)
    require(original_digest==identity['observed_private_sha256'], 'Unexpected previously observed private MutationTest')
    runner=patch_native(source,work,private_test.read_text(),bypass_generation_cache=True,spool_renders=spool)
    config=work/'generation-config.json'
    data={'mode':'record','binding':binding,
          'receipt':str(work/'generation-selection.json'),'render_root':str(source/'vendor/pestphp/pest-plugin-mutate/.temp/mutations')}
    if spool:
        data['render_spool']=identity['render_spool']
        data['render_root']=str(work/'render-spool/active')
    capture = identity.get('occurrence_capture')
    if capture:
        require(not spool and binding['lane']=='2',
                'Unexpected occurrence capture or cached source geometry')
        generator = work/'OccurrenceMutationGenerator.php'
        with generator.open('x') as out:
            out.write(occurrence_generator(source))
        require(digest(generator)==capture['private_generator_sha256'], 'Changed staged source coordinate generator')
        data['occurrence_capture'] = {**capture,'path':str(work/'occurrences.json')}
        patch_occurrence_worker(private_test)
    with config.open('x') as out:json.dump(data,out,separators=(',',':'))
    literal=lambda value:"'"+str(value).replace('\\','\\\\').replace("'","\\'")+"'"
    # Bind the actual loaded files, including a separate exported operator and each private generated class.
    checked_files=''.join("if (hash_file('sha256',"+literal(file)+") !== "+literal(digest(file))+
                          ") { throw new RuntimeException('Changed native generation hook.'); }\n"
                          for file in (helper,runner,private_test,*([generator] if capture else [])))
    with (work/'bootstrap.php').open('a') as out:
        out.write("\nif (getenv('PEST_MUTATION_TESTING') === false) {\n"
                  +checked_files+"require "+literal(helper)+";\n"
                  +"\\Stdnum\\Tests\\Integration\\MutationGenerationSelector::configure("+literal(config)+","+literal(digest(config))+");\n"
                  +"if (class_exists('Pest\\Mutate\\Tester\\MutationTestRunner', false)) { throw new RuntimeException('Native dispatcher already loaded.'); }\n"
                  +(("if (class_exists('Pest\\Mutate\\Support\\MutationGenerator',false)) throw new RuntimeException('Native generator already loaded.');\nrequire "+literal(generator)+";\n") if capture else "")
                  +"spl_autoload_register(static function (string $class): void {\n"
                  +"    if ($class === 'Pest\\Mutate\\Tester\\MutationTestRunner') { require "+literal(runner)+"; }\n"
                  +"}, true, true);\n}\n")
    identity['observed_private_sha256']=digest(private_test)
    identity['generation']={'mode':'record','observed_source_sha256':original_digest,
        'native_runner_sha256':RUNNER_SHA256,'private_runner_sha256':digest(runner),'helper_sha256':digest(helper),
        'operator_sha256':digest(Path(__file__)),'configuration_sha256':digest(config),'native_skip_credit':0}
    identity['generation']['generation_cache'] = 'bypassed'
    if spool:
        identity['generation']['spool_private_sha256']={p.name:digest(p) for p in (work/'SpoolObservation.php',work/'SpoolMutation.php')}
    meta.write_text(json.dumps(identity,indent=2)+'\n')
