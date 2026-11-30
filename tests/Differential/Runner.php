<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

/**
 * A differential that refuses to produce a number it cannot vouch for.
 *
 * THE FAILURE THIS EXISTS TO END. Twice, in different disguises, both arms of a
 * differential ran the same code and the zero meant nothing:
 *
 *   - a symlinked `vendor/` whose composer autoloader still pointed at HEAD's
 *     `src/`, so the "old" arm executed the new library;
 *   - `git stash` reported "No stash entries found" because the tree was
 *     already committed, so the "before" run was the "after" run.
 *
 * Both were caught by the operator noticing. That is a control that depends on
 * somebody remembering — so it moves into the tool.
 *
 * THREE GUARDS, all before any observation is read:
 *
 *   1. the arms are different trees          (realpath inequality)
 *   2. each arm executes ITS OWN library     (runtime reflection, not configuration)
 *   3. the harness can see a change at all   (a known-discriminating mutation must
 *                                             produce a non-zero count, and must
 *                                             then be proven reverted)
 *
 * Guard 3 is the one that makes the other two more than bookkeeping: it is
 * possible to have two genuinely distinct trees, each correctly self-resolving,
 * and a probe that observes nothing either of them does. A zero from a runner that
 * has not passed all three is not a result.
 *
 * The comparison is streamed line-by-line from two live processes, never
 * materialised: a verdict surface is 28 million lines and ~1.6 GB per arm, and a
 * harness that needs 3 GB of scratch is a harness people skip.
 */
final class Runner
{
    /**
     * The default discrimination mutation: `RO\Cnp`'s length check.
     *
     * It is applied to the BASE arm, which is a disposable worktree, and it is
     * asserted to apply — a mutation that silently does not apply leaves the suite
     * green and the guard vacuous (CONTRIBUTING, "Prove that a check can fail before
     * trusting it to pass").
     */
    public const PROBE_MUTATION = [
        'file' => 'src/RO/Cnp/Cnp.php',
        'from' => 'strlen($value) !== 13',
        'to' => 'strlen($value) !== 12',
    ];

    /**
     * The format surface's discrimination mutation: the shared mask character.
     *
     * The CNP length mutation above moves only the formats of inputs that parse
     * as a CNP, and a strided slice of the corpus can hold none — measured: 0 of
     * 4,016 inputs, so the guard refused. A mask character is drawn by every type
     * that masks through {@see \Stdnum\Support\Mask}, so any parsing input in
     * the slice shows it.
     */
    public const PROBE_MUTATION_FORMAT = [
        'file' => 'src/Support/Mask.php',
        'from' => "public const MASK_CHARACTER = '*';",
        'to' => "public const MASK_CHARACTER = '#';",
    ];

    /**
     * SIX mutations of different kinds, for measuring what each surface can see.
     *
     * The detection differential once refused to run at its default
     * `--slice=4000` because the probe produced 0 differences over 4,017 inputs,
     * and the guard was right to refuse. But the conclusion drawn from one data
     * point — "the RO CNP length mutation is visible in roughly one detection
     * observation in 2,000" — is a statement about ONE mutation, and the slice was
     * then chosen from it. A rate measured from a single probe is not a rate.
     *
     * These six are deliberately unlike each other, because the surfaces do not
     * see them alike. A length check moves a handful of inputs; a shared checksum
     * primitive moves every type that uses it; a detection-only change moves every
     * candidate line and NOTHING on the verdict surface; a facet change moves a
     * scope's resolved set, which is a fixed number of observations regardless of
     * how many inputs are sampled. Sizing a slice from any one of them sizes it for
     * that one.
     *
     * @var list<array{id:string,file:string,from:string,to:string,kind:string}>
     */
    public const DISCRIMINATION_MUTATIONS = [
        [
            'id' => 'ro-cnp-length',
            'file' => 'src/RO/Cnp/Cnp.php',
            'from' => 'strlen($value) !== 13',
            'to' => 'strlen($value) !== 12',
            'kind' => 'a length domain, one type',
        ],
        [
            'id' => 'it-piva-length',
            'file' => 'src/IT/PartitaIva/PartitaIva.php',
            'from' => 'strlen($normalized) !== 11',
            'to' => 'strlen($normalized) !== 10',
            'kind' => 'a length domain, a different type and country',
        ],
        [
            'id' => 'luhn-parity',
            'file' => 'src/Algorithm/Luhn.php',
            'from' => 'if ($i % 2 === 1) {',
            'to' => 'if ($i % 2 === 0) {',
            'kind' => 'a shared checksum primitive, every type that uses it',
        ],
        [
            'id' => 'mask-character',
            'file' => 'src/Support/Mask.php',
            'from' => "public const MASK_CHARACTER = '*';",
            'to' => "public const MASK_CHARACTER = '#';",
            'kind' => 'a presentation constant — visible on the format surface only',
        ],
        [
            'id' => 'detection-confidence',
            'file' => 'src/Detection/Candidate.php',
            'from' => 'return count($this->corroborations);',
            'to' => 'return count($this->corroborations) + 1;',
            'kind' => 'detection ranking only — invisible to the verdict surface',
        ],
        [
            // AIMED AT THE GENERATED MANIFEST, NOT THE ATTRIBUTE, and that is the
            // finding rather than a detail. Written first as
            // `additionalKinds: [Kind::Tax]` -> `[]` in `src/PL/Pesel/Pesel.php`,
            // it was proven applied to the file and produced ZERO changed
            // observations on BOTH surfaces — because `Registry` reads
            // `resources/registry/manifest.generated.php` and the attribute is only
            // that file's source. A mutation proven applied to a file the runtime
            // never reads is exactly the trap of a mutation that changes nothing,
            // inside the tool built to detect it, and it would have been reported as
            // "the surfaces cannot see a facet change".
            'id' => 'pesel-tax-facet',
            'file' => 'resources/registry/manifest.generated.php',
            'from' => "    'kind' => 'person',\n    'kinds' => \n    array (\n      0 => 'person',\n      1 => 'tax',\n    ),\n    'name' => 'PESEL',",
            'to' => "    'kind' => 'person',\n    'kinds' => \n    array (\n      0 => 'person',\n    ),\n    'name' => 'PESEL',",
            'kind' => "a facet, which moves a scope's resolved set",
        ],
    ];

