<?php

namespace Venusian\Build\Extensions;

use Closure;
use RuntimeException;
use Venusian\Build\Sources\Sources;

/**
 * The extensions one build compiles in: the base the framework and the OS's
 * loop need, the app's, and what those pull in. php-src's own become
 * configure flags; a plain name otherwise comes from php-io-extensions on the
 * build's line, and a name with a vendor (phpredis/phpredis) is that php-ext
 * package, compiled under the extension name it declares. An extension whose
 * php-ext metadata leaves the OS out is left out and reported, as are GTK, Qt
 * and GStreamer on macOS, which link Homebrew's libraries where a macOS build
 * ships AppKit or Raven; one that cannot build at the build's thread safety
 * stops it by name.
 */
final class ExtensionSet
{
    /** php-src's own extensions and the flag that compiles each in; a name outside this list and the uncompiled ones resolves through Packagist. */
    public const CORE = [
        'bcmath' => '--enable-bcmath', 'ctype' => '--enable-ctype', 'curl' => '--with-curl', 'dom' => '--enable-dom', 'fileinfo' => '--enable-fileinfo',
        'filter' => '--enable-filter', 'gmp' => '--with-gmp', 'iconv' => '--with-iconv', 'intl' => '--enable-intl', 'libxml' => '--with-libxml',
        'mbstring' => '--enable-mbstring', 'openssl' => '--with-openssl', 'pcntl' => '--enable-pcntl', 'pdo' => '--enable-pdo',
        'pdo_mysql' => '--with-pdo-mysql', 'pdo_pgsql' => '--with-pdo-pgsql', 'pdo_sqlite' => '--with-pdo-sqlite', 'phar' => '--enable-phar',
        'posix' => '--enable-posix', 'session' => '--enable-session', 'simplexml' => '--enable-simplexml', 'sockets' => '--enable-sockets',
        'sqlite3' => '--with-sqlite3', 'tokenizer' => '--enable-tokenizer', 'xml' => '--enable-xml', 'xmlreader' => '--enable-xmlreader',
        'xmlwriter' => '--enable-xmlwriter', 'zip' => '--with-zip', 'zlib' => '--with-zlib',
        'bz2' => '--with-bz2', 'calendar' => '--enable-calendar', 'exif' => '--enable-exif', 'ffi' => '--with-ffi', 'ftp' => '--enable-ftp',
        'gd' => '--enable-gd', 'gettext' => '--with-gettext', 'ldap' => '--with-ldap', 'mysqli' => '--with-mysqli', 'mysqlnd' => '--enable-mysqlnd',
        'pgsql' => '--with-pgsql', 'readline' => '--with-libedit', 'shmop' => '--enable-shmop', 'soap' => '--enable-soap',
        'sodium' => '--with-sodium', 'sysvmsg' => '--enable-sysvmsg', 'sysvsem' => '--enable-sysvsem', 'sysvshm' => '--enable-sysvshm',
        'tidy' => '--with-tidy', 'xsl' => '--with-xsl',
    ];

    /** php-src's own extensions no build compiles in: their libraries are in neither the image nor the SDK, or (opcache) PHP 8.4 builds it only as a zend_extension the SAPI never loads. */
    private const UNCOMPILED = ['dba', 'dl_test', 'enchant', 'odbc', 'opcache', 'pdo_dblib', 'pdo_firebird', 'pdo_odbc', 'snmp', 'zend_test'];

    /** php-src's own extensions a macOS build leaves out: neither the macOS SDK nor the static library set carries their library (fact 24). */
    private const UNCOMPILED_DARWIN = ['gettext', 'gmp', 'intl', 'pdo_pgsql', 'pgsql', 'sodium', 'tidy', 'zip'];

    /** Always in PHP; never named to configure. */
    public const ALWAYS = ['core', 'date', 'hash', 'json', 'pcre', 'random', 'reflection', 'spl', 'standard'];

    /** What the framework requires of every app, the OS's loop backend, and HTTP on the loop (multicurl, the framework's async driver). */
    public const BASE = [
        'linux' => ['ctype', 'filter', 'mbstring', 'openssl', 'pdo', 'epoll', 'multicurl'],
        'darwin' => ['ctype', 'filter', 'mbstring', 'openssl', 'pdo', 'kqueue', 'multicurl'],
    ];

    /** An extension that pulls another in: declared by PHP_ADD_EXTENSION_DEP in its config.m4. */
    private const NEEDS = [
        'dom' => ['libxml'], 'simplexml' => ['libxml'], 'xml' => ['libxml'], 'xmlreader' => ['libxml'], 'xmlwriter' => ['libxml'],
        'pdo_mysql' => ['pdo', 'mysqlnd'], 'pdo_pgsql' => ['pdo'], 'pdo_sqlite' => ['pdo'], 'multicurl' => ['curl'], 'epoll' => ['sockets'],
        'mysqli' => ['mysqlnd'], 'soap' => ['libxml'], 'xsl' => ['libxml', 'dom'],
        // phpredis compiles its session handler against ext/session by default and declares no dependency for it.
        'redis' => ['session'],
    ];

