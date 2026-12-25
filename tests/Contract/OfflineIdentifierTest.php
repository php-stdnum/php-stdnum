<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Stdnum\Registry\Registry;

/**
 * Known transports, service caches and PHP functions that can reach another system.
 * Names are resolved first, so aliases and grouped imports count while comments and strings do not.
 *
 * @return list<string>
 */
function externalReferences(string $source): array
{
    $parsed = (new ParserFactory())->createForHostVersion()->parse($source) ?? [];
    $nodes = (new NodeTraverser(new NameResolver()))->traverse($parsed);
    $finder = new NodeFinder();
    $types = array_map(strval(...), $finder->findInstanceOf($nodes, Name::class));
    foreach ($finder->findInstanceOf($nodes, GroupUse::class) as $import) {
        foreach ($import->uses as $use) {
            $types[] = $import->prefix.'\\'.$use->name;
        }
    }
    $functions = [];
    foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
        $functions[] = $call->name instanceof Name ? $call->name->toString() : '';
    }

    if ($finder->findFirstInstanceOf($nodes, ShellExec::class) !== null) {
        $functions[] = 'shell_exec';
    }

    return [
        ...preg_grep('~\A(?:Psr/(?:Http|SimpleCache|Cache)|Http/(?:Client|Discovery)|GuzzleHttp|Stdnum/Online'
            .'|Symfony/(?:Component|Contracts)/(?:HttpClient|Cache|Process|Mailer)|Illuminate/(?:Http/Client|(?:Contracts/)?Cache|Process|Redis|Mail)'
            .'|Illuminate/Support/Facades/(?:Http|Cache|Process|Redis|Mail)|SoapClient|SplFileObject|PDO|mysqli|Redis|Memcached)(?:/|\z)~i', str_replace('\\', '/', $types)),
        ...preg_grep('~\A(?:curl_\w+|p?fsockopen|(?:stream_)?socket_\w+|dns_\w+|checkdnsrr|getmxrr|gethostby\w+|get_headers|get_meta_tags|ftp_\w+|(?:mb_send_)?mail'
            .'|fopen|gzopen|(?:gz)?file|(?:md5|sha1|hash|simplexml_load)_file|getimagesize|file_get_contents|readfile|copy|(?:pcntl_)?exec|shell_exec|system|passthru|popen|proc_open)\z~i', $functions),
    ];
}

it('gives no registered identifier the retired verification methods', function (): void {
    $exposed = [];
    foreach (Registry::all() as $entry) {
        foreach (['existenceCountryCode', 'existenceNationalNumber'] as $method) {
            if (method_exists($entry['class'], $method)) {
                $exposed[] = $entry['id'].'::'.$method;
            }
        }
    }

    expect($exposed)->toBe([]);
});

it('keeps the library free of known transports, service caches and outgoing calls', function (): void {
    $root = dirname(__DIR__, 2).'/src/';
    $references = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            foreach (externalReferences((string) file_get_contents($file->getPathname())) as $name) {
                $references[] = substr($file->getPathname(), strlen($root)).' '.$name;
            }
        }
    }
    sort($references);

    // Messages reads a bundled catalogue. The generators work on a checkout and are not distributed.
    expect($references)->toBe([
        'Doctrine/TypeGenerator.php file_get_contents',
        'Registry/FakerQualityGenerator.php file_get_contents',
        'Registry/InventoryDoc.php file_get_contents',
        'Registry/ManifestGenerator.php file_get_contents',
        'Registry/ProvenanceDoc.php file_get_contents',
        'Symfony/Serializer/Messages.php file_get_contents',
    ]);
});

it('finds a listed name however the source spells it', function (string $code, string $name): void {
    expect(externalReferences('<?php namespace Stdnum\XX; '.$code))->toContain($name);
})->with([
    'import' => ['use Psr\Http\Client\ClientInterface;', 'Psr/Http/Client/ClientInterface'],
    'alias of the vendor' => ['use Psr as P; function f(P\SimpleCache\CacheInterface $cache) {}', 'Psr/SimpleCache/CacheInterface'],
    'grouped import of the vendor' => ['use Psr\{SimpleCache\CacheInterface};', 'Psr/SimpleCache/CacheInterface'],
    'grouped import with an alias' => ['use Psr\Http\{Client\ClientInterface as C};', 'Psr/Http/Client/ClientInterface'],
    'fully qualified type' => ['function f(?\Psr\Http\Client\ClientInterface $client) {}', 'Psr/Http/Client/ClientInterface'],
    'different letter case' => ['new \PSR\cache\Pool();', 'PSR/cache/Pool'],
    'name relative to the package' => ['use Stdnum\{Online\Transport};', 'Stdnum/Online/Transport'],
    'framework client' => ['\Illuminate\Support\Facades\Http::get("https://example.org");', 'Illuminate/Support/Facades/Http'],
    'framework cache' => ['use Illuminate\Support\Facades; Facades\Cache::get("vat");', 'Illuminate/Support/Facades/Cache'],
    'built-in class' => ['new \SoapClient("https://example.org");', 'SoapClient'],
    'namespaced function call' => ['curl_init("https://example.org");', 'curl_init'],
    'fully qualified function' => ['\fsockopen("example.org", 80);', 'fsockopen'],
    'aliased function' => ['use function stream_socket_client as open; open("tcp://example.org:80");', 'stream_socket_client'],
    'first-class callable' => ['$read = file_get_contents(...);', 'file_get_contents'],
    'backtick operator' => ['`curl https://example.org`;', 'shell_exec'],
]);

it('ignores comments, strings and methods that share a name', function (): void {
    expect(externalReferences(<<<'PHP'
        <?php

        namespace Stdnum\XX;

        use Stdnum\Contract\NationalVatNumber;
        use Symfony\Component\HttpKernel\Bundle\Bundle;

        /** The application passes its own Psr\Http\Client\ClientInterface to Stdnum\Online\Transport. */
        final class Example
        {
            // file_get_contents('https://example.org');
            public const TEXT = 'Psr\Http\Client\ClientInterface, curl_init()';

            public function copy(NationalVatNumber $file, Bundle $bundle): self
            {
                return $file->copy($file, $bundle) ?? self::file($file);
            }
        }
        PHP))->toBe([]);
});
