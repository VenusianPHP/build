<?php

use Symfony\Component\Filesystem\Filesystem;
use Venusian\Build\App\ManifestReader;

/*
 * The manifest comes from the app's own files: build.json over the
 * defaults, app.name and app.id from config/app.php, sketches from the class
 * files, extensions from composer.lock. No framework boot, no computer command.
 */
beforeEach(function () {
    $this->root = sys_get_temp_dir().'/venusian-manifest-'.bin2hex(random_bytes(4));
    (new Filesystem)->mirror(__DIR__.'/../Fixtures/app', $this->root);
});

afterEach(function () {
    (new Filesystem)->remove($this->root);
});

it('reads name, id, version, sketch and extensions', function () {
    $manifest = (new ManifestReader($this->root))->read();

    expect($manifest->name)->toBe('Star Gazer')
        ->and($manifest->id)->toBe('com.venusian.app')
        ->and($manifest->version)->toBe('2.0.0')
        ->and($manifest->sketch)->toBe('stargazer')
        ->and($manifest->sketches)->toBe(['stargazer'])
        ->and($manifest->extensions)->toBe(['appkit', 'ctype', 'imgdec', 'mbstring'])
        ->and($manifest->build)->toBe(1)
        ->and($manifest->permissions)->toBe([])
        ->and($manifest->targets)->toBe([])
        ->and($manifest->windowed)->toBeTrue()
        ->and($manifest->base_path)->toBe($this->root);
});

it('falls back to every default without build.json, and takes APP_NAME and APP_ID from .env', function () {
    unlink($this->root.'/build.json');
    file_put_contents($this->root.'/.env', "APP_NAME=Stargazer\nAPP_ID=com.venusian.stargazer\nAPP_ENV=local\n");

    $manifest = (new ManifestReader($this->root))->read();

    expect($manifest->name)->toBe('Stargazer')
        ->and($manifest->id)->toBe('com.venusian.stargazer')
        ->and($manifest->version)->toBe('0.1.0')
        ->and($manifest->extensions)->toBe(['appkit', 'ctype', 'mbstring'])
        ->and($manifest->icon)->toBeNull()
        ->and($manifest->category)->toBe('Utility');
});

it('takes a build.json id that matches app.id', function () {
    file_put_contents($this->root.'/.env', "APP_ID=com.venusian.stargazer\n");
    file_put_contents($this->root.'/build.json', '{"id": "com.venusian.stargazer"}');

    expect((new ManifestReader($this->root))->read()->id)->toBe('com.venusian.stargazer');
});

it('throws when build.json and app.id disagree, in the words agreed', function () {
    file_put_contents($this->root.'/.env', "APP_ID=com.venusian.stargazer\n");
    file_put_contents($this->root.'/build.json', '{"id": "org.example.other"}');

    (new ManifestReader($this->root))->read();
})->throws(RuntimeException::class, "build.json names org.example.other but config/app.php resolves app.id to com.venusian.stargazer; make them match, the toolkit engines get pissy when app ids don't match.");

it('tells an app without app.id to add the key', function () {
    file_put_contents($this->root.'/config/app.php', "<?php\n\nreturn ['name' => env('APP_NAME', 'Star Gazer')];\n");

    (new ManifestReader($this->root))->read();
})->throws(RuntimeException::class, "config/app.php has no app.id; add 'id' => env('APP_ID', 'com.venusian.app') under name (framework 0.11 ships it).");

it('carries the app\'s .env, build.env over it, without env_except keys, and APP_ID always', function () {
    file_put_contents($this->root.'/.env', "APP_NAME=Stargazer\nTOOLKIT_BRIDGE=gtk\nNASA_API_KEY=abc\n# comment\nDB_PASSWORD=\"hunter 2\"\n");
    file_put_contents($this->root.'/build.json', '{"env": {"TOOLKIT_BRIDGE": "appkit"}, "env_except": ["DB_PASSWORD", "APP_ID"]}');

    expect((new ManifestReader($this->root))->read()->env)->toBe(['APP_NAME' => 'Stargazer', 'TOOLKIT_BRIDGE' => 'appkit', 'NASA_API_KEY' => 'abc', 'APP_ID' => 'com.venusian.app']);
});

it('is not windowed without a jovian package in the lock', function () {
    $lock = json_decode(file_get_contents($this->root.'/composer.lock'), true);
    $lock['packages'] = array_values(array_filter($lock['packages'], fn (array $p): bool => ! str_starts_with($p['name'], 'jovian/')));
    file_put_contents($this->root.'/composer.lock', json_encode($lock));

    expect((new ManifestReader($this->root))->read()->windowed)->toBeFalse();
});