    /**
     * The default guard-3 slice per surface, CHOSEN FROM A MEASUREMENT.
     *
     * A detection differential once refused to run at `--slice=4000` because the
     * probe produced 0 differences over 4,017 inputs. The guard was right; the
     * inference drawn beside it — "visible in roughly one detection observation in
     * 2,000" — came from that one data point, and the slice was then set from it by
     * hand. `bin/differential --measure` replaces the guess. Measured against an
     * earlier revision of the library, over the 506,060-input corpus:
     *
     *   mutation               verdict            detection
     *   ro-cnp-length          0.892 %            0.0062 %
     *   it-piva-length         0.171 %            0.325 %
     *   luhn-parity            0.265 %            4.874 %
     *   detection-confidence   0     %            6.259 %
     *   pesel-tax-facet        0     %            0.0874 %
     *
     * The scarcest is `ro-cnp-length` on the DETECTION surface at 6.22e-5 per
     * observation — 143x scarcer than the same mutation on the verdict surface, and
     * the reason the two zeros are not equally strong. The detection surface emits
     * 8 observations per input (7 `Kind` scopes plus `everything`), so the expected
     * number of changed observations at a slice of n inputs is n * 8 * 6.22e-5.
     *
     * At n = 25,000 that is 12.4 expected. Treating the differences as
     * approximately independent, P(the probe sees nothing) = e^-12.4 ~= 4e-6, so a
     * false refusal is a one-in-250,000 event rather than the certainty it was at
     * 4,000. The verdict surface keeps 4,000, where the same probe is expected to
     * move ~2,000 observations.
     *
     * Re-run `bin/differential --base=<rev> --measure --mode=detection` to falsify
     * this. A rate that has fallen means the slice is too small, and the guard will
     * say so by refusing rather than by reporting a meaningless zero.
     */
    private const DEFAULT_SLICE = ['verdict' => 4000, 'format' => 4000, 'detection' => 25000];

    /** The surfaces a probe can emit, and the {@see Probe} method behind each. */
    public const MODES = ['verdict' => 'verdictSurface', 'format' => 'formatSurface', 'detection' => 'detectionSurface'];

    /** @return array{file:string,from:string,to:string} */
    public static function probeMutationFor(string $mode): array
    {
        return $mode === 'format' ? self::PROBE_MUTATION_FORMAT : self::PROBE_MUTATION;
    }

    public static function defaultSlice(string $mode): int
    {
        return self::DEFAULT_SLICE[$mode] ?? 4000;
    }

    /** @param list<string> $corpus */
    public function __construct(
        private readonly Arm $base,
        private readonly Arm $head,
        private readonly array $corpus,
        private readonly string $probeFile,
        private readonly ?array $observedClasses = null,
    ) {
    }

