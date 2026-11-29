<?php

namespace Venusian\Build\App;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Reads the manifest from the app's own files, without booting the framework.
 *
 * build.json gives the build facts over their defaults. config/app.php is a
 * plain `return [...]` file that calls env(); a child PHP evaluates it with
 * env() answering from .env and the environment, so app.name and app.id come
 * out as the app wrote them. app.id is the app's identity: build.json may
 * repeat it and must then match.
 *
 * A build.json with releases builds one of them: its targets, its composer
 * file (and the lock beside it, composer's <name>.lock) for the extensions, and
 * its env file in place of .env.
 */
final class ManifestReader
{
    /** How an entry script starts the main application: it requires bootstrap/main.php beside it. */
    private const REQUIRES_MAIN = '#require(?:_once)?\s*\(?\s*__DIR__\s*\.\s*[\'"]/bootstrap/main\.php[\'"]#';

    /** @param  bool  $zts  the PHP running the build's thread safety, which the runtime follows unless build.json sets zts (Angel, 2026-10-08) */
    public function __construct(
        private readonly string $app_dir,
        private readonly string $php_binary = PHP_BINARY,
        private readonly bool $zts = PHP_ZTS,
    ) {}

    /** @param  string|null  $release  the build.json release to build; required when build.json has releases */
    public function read(?string $release = null): Manifest
    {
        $build = (new BuildJson($this->app_dir))->read();
        $chosen = $this->release($build, $release);
        $composer = $chosen['composer'] ?? 'composer.json';
        $config = $this->evaluate($build, $chosen['env_file'] ?? '.env');
        $name = (string) ($build['name'] ?? $config['app']['name'] ?? 'Venusian');
        $sketches = $config['sketches'];

        $app_id = $config['app']['id'] ?? null;
        if (! is_string($app_id) || $app_id === '') {
            throw new RuntimeException("config/app.php has no app.id; add 'id' => env('APP_ID', 'com.venusian.app') under name (framework 0.11 ships it).");
        }

        $id = $build['id'] ?? $app_id;
        if ($id !== $app_id) {
            throw new RuntimeException("build.json names {$id} but config/app.php resolves app.id to {$app_id}; make them match, the toolkit engines get pissy when app ids don't match.");
        }

        $lock = $this->lock($composer);
        $extensions = array_map('strtolower', [...$build['extensions'], ...$this->lockExtensions($lock), ...$this->composerExtensions($composer)]);
        $extensions = array_values(array_unique($extensions));
        sort($extensions);

        $env = array_diff_key(
            array_map('strval', [...$config['dotenv'], ...(array) $build['env']]),
            array_flip((array) $build['env_except']),
        );
        $env['APP_ID'] = $id;
        // A sketch named in build.json is run in place of the main application.
        $entry = is_string($build['sketch']) && ! is_string($build['entry']) ? null : $this->entry($build);

        return new Manifest(
            name: $name,
            id: $id,
            version: (string) $build['version'],
            sketch: is_null($entry) ? ($build['sketch'] ?? (count($sketches) === 1 ? $sketches[0] : null)) : null,
            sketches: $sketches,
            icon: $build['icon'],
            extensions: $extensions,
            targets: is_null($release) ? array_values((array) $build['targets']) : array_values($chosen['targets']),
            base_path: $this->app_dir,
            env: $env,
            summary: (string) $build['summary'],
            description: (string) $build['description'],
            author: (string) $build['author'],
            homepage: (string) $build['homepage'],
            license: (string) $build['license'],
            category: (string) $build['category'],
            zts: $build['zts'] ?? $this->zts,
            windowed: $this->windowed($lock),
            build: (int) $build['build'],
            permissions: (array) $build['permissions'],
            database: $config['database'] ?? null,
            entry: $entry,
            release: $release,
            composer: $composer,
        );
    }

    /**
     * The named release, its files checked; [] when build.json has none and none is named.
     *
     * @param  array<string, mixed>  $build
     * @return array{targets?: list<string>, composer?: string, env_file?: string}
     */
    private function release(array $build, ?string $name): array
    {
        $releases = (array) $build['releases'];
        $names = implode(', ', array_keys($releases));

        if (is_null($name)) {
            if ($releases !== []) {
                throw new RuntimeException("build.json has releases ({$names}); name the one to build with --release.");
            }

            return [];
        }

        $release = $releases[$name] ?? throw new RuntimeException($releases === []
            ? "build.json has no releases, so there is no {$name} to build; leave --release out."
            : "build.json has no release {$name}; its releases are {$names}.");

        foreach (['composer', 'env_file'] as $key) {
            if (isset($release[$key]) && ! is_file("{$this->app_dir}/{$release[$key]}")) {
                throw new RuntimeException("build.json release {$name} names {$key} {$release[$key]}, which is not a file in the app.");
            }
        }

        return $release;
    }

    /**
     * The main application's entry script: build.json entry, else, when bootstrap/main.php starts
     * a main application (withMainApplication), the one script at the app's root that requires
     * it. Null for an app that runs sketches only.
     *
     * @param  array<string, mixed>  $build
     */
    private function entry(array $build): ?string
    {
        if (is_string($build['entry'])) {
            if (! is_file("{$this->app_dir}/{$build['entry']}")) {
                throw new RuntimeException("build.json entry names {$build['entry']}, which is not a file in the app.");
            }

            return $build['entry'];
        }

        $bootstrap = "{$this->app_dir}/bootstrap/main.php";
        if (! is_file($bootstrap) || ! str_contains((string) file_get_contents($bootstrap), 'withMainApplication(')) {
            return null;
        }

        $scripts = [];
        foreach (scandir($this->app_dir) ?: [] as $file) {
            $path = "{$this->app_dir}/{$file}";
            if (is_file($path) && preg_match(self::REQUIRES_MAIN, (string) file_get_contents($path)) === 1) {
                $scripts[] = $file;
            }
        }

        return match (count($scripts)) {
            1 => $scripts[0],
            0 => throw new RuntimeException("bootstrap/main.php starts a main application, but no script at the app's root requires it; set entry in build.json to the script that does."),
            default => throw new RuntimeException('Several scripts at the app\'s root require bootstrap/main.php ('.implode(', ', $scripts).'); set entry in build.json to the one the packaged app runs.'),
        };
    }

    /**
     * config/app.php, the sketch names and the parsed env file (.env, or the release's), from a child PHP, evaluated with build.json env over it.
     *
     * @param  array<string, mixed>  $build
     * @return array{app: array<string, mixed>, sketches: list<string>, dotenv: array<string, string>, database: array{driver: string, database: string}|null}
     */
    private function evaluate(array $build, string $env_file): array
    {
        $packaged = json_encode(['env' => (object) (array) $build['env'], 'except' => array_values((array) $build['env_except'])], JSON_THROW_ON_ERROR);
        $process = new Process([$this->php_binary, __DIR__.'/read.php', $this->app_dir, $packaged, $env_file]);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException("Could not read the app's config: ".$process->getErrorOutput().$process->getOutput());
        }

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> the lock beside the composer file (composer.lock for composer.json), or an empty lock */
    private function lock(string $composer): array
    {
        $path = $this->app_dir.'/'.self::lockFor($composer);

        return is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : ['packages' => []];
    }

    /**
     * @param  array<string, mixed>  $lock
     * @return list<string>
     */
    private function lockExtensions(array $lock): array
    {
        $names = [];

        foreach ($lock['packages'] ?? [] as $package) {
            foreach (array_keys($package['require'] ?? []) as $requirement) {
                if (str_starts_with($requirement, 'ext-')) {
                    $names[] = substr($requirement, 4);
                }
            }
        }

        // The app's own composer.json requirements: composer keeps them under platform, not in packages.
        foreach (array_keys($lock['platform'] ?? []) as $requirement) {
            if (str_starts_with((string) $requirement, 'ext-')) {
                $names[] = substr((string) $requirement, 4);
            }
        }

        return $names;
    }

    /**
     * The app's own ext-* requirements as composer.json states them: a lock not updated since one
     * was added lacks it in platform, and the build must not drop it for that.
     *
     * @return list<string>
     */
    private function composerExtensions(string $composer): array
    {
        $path = $this->app_dir.'/'.$composer;
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];

        return array_values(array_map(fn (string $requirement): string => substr($requirement, 4), array_filter(array_keys((array) ($json['require'] ?? [])), fn (mixed $requirement): bool => str_starts_with((string) $requirement, 'ext-'))));
    }

    /** The lock composer keeps beside a composer file, as it names it: foo.json's is foo.lock. */
    public static function lockFor(string $composer): string
    {
        return (string) preg_replace('/\.json$/', '', $composer).'.lock';
    }

    /** A toolkit package in the lock makes a windowed app. @param  array<string, mixed>  $lock */
    private function windowed(array $lock): bool
    {
        foreach ($lock['packages'] ?? [] as $package) {
            if (str_starts_with((string) ($package['name'] ?? ''), 'jovian/')) {
                return true;
            }
        }

        return false;
    }
}