it('carries summary, description, author, homepage, license, category and zts from build.json', function () {
    file_put_contents($this->root.'/build.json', json_encode(['summary' => 'Sky', 'description' => "A\n\nB", 'author' => 'A <a@b.c>', 'homepage' => 'https://x', 'license' => 'MIT', 'category' => 'Education', 'zts' => true]));

    $manifest = (new ManifestReader($this->root))->read();

    expect([$manifest->summary, $manifest->description, $manifest->author, $manifest->homepage, $manifest->license, $manifest->category, $manifest->zts])
        ->toBe(['Sky', "A\n\nB", 'A <a@b.c>', 'https://x', 'MIT', 'Education', true]);
});

it('takes the app\'s own ext-* requirements from the lock\'s platform list', function () {
    $lock = json_decode(file_get_contents($this->root.'/composer.lock'), true);
    $lock['platform'] = ['php' => '^8.4', 'ext-pdo_sqlite' => '*', 'ext-DOM' => '*'];
    file_put_contents($this->root.'/composer.lock', json_encode($lock));

    expect((new ManifestReader($this->root))->read()->extensions)->toBe(['appkit', 'ctype', 'dom', 'imgdec', 'mbstring', 'pdo_sqlite']);
});

it('reads the default database connection, its sqlite path from database_path()', function () {
    file_put_contents($this->root.'/config/database.php', "<?php return ['default' => env('DB_CONNECTION', 'sqlite'), 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => env('DB_DATABASE', database_path('database.sqlite'))], 'mysql' => ['driver' => 'mysql', 'database' => 'app']]];");

    expect((new ManifestReader($this->root))->read()->database)->toBe(['driver' => 'sqlite', 'database' => $this->root.'/database/database.sqlite']);
});

it('has no database without config/database.php', function () {
    expect((new ManifestReader($this->root))->read()->database)->toBeNull();
});

it('resolves the database with build.json env over .env, as the packaged .env will have it', function () {
    file_put_contents($this->root.'/config/database.php', "<?php return ['default' => env('DB_CONNECTION', 'sqlite'), 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => env('DB_DATABASE', database_path('database.sqlite'))], 'mysql' => ['driver' => 'mysql', 'database' => 'app']]];");
    file_put_contents($this->root.'/.env', "DB_CONNECTION=mysql\n", FILE_APPEND);
    $build = json_decode(file_get_contents($this->root.'/build.json'), true);
    $build['env'] = ['DB_CONNECTION' => 'sqlite'];
    file_put_contents($this->root.'/build.json', json_encode($build));

    expect((new ManifestReader($this->root))->read()->database)->toBe(['driver' => 'sqlite', 'database' => $this->root.'/database/database.sqlite']);
});

it('compiles to the thread safety of the PHP running the build unless build.json says', function () {
    expect((new ManifestReader($this->root, PHP_BINARY, zts: true))->read()->zts)->toBeTrue()
        ->and((new ManifestReader($this->root, PHP_BINARY, zts: false))->read()->zts)->toBeFalse();

    file_put_contents($this->root.'/build.json', json_encode(['version' => '2.0.0', 'zts' => false]));
    expect((new ManifestReader($this->root, PHP_BINARY, zts: true))->read()->zts)->toBeFalse();
});

it('takes the app\'s ext-* requirements from composer.json too, so a lock not updated since they were added still builds them', function () {
    $composer = json_decode(file_get_contents($this->root.'/composer.json'), true);
    $composer['require']['ext-fb'] = '*';
    $composer['require']['ext-ImgDec'] = '*';
    file_put_contents($this->root.'/composer.json', json_encode($composer));

    expect((new ManifestReader($this->root))->read()->extensions)->toContain('fb')
        ->toContain('imgdec');
});

/** An app as the 0.11 skeleton has it: bootstrap/main.php starts a main application and $entry requires it. */
function mainApplication(string $root, string $entry = 'main'): void
{
    file_put_contents($root.'/bootstrap/main.php', "<?php\n\nreturn VenusianVoyager::setup(base_path: dirname(__DIR__))\n    ->withMainApplication(App\\MainApplication::class)\n    ->create();\n");
    file_put_contents($root.'/'.$entry, "#!/usr/bin/env php\n<?php\n\nrequire __DIR__.'/vendor/autoload.php';\n\nfunction main(array \$argv): int\n{\n    \$app = require_once __DIR__.'/bootstrap/main.php';\n    return \$app->handleApplication(\$argv);\n}\n\nmain(\$argv);\n");
}

it('runs the main application through the one root script that requires bootstrap/main.php, not the only sketch', function () {
    mainApplication($this->root, 'stargazer');
    file_put_contents($this->root.'/README.md', "Run it: php stargazer, which requires __DIR__.'/bootstrap/main.php'.\n");

    $manifest = (new ManifestReader($this->root))->read();

    expect($manifest->entry)->toBe('stargazer')
        ->and($manifest->sketch)->toBeNull()
        ->and($manifest->sketches)->toBe(['stargazer']);
});

it('takes the entry script build.json names', function () {
    mainApplication($this->root);
    mainApplication($this->root, 'observatory');
    file_put_contents($this->root.'/build.json', json_encode(['entry' => 'observatory'] + json_decode(file_get_contents($this->root.'/build.json'), true)));

    expect((new ManifestReader($this->root))->read()->entry)->toBe('observatory');
});