    /**
     * What a macOS build never ships, and why: each links Homebrew's libraries, and the .app
     * links only the OS and its own Frameworks. Toolkits: Angel, 2026-10-09; gstreamer: 2026-11-28.
     */
    private const NOT_ON_DARWIN = [
        'gtk' => 'a macOS build ships AppKit or Raven; GTK and Qt run on a Mac from source for testing',
        'qt' => 'a macOS build ships AppKit or Raven; GTK and Qt run on a Mac from source for testing',
        'gstreamer' => "it links Homebrew's GStreamer, which a macOS build does not ship; AVKit plays video there",
    ];

    /**
     * @param  string  $os  linux or darwin: the OS the binary runs on, as php-ext os-families names it
     * @param  array<string, string>  $directories  name => directory, for the core extensions whose configure check takes a path
     *                                              rather than pkg-config (macOS: iconv and bz2 in the SDK, ldap in the static set)
     */
    public function __construct(
        private readonly Sources $sources,
        private readonly string $os,
        private readonly array $directories = [],
    ) {}

    /**
     * @param  list<string>  $wanted  the app's extension names, or php-ext packages named in full
     * @param  Closure(string): void  $report
     * @param  array<string, list<string>>  $uses  extension => packages whose code calls it
     * @return array{0: list<string>, 1: list<string>, 2: list<array{name: string, package: string, version: string, reference: string, path: string, build_path: string, configure: string, os_families: list<string>, os_families_exclude: list<string>, support_zts: bool, support_nts: bool, apt_build: list<string>, apt_depends: list<string>, apt_recommends: list<string>}>}
     */
    public function resolve(array $wanted, bool $zts, Closure $report, array $uses = []): array
    {
        // Packages named in full first: the extension name each declares stands for it, so a plain ext-redis from the lock is that package too.
        $named = [];
        $wanted = array_map(function (string $name) use (&$named): string {
            $name = strtolower($name);
            if (! str_contains($name, '/')) {
                return $name;
            }
            $package = $this->sources->extension($name);
            $named[$package['name']] = $package;

            return $package['name'];
        }, $wanted);

        $names = [];
        $queue = [...self::BASE[$this->os], ...$wanted];

        while ($queue !== []) {
            $name = array_shift($queue);
            if (in_array($name, self::ALWAYS, true) || in_array($name, $names, true)) {
                continue;
            }
            $names[] = $name;
            array_push($queue, ...(self::NEEDS[$name] ?? []));
        }

        // No RPATH: a library directory of the build machine must never be searched before the system's.
        $args = ['--disable-all', '--disable-cli', '--disable-cgi', '--disable-phpdbg', '--disable-rpath', '--enable-venusian', '--enable-phar'];
        if ($zts) {
            $args[] = '--enable-zts';
        }
        $built = [];
        $packages = [];

        foreach ($names as $name) {
            if (in_array($name, self::UNCOMPILED, true)) {
                throw new RuntimeException("{$name} ships with php-src, but venusian build does not compile it in yet; ask for it on VenusianPHP/build.");
            }
            if ($this->os === 'darwin' && in_array($name, self::UNCOMPILED_DARWIN, true)) {
                throw new RuntimeException("{$name} ships with php-src, but a macOS build has no library for it: neither the macOS SDK nor venusian build's static set carries one; ask for it on VenusianPHP/build.");
            }
            if ($this->os === 'darwin' && isset(self::NOT_ON_DARWIN[$name])) {
                $report("Leaving out {$name}: ".self::NOT_ON_DARWIN[$name]);

                continue;
            }
            if (isset(self::CORE[$name])) {
                $built[] = $name;
                $args[] = isset($this->directories[$name]) ? self::CORE[$name].'='.$this->directories[$name] : self::CORE[$name];

                continue;
            }
            $package = $named[$name] ?? $this->sources->extension($name);
            $families = $package['os_families'];
            if (in_array($this->os, $package['os_families_exclude'], true)) {
                $report("Leaving out {$name}: {$package['package']} {$package['version']} does not build on {$this->os}");

                continue;
            }
            if ($families !== [] && ! in_array($this->os, $families, true)) {
                $report("Leaving out {$name}: {$package['package']} {$package['version']} builds on ".implode(', ', $families).' only');

                continue;
            }
            if (! $package[$zts ? 'support_zts' : 'support_nts']) {
                throw new RuntimeException("{$name} ({$package['package']} {$package['version']}) needs ".($zts
                    ? 'non-thread-safe PHP, and this build compiles ZTS (build.json "zts", else the PHP running the build): run the build with an NTS PHP, or set "zts": false in build.json.'
                    : 'thread-safe PHP, and this build compiles NTS (build.json "zts", else the PHP running the build): run the build with a ZTS PHP (zenusian), or set "zts": true in build.json.'));
            }
            $built[] = $name;
            $packages[] = $package;
            $args[] = $package['configure'];
        }

        $missing = array_diff_key($uses, array_flip([...$built, ...self::ALWAYS]));
        if ($missing !== []) {
            ksort($missing);
            $report('Vendor code also calls, not compiled in: '.implode(', ', array_map(
                fn (string $extension, array $packages): string => $extension.' ('.implode(', ', array_slice($packages, 0, 2)).(count($packages) > 2 ? ' +'.(count($packages) - 2) : '').')',
                array_keys($missing), $missing,
            )).'; add one to build.json extensions if the app needs it');
        }

        return [$built, $args, $packages];
    }
}
