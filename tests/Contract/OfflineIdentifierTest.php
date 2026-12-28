<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Stdnum\Registry\Registry;

/**
 * Known transports, service caches and PHP features that can reach another system.
 * PHP opens http:// and ftp:// addresses through most classes and functions that accept a file name, even is_file(),
 * so all of them count. Names are resolved first, so aliases and grouped imports count while comments and strings do not.
 * A name that exists only at run time, such as a string used as a callable, stays out of reach.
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
    $includes = array_map(static fn (Include_ $node): string => 'include', $finder->findInstanceOf($nodes, Include_::class));

    return [
        ...preg_grep('~\A(?:Psr/(?:Http|SimpleCache|Cache)|Http/(?:Client|Discovery)|GuzzleHttp|Stdnum/Online'
            .'|Symfony/(?:Component|Contracts)/(?:HttpClient|Cache|Filesystem|Process|Mailer)|Illuminate/(?:Http/Client|(?:Contracts/)?(?:Cache|Filesystem)|Process|Redis|Mail)'
            .'|Illuminate/Support/Facades/(?:Http|Cache|File|Process|Redis|Mail|Storage)|Redis|Memcached|PDO|mysqli|SNMP|Soap(?:Client|Server)'
            .'|Dom|DOM(?:Document|Implementation)|SimpleXML(?:Element|Iterator)|XML(?:Reader|Writer)|XSLTProcessor'
            .'|SplFile(?:Info|Object)|(?:Recursive)?DirectoryIterator|(?:Filesystem|Glob)Iterator|ZipArchive|Phar(?:Data)?|SQLite3|finfo|tidy|FFI)(?:/|\z)~i', str_replace('\\', '/', $types)),
        ...preg_grep('~\A(?:(?:curl|dba|dns|exif|ftp|imap|ldap|mysqli|oci|odbc|pg|simplexml|socket)_\w+|stream_(?:context|socket|wrapper)_\w+|snmp\w+|p?fsockopen'
            .'|checkdnsrr|getmxrr|gethostby\w+|get_headers|get_meta_tags|(?:mb_send_)?mail|error_log|(?:pcntl_)?exec|shell_exec|system|passthru|popen|proc_open'
            .'|(?:bz|f|gz)open|(?:gz)?file|read(?:gz)?file|file_(?:get|put)_contents|(?:md5|sha1|hash|hash_hmac|hash_update|finfo|parse_ini|highlight)_file'
            .'|show_source|php_strip_whitespace|getimagesize|image(?:createfrom\w+|png|jpeg|gif|webp|avif|w?bmp|xbm|gd2?|loadfont)|mime_content_type'
            .'|xmlwriter_open_uri|tidy_(?:parse|repair)_file|opcache_compile_file'
            .'|copy|rename|touch|unlink|mkdir|rmdir|opendir|scandir|dir|file(?:_exists|[acm]time|group|inode|owner|perms|size|type)'
            .'|is_(?:dir|executable|file|link|readable|write?able)|l?stat)\z~i', $functions),
        ...$includes,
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
            $names = externalReferences((string) file_get_contents($file->getPathname()));
            if ($names !== []) {
                sort($names);
                $references[substr($file->getPathname(), strlen($root))] = implode(' ', $names);
            }
        }
    }
    ksort($references);

    // BundledData and Messages read files that ship with the package. The generators work on a checkout and do not ship.
    expect($references)->toBe([
        'Doctrine/TypeGenerator.php' => 'file_get_contents file_put_contents is_dir is_dir is_file mkdir unlink',
        'Registry/FakerQualityGenerator.php' => 'file_get_contents',
        'Registry/InventoryDoc.php' => 'file_get_contents file_put_contents',
        'Registry/ManifestGenerator.php' => 'file_get_contents file_put_contents is_dir is_dir is_dir is_dir mkdir scandir',
        'Registry/ProvenanceDoc.php' => 'file_get_contents file_put_contents',
        'Support/BundledData.php' => 'include is_file is_readable',
        'Symfony/Serializer/Messages.php' => 'file_get_contents is_file is_readable',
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
    'namespaced document class' => ['use Dom\HTMLDocument; HTMLDocument::createFromFile("https://example.org");', 'Dom/HTMLDocument'],
    'document class' => ['(new \DOMDocument())->load("https://example.org");', 'DOMDocument'],
    'database driver class' => ['new \Pdo\Mysql("mysql:host=example.org");', 'Pdo/Mysql'],
    'framework file reader' => ['use Symfony\Component\Filesystem\Filesystem;', 'Symfony/Component/Filesystem/Filesystem'],
    'framework file storage' => ['use Illuminate\Support\Facades\Storage;', 'Illuminate/Support/Facades/Storage'],
    'include' => ['include "https://example.org";', 'include'],
    'require inside an expression' => ['$table = (static fn (string $path) => require_once $path)("https://example.org");', 'include'],
]);

it('finds the PHP classes and functions that open an address', function (): void {
    $classes = [
        'DOMDocument', 'DOMImplementation', 'Dom\HTMLDocument', 'Dom\XMLDocument', 'SimpleXMLElement', 'SimpleXMLIterator', 'XMLReader', 'XMLWriter',
        'XSLTProcessor', 'SoapClient', 'SoapServer', 'SplFileInfo', 'SplFileObject', 'DirectoryIterator', 'FilesystemIterator', 'RecursiveDirectoryIterator',
        'GlobIterator', 'ZipArchive', 'Phar', 'PharData', 'finfo', 'tidy', 'PDO', 'Pdo\Pgsql', 'SQLite3', 'SNMP', 'mysqli', 'Redis', 'Memcached', 'FFI',
    ];
    $functions = [
        'copy', 'rename', 'touch', 'unlink', 'mkdir', 'rmdir', 'opendir', 'scandir', 'dir', 'fopen', 'gzopen', 'bzopen', 'file', 'gzfile', 'readfile', 'readgzfile',
        'file_get_contents', 'file_put_contents', 'md5_file', 'sha1_file', 'hash_file', 'hash_hmac_file', 'hash_update_file', 'finfo_file', 'parse_ini_file',
        'highlight_file', 'show_source', 'php_strip_whitespace', 'mime_content_type', 'getimagesize', 'imagecreatefromjpeg', 'imagepng', 'imagejpeg', 'imagegif',
        'imagewebp', 'imageavif', 'imagebmp', 'imagewbmp', 'imagexbm', 'imagegd', 'imagegd2', 'imageloadfont', 'exif_imagetype', 'exif_read_data',
        'exif_thumbnail', 'simplexml_load_file', 'simplexml_load_string', 'xmlwriter_open_uri', 'tidy_parse_file', 'tidy_repair_file', 'opcache_compile_file', 'stream_context_create', 'stream_wrapper_register', 'file_exists',
        'fileatime', 'filectime', 'filemtime', 'filegroup', 'fileinode', 'fileowner', 'fileperms', 'filesize', 'filetype', 'is_dir', 'is_executable', 'is_file',
        'is_link', 'is_readable', 'is_writable', 'is_writeable', 'stat', 'lstat', 'error_log', 'dba_open', 'imap_open', 'ldap_connect', 'mysqli_connect', 'oci_connect', 'odbc_connect', 'pg_connect', 'snmpget',
    ];

    expect(array_filter($classes, static fn (string $class): bool => externalReferences('<?php new \\'.$class.'($address);') === []))->toBe([])
        ->and(array_filter($functions, static fn (string $function): bool => externalReferences('<?php '.$function.'($address);') !== [$function]))->toBe([]);
});

it('ignores comments, strings and methods that share a name', function (): void {
    expect(externalReferences(<<<'PHP'
        <?php

        namespace Stdnum\XX;

        use DomainException;
        use Stdnum\Contract\NationalVatNumber;
        use Symfony\Component\HttpKernel\Bundle\Bundle;

        /** The application passes its own Psr\Http\Client\ClientInterface to Stdnum\Online\Transport. */
        final class Example
        {
            // file_get_contents('https://example.org');
            public const TEXT = 'Psr\Http\Client\ClientInterface, curl_init(), DOMDocument, include "https://example.org"';

            public function copy(NationalVatNumber $file, Bundle $bundle): self
            {
                return $file->copy($file, $bundle) ?? self::file($file) ?? $file->load($file)->open($bundle->include);
            }

            public function open(): never
            {
                throw new DomainException(filename: $this->is_file());
            }
        }
        PHP))->toBe([]);
});