it('runs the sketch build.json names in place of the main application', function () {
    mainApplication($this->root);
    file_put_contents($this->root.'/build.json', json_encode(['sketch' => 'stargazer'] + json_decode(file_get_contents($this->root.'/build.json'), true)));

    $manifest = (new ManifestReader($this->root))->read();

    expect($manifest->entry)->toBeNull()->and($manifest->sketch)->toBe('stargazer');
});

it('runs a sketch when bootstrap/main.php starts no main application', function () {
    expect((new ManifestReader($this->root))->read()->entry)->toBeNull();
});

it('refuses several root scripts that require bootstrap/main.php', function () {
    mainApplication($this->root);
    mainApplication($this->root, 'observatory');

    (new ManifestReader($this->root))->read();
})->throws(RuntimeException::class, "Several scripts at the app's root require bootstrap/main.php (main, observatory); set entry in build.json to the one the packaged app runs.");

it('refuses a main application no root script starts, and an entry that is not a file', function (string $entry, string $message) {
    mainApplication($this->root);
    unlink($this->root.'/main');
    if ($entry !== '') {
        file_put_contents($this->root.'/build.json', json_encode(['entry' => $entry] + json_decode(file_get_contents($this->root.'/build.json'), true)));
    }

    expect(fn () => (new ManifestReader($this->root))->read())->toThrow(RuntimeException::class, $message);
})->with([
    'no script' => ['', "bootstrap/main.php starts a main application, but no script at the app's root requires it; set entry in build.json to the script that does."],
    'missing entry' => ['main', 'build.json entry names main, which is not a file in the app.'],
]);

it('builds a named release: its targets, its composer file and lock, and its env file in place of .env', function () {
    mkdir($this->root.'/composer');
    mkdir($this->root.'/env');
    file_put_contents($this->root.'/composer/composer-linux-gtk.json', json_encode(['name' => 'venusian-tests/build-fixture', 'require' => ['php' => '^8.4', 'ext-epoll' => '^0.11']]));
    file_put_contents($this->root.'/composer/composer-linux-gtk.lock', json_encode(['packages' => [['name' => 'jovian/venusian-gtk', 'require' => ['ext-gtk' => '^0.11']]]]));
    file_put_contents($this->root.'/env/linux-gtk.env', "APP_ID=com.venusian.app\nTOOLKIT_DRIVER=gtk\n");
    file_put_contents($this->root.'/.env', "TOOLKIT_DRIVER=appkit\n");
    file_put_contents($this->root.'/build.json', json_encode(['version' => '2.0.0', 'targets' => ['macos-arm64'], 'releases' => [
        'linux-gtk' => ['targets' => ['linux-x86_64', 'linux-arm64'], 'composer' => 'composer/composer-linux-gtk.json', 'env_file' => 'env/linux-gtk.env'],
    ]]));

    $manifest = (new ManifestReader($this->root))->read('linux-gtk');

    expect($manifest->release)->toBe('linux-gtk')
        ->and($manifest->composer)->toBe('composer/composer-linux-gtk.json')
        ->and($manifest->targets)->toBe(['linux-x86_64', 'linux-arm64'])
        ->and($manifest->extensions)->toBe(['epoll', 'gtk'])
        ->and($manifest->windowed)->toBeTrue()
        ->and($manifest->env['TOOLKIT_DRIVER'])->toBe('gtk');
});

it('asks for a release when build.json has releases, and refuses one it does not have', function () {
    file_put_contents($this->root.'/build.json', json_encode(['releases' => ['macos-appkit' => ['targets' => ['macos-arm64']], 'linux-gtk' => ['targets' => ['linux-x86_64']]]]));

    expect(fn () => (new ManifestReader($this->root))->read())->toThrow(RuntimeException::class, 'build.json has releases (macos-appkit, linux-gtk); name the one to build with --release.')
        ->and(fn () => (new ManifestReader($this->root))->read('linux-qt'))->toThrow(RuntimeException::class, 'build.json has no release linux-qt; its releases are macos-appkit, linux-gtk.');
});

it('refuses a release whose files are not in the app, and --release when build.json has no releases', function () {
    file_put_contents($this->root.'/build.json', json_encode(['releases' => ['linux-gtk' => ['targets' => ['linux-x86_64'], 'env_file' => 'env/linux-gtk.env']]]));

    expect(fn () => (new ManifestReader($this->root))->read('linux-gtk'))->toThrow(RuntimeException::class, 'build.json release linux-gtk names env_file env/linux-gtk.env, which is not a file in the app.');

    file_put_contents($this->root.'/build.json', '{}');

    expect(fn () => (new ManifestReader($this->root))->read('linux-gtk'))->toThrow(RuntimeException::class, 'build.json has no releases, so there is no linux-gtk to build; leave --release out.');
});
