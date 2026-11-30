<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential;

/**
 * One side of a differential: a repository tree, and the answer to "does running
 * a probe against this path actually execute THIS tree's library?".
 *
 * The arm deliberately does NOT use the tree's `vendor/composer` autoloader. Two
 * reasons, both from failures:
 *
 *   composer's generated autoloader bakes absolute paths, so copying or symlinking
 *   a `vendor/` between trees points the PSR-4 map back at the tree it was
 *   generated in — which is precisely the defect of an earlier differential,
 *   whose two arms both ran HEAD's `src/` and agreed perfectly;
 *
 *   and requiring `composer dump-autoload` in every historical worktree makes the
 *   harness depend on composer being installed and on the old tree's composer.json
 *   still resolving.
 *
 * Instead the arm registers a minimal PSR-4 map of its own. That makes the
 * CONFIGURATION trivially correct — which is why {@see verifyResolvesOwnTree()}
 * checks the RUNTIME answer instead, by asking a live process where it actually
 * loaded `Registry` from. A configuration nobody executed is a claim, not a fact.
 */
final readonly class Arm
{
    public string $root;

    public function __construct(string $root, public string $label)
    {
        $real = realpath($root);
        if ($real === false) {
            throw new \RuntimeException("differential arm '{$label}': no such path: {$root}");
        }
        if (! is_dir($real.'/src')) {
            throw new \RuntimeException("differential arm '{$label}': {$real} has no src/ — not a php-stdnum tree");
        }
        $this->root = $real;
    }

    /**
     * The autoloader a probe process installs for this arm. Emitted as source
     * rather than configured, so the probe process has no dependency on the arm's
     * composer state.
     */
    public function bootstrapCode(): string
    {
        $root = var_export($this->root, true);

        return <<<PHP
            \$armRoot = {$root};
            spl_autoload_register(static function (string \$class) use (\$armRoot): void {
                if (! str_starts_with(\$class, 'Stdnum\\\\')) {
                    return;
                }
                \$path = \$armRoot.'/src/'.str_replace('\\\\', '/', substr(\$class, 7)).'.php';
                if (is_file(\$path)) {
                    require \$path;
                }
            });
            foreach (['/src/Support/functions.php', '/src/RO/Cnp/Functions.php'] as \$file) {
                if (is_file(\$armRoot.\$file)) {
                    require_once \$armRoot.\$file;
                }
            }
            PHP;
    }

    /**
     * GUARD 2. Ask a live process where it loaded the library from, and require
     * the answer to be inside this arm.
     *
     * @throws \RuntimeException when the arm executes somebody else's code
     */
    public function verifyResolvesOwnTree(): string
    {
        $script = $this->bootstrapCode()."\n"
            .'$r = new ReflectionClass(\Stdnum\Registry\Registry::class);'."\n"
            .'echo $r->getFileName(), "\n";'."\n";

        $resolved = trim(self::runPhp($script));
        if ($resolved === '' || ! str_starts_with($resolved, $this->root.'/')) {
            throw new \RuntimeException(sprintf(
                "differential arm '%s' does not execute its own tree: Registry resolved to %s, expected a path under %s. "
                .'Both arms would run the same code and the differential would report a meaningless zero.',
                $this->label,
                $resolved === '' ? '(nothing)' : $resolved,
                $this->root,
            ));
        }

        return $resolved;
    }

    /** Run PHP source in a fresh process and return stdout; stderr is passed through. */
    public static function runPhp(string $code): string
    {
        $file = tempnam(sys_get_temp_dir(), 'stdnum-arm-');
        file_put_contents($file, "<?php\n".$code);
        try {
            $proc = proc_open([PHP_BINARY, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (! is_resource($proc)) {
                throw new \RuntimeException('could not start a PHP process');
            }
            $out = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $status = proc_close($proc);
            if ($status !== 0) {
                throw new \RuntimeException("arm process exited {$status}: ".trim($err));
            }

            return $out;
        } finally {
            @unlink($file);
        }
    }
}