    /**
     * Run all three guards. Returns a human-readable report; throws on any failure.
     *
     * @param  int  $sliceSize  inputs used for the guard-3 probe — enough to move,
     *                          small enough that the guard is never the reason
     *                          somebody skips the differential
     * @return list<string>
     */
    public function guard(string $mode, int $sliceSize = 4000): array
    {
        $lines = [];

        // GUARD 1 — different trees.
        if ($this->base->root === $this->head->root) {
            throw new \RuntimeException(sprintf(
                'Both comparison arms resolve to the same source path (%s).',
                $this->base->root,
            ));
        }
        $lines[] = sprintf('guard 1 — distinct trees: %s != %s', $this->base->root, $this->head->root);

        // GUARD 2 — each arm executes its own library.
        foreach ([$this->base, $this->head] as $arm) {
            $lines[] = sprintf('guard 2 — %s executes its own tree: Registry from %s', $arm->label, $arm->verifyResolvesOwnTree());
        }

        // GUARD 3 — the harness can see a change. See stridedSlice() for why the
        // slice is strided rather than the first N.
        $slice = $this->stridedSlice($sliceSize);
        $probe = self::probeMutationFor($mode);
        $clean = $this->observe($this->base, $mode, $slice);
        $mutation = $this->applyProbeMutation($probe);
        try {
            $mutated = $this->observe($this->base, $mode, $slice);
        } finally {
            $this->revertProbeMutation($mutation);
        }
        $changed = self::countDifferences($clean, $mutated);
        if ($changed === 0) {
            throw new \RuntimeException(sprintf(
                'the discrimination probe changed nothing: mutating %s (%s -> %s) in the base arm produced 0 '
                .'differences over %d inputs. The harness cannot see a change, so it cannot report one.',
                $probe['file'],
                $probe['from'],
                $probe['to'],
                count($slice),
            ));
        }
        $restored = $this->observe($this->base, $mode, $slice);
        if (self::countDifferences($clean, $restored) !== 0) {
            throw new \RuntimeException('the discrimination mutation did not revert cleanly; the base arm is dirty.');
        }
        $lines[] = sprintf(
            'guard 3 — harness discriminates: %s produced %d changed observation(s) over %d inputs, and reverted clean',
            $probe['file'],
            $changed,
            count($slice),
        );

        return $lines;
    }

    /**
     * The measurement itself, streamed. Returns [changed, total, samples].
     *
     * With `$dumpPath`, every changed observation is also written there, the base
     * line prefixed `-` and the head line `+`, so that each one can be explained —
     * the samples alone show twenty.
     *
     * @return array{0:int,1:int,2:list<string>}
     */
    public function compare(string $mode, int $sampleLimit = 20, ?string $dumpPath = null): array
    {
        $a = $this->open($this->base, $mode, $this->corpus);
        try {
            $b = $this->open($this->head, $mode, $this->corpus);
        } catch (\Throwable $error) {
            $this->close($a, 0);
            throw $error;
        }

        $dump = null;
        if ($dumpPath !== null) {
            $dump = fopen($dumpPath, 'w');
            if ($dump === false) {
                throw new \RuntimeException("cannot write the changed observations to {$dumpPath}");
            }
        }

        $changed = 0;
        $total = 0;
        $samples = [];
        try {
            while (true) {
                $lineA = fgets($a['stdout']);
                $lineB = fgets($b['stdout']);
                if ($lineA === false && $lineB === false) {
                    break;
                }
                if ($lineA === false || $lineB === false) {
                    throw new \RuntimeException('the two arms produced a different number of observations — they are not comparable');
                }
                if (! str_ends_with($lineA, "\n") || ! str_ends_with($lineB, "\n")) {
                    throw new \RuntimeException('a differential observation was truncated');
                }
                $total++;
                if ($lineA !== $lineB) {
                    $changed++;
                    if (count($samples) < $sampleLimit) {
                        $samples[] = rtrim($lineA)."\n  =>  ".rtrim($lineB);
                    }
                    if ($dump !== null) {
                        fwrite($dump, '-'.$lineA.'+'.$lineB);
                    }
                }
            }
        } finally {
            try {
                $this->close($a, $total);
            } finally {
                try {
                    $this->close($b, $total);
                } finally {
                    if ($dump !== null) {
                        fclose($dump);
                    }
                }
            }
        }

        return [$changed, $total, $samples];
    }

    /** @param list<string> $corpus */
    private function observe(Arm $arm, string $mode, array $corpus): string
    {
        $handles = $this->open($arm, $mode, $corpus);
        $out = (string) stream_get_contents($handles['stdout']);
        $this->close($handles, substr_count($out, "\n"));
        if (! str_ends_with($out, "\n")) {
            throw new \RuntimeException('a differential observation was truncated');
        }

        return $out;
    }

