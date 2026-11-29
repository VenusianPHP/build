<?php

/*
 * Run by PharBuilder in a child PHP: php -d phar.readonly=0 pack.php <stage> <output> <metadata json>
 *
 * Files are added by relative name through an iterator that follows
 * symlinks, so a vendor package installed from a path repository (a
 * symlink out of the stage) ships as files like any other.
 *
 * The stub runs the app's main application through its entry script, the
 * way `php <entry>` would, with the arguments after it. An app without one
 * runs its sketch: the stub hands rocket the sketch as its first argument,
 * and any further arguments pass through. Named a script
 * inside itself as the first argument, it runs that script instead, the way
 * `php <script>` would: the framework's process pools spawn PHP_BINARY on
 * their worker script, and in a packaged app PHP_BINARY is this binary.
 */

[, $stage, $output, $metadata] = $argv;
$stage = rtrim($stage, '/');
$metadata = json_decode($metadata, true, flags: JSON_THROW_ON_ERROR);
$entry = $metadata['entry'] ?? null;
$run = is_string($entry) && $entry !== ''
    ? '$argv = $_SERVER[\'argv\'] = ['.var_export($entry, true).', ...array_slice($_SERVER[\'argv\'] ?? [], 1)];'."\n"
        .'$argc = $_SERVER[\'argc\'] = count($argv);'."\n"
        .'require \'phar://\'.__FILE__.\'/\'.'.var_export($entry, true).';'
    : '$argv = $_SERVER[\'argv\'] = [\'rocket\', '.var_export((string) $metadata['sketch'], true).', ...array_slice($_SERVER[\'argv\'] ?? [], 1)];'."\n"
        .'$argc = $_SERVER[\'argc\'] = count($argv);'."\n"
        .'require \'phar://\'.__FILE__.\'/rocket\';';

$files = static function () use ($stage): Generator {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS | FilesystemIterator::CURRENT_AS_PATHNAME),
    );

    foreach ($iterator as $path) {
        if (is_file($path)) {
            yield substr($path, strlen($stage) + 1) => $path;
        }
    }
};

$phar = new Phar($output);
$phar->setMetadata($metadata);
$phar->buildFromIterator($files());
$phar->setStub(<<<PHP
<?php
Phar::interceptFileFuncs();
\$self = ['phar://'.__FILE__.'/', 'phar://'.realpath(__FILE__).'/'];
\$script = \$_SERVER['argv'][1] ?? '';
if (\$script !== '' && (str_starts_with(\$script, \$self[0]) || str_starts_with(\$script, \$self[1]))) {
    \$argv = \$_SERVER['argv'] = array_slice(\$_SERVER['argv'], 1);
    \$argc = \$_SERVER['argc'] = count(\$argv);
    require \$script;
    return;
}
{$run}
__HALT_COMPILER();
PHP);