    /**
     * @param  list<string>  $corpus
     * @return array{proc:resource,stdout:resource,stderr:resource,completion:string,corpus:string,script:string}
     */
    private function open(Arm $arm, string $mode, array $corpus): array
    {
        if ($corpus === []) {
            throw new \RuntimeException('the differential input population must be nonempty');
        }
        $corpusFile = tempnam(sys_get_temp_dir(), 'stdnum-corpus-');
        $completion = tempnam(sys_get_temp_dir(), 'stdnum-completion-');
        $script = tempnam(sys_get_temp_dir(), 'stdnum-probe-');
        // Pass an open descriptor. A filename here fails under Pest's mutation stream wrapper.
        // A temporary file also lets the child write stderr while the parent streams stdout.
        $stderr = tmpfile();
        try {
            if ($corpusFile === false || $completion === false || $script === false || $stderr === false) {
                throw new \RuntimeException('could not create the differential probe files');
            }
            file_put_contents($corpusFile, json_encode(array_values($corpus)));

            $code = $arm->bootstrapCode()."\n"
                .'require '.var_export($this->probeFile, true).";\n"
                .'$corpus = json_decode((string) file_get_contents('.var_export($corpusFile, true).'), true);'."\n"
                .'$observedClasses = '.var_export($this->observedClasses, true).';'."\n"
                .'$registeredClasses = array_column(\Stdnum\Registry\Registry::all(), "class");'."\n"
                .'if ($observedClasses !== null && (!array_is_list($observedClasses) || $observedClasses === [] || count(array_unique($observedClasses)) !== count($observedClasses) || array_diff($observedClasses, $registeredClasses) !== [])) { throw new \RuntimeException("The independent observed class population is invalid."); }'."\n"
                // The expected population is independent of the observation producer.
                .'$expected = '.($mode === 'detection'
                    ? '((getenv("STDNUM_COMPARE_KIND_VALUES") ? count(json_decode(getenv("STDNUM_COMPARE_KIND_VALUES"), true, flags: JSON_THROW_ON_ERROR)) : count(\Stdnum\Kind::cases())) + 1 + (getenv("STDNUM_COMPARE_GLOBAL_SCOPE") === "1" ? 1 : 0)) * (count($corpus) + 1)'
                    : 'count($observedClasses ?? $registeredClasses) * count($corpus)').';'."\n"
                .'$out = fopen("php://stdout", "w");'."\n"
                .'$count = \Stdnum\Tests\Differential\Probe::'.(self::MODES[$mode] ?? throw new \InvalidArgumentException("unknown surface: {$mode}")).'($corpus, $out);'."\n"
                .'fclose($out);'."\n"
                .'if (file_put_contents('.var_export($completion, true).', json_encode(["expected" => $expected, "observations" => $count], JSON_THROW_ON_ERROR)) === false) { exit(18); }'."\n";

            file_put_contents($script, "<?php\n".$code);
            $proc = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => $stderr], $pipes);
            if (! is_resource($proc)) {
                throw new \RuntimeException('could not start the probe process');
            }
        } catch (\Throwable $error) {
            if (is_resource($stderr)) {
                fclose($stderr);
            }
            foreach ([$corpusFile, $completion, $script] as $file) {
                if ($file !== false) {
                    @unlink($file);
                }
            }
            throw $error;
        }

        return ['proc' => $proc, 'stdout' => $pipes[1], 'stderr' => $stderr, 'completion' => $completion, 'corpus' => $corpusFile, 'script' => $script];
    }

    /** @param array<string,mixed> $handles */
    private function close(array $handles, int $observed): void
    {
        try {
            if (is_resource($handles['stdout'])) {
                fclose($handles['stdout']);
            }
            $status = proc_close($handles['proc']);
            if ($status !== 0 || ! rewind($handles['stderr']) || fread($handles['stderr'], 1) !== '') {
                throw new \RuntimeException('Differential probe failed with exit '.$status.'.');
            }
            $completion = json_decode((string) file_get_contents($handles['completion']), true);
            if (! is_array($completion) || ! isset($completion['expected'], $completion['observations'])) {
                throw new \RuntimeException('Differential probe has no completion marker.');
            }
            if ($observed <= 0 || $completion['expected'] !== $observed || $completion['observations'] !== $observed) {
                throw new \RuntimeException('Differential probe produced an incomplete observation population.');
            }
        } finally {
            fclose($handles['stderr']);
            foreach (['corpus', 'script', 'completion'] as $file) {
                @unlink((string) $handles[$file]);
            }
        }
    }

    /**
     * The measurement behind the default slice.
     *
     * Each mutation in {@see DISCRIMINATION_MUTATIONS} is applied to the base arm
     * in turn, the surface is observed clean and mutated over the same strided
     * slice, and the changed-observation count is reported. Every mutation is
     * proven applied by the anchor check and proven reverted by re-observing.
     *
     * @param  string  $mode  verdict|format|detection
     * @return list<array{id:string,kind:string,changed:int,observations:int,rate:float}>
     */
    public function measureDiscrimination(string $mode, int $sliceSize): array
    {
        $slice = $this->stridedSlice($sliceSize);
        $clean = $this->observe($this->base, $mode, $slice);
        $observations = substr_count($clean, "\n");

        $rows = [];
        foreach (self::DISCRIMINATION_MUTATIONS as $spec) {
            $mutation = $this->applyProbeMutation($spec);
            try {
                $mutated = $this->observe($this->base, $mode, $slice);
            } finally {
                $this->revertProbeMutation($mutation);
            }
            $changed = self::countDifferences($clean, $mutated);
            $restored = $this->observe($this->base, $mode, $slice);
            if (self::countDifferences($clean, $restored) !== 0) {
                throw new \RuntimeException("mutation {$spec['id']} did not revert cleanly; the base arm is dirty.");
            }
            $rows[] = [
                'id' => $spec['id'],
                'kind' => $spec['kind'],
                'changed' => $changed,
                'observations' => $observations,
                'rate' => $observations === 0 ? 0.0 : $changed / $observations,
            ];
        }

        return $rows;
    }

    /**
     * STRIDED, not the first N.
     *
     * The corpus is sorted, so its head is a run of space-padded and very short
     * inputs; `array_slice($corpus, 0, N)` gave the probe mutation almost nothing
     * of its own shape to bite on and the guard scraped past on a dozen
     * observations. A guard that passes by a hair is one corpus change away from a
     * false refusal, and worse, from teaching whoever hits it to raise the slice
     * size until it goes green.
     *
     * @return list<string>
     */
    private function stridedSlice(int $sliceSize): array
    {
        $stride = max(1, intdiv(count($this->corpus), max(1, $sliceSize)));
        $slice = [];
        for ($i = 0; $i < count($this->corpus); $i += $stride) {
            $slice[] = $this->corpus[$i];
        }

        return $slice;
    }

    /**
     * @param  array{file:string,from:string,to:string}|null  $spec
     * @return array{path:string,original:string}
     */
    private function applyProbeMutation(?array $spec = null): array
    {
        $spec ??= self::PROBE_MUTATION;
        $path = $this->base->root.'/'.$spec['file'];
        $original = @file_get_contents($path);
        if ($original === false) {
            throw new \RuntimeException("the discrimination probe needs {$path}, which does not exist in the base arm");
        }
        $occurrences = substr_count($original, $spec['from']);
        if ($occurrences !== 1) {
            throw new \RuntimeException(sprintf(
                'the discrimination mutation anchor %s occurs %d time(s) in %s — it must occur exactly once, or '
                .'the guard is measuring something other than what it names.',
                var_export($spec['from'], true),
                $occurrences,
                $spec['file'],
            ));
        }
        $mutated = str_replace($spec['from'], $spec['to'], $original);
        if ($mutated === $original) {
            throw new \RuntimeException('the discrimination mutation is a no-op');
        }
        if (file_put_contents($path, $mutated) === false || file_get_contents($path) !== $mutated) {
            throw new \RuntimeException('The differential mutation did not apply byte-for-byte.');
        }

        return ['path' => $path, 'original' => $original];
    }

    /** @param array{path:string,original:string} $mutation */
    private function revertProbeMutation(array $mutation): void
    {
        file_put_contents($mutation['path'], $mutation['original']);
        if (file_get_contents($mutation['path']) !== $mutation['original']) {
            throw new \RuntimeException('could not revert the discrimination mutation — the base arm is left dirty');
        }
    }

    public static function countDifferences(string $a, string $b): int
    {
        $linesA = explode("\n", $a);
        $linesB = explode("\n", $b);
        $n = max(count($linesA), count($linesB));
        $changed = 0;
        for ($i = 0; $i < $n; $i++) {
            if (($linesA[$i] ?? null) !== ($linesB[$i] ?? null)) {
                $changed++;
            }
        }

        return $changed;
    }
}
