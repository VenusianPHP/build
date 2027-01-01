# Agent guidelines — venusian/build

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`).

Before changing build code:

1. Read [`.okf/index.md`](.okf/index.md) first.
2. Open only the linked concepts the task needs.
3. When you learn something durable about **this package**, update the affected concept and append `.okf/log.md`. A concept an agent creates stays `status: draft` until a human verifies it.
4. Keep the bundle at the package root only.
5. Framework knowledge (packaged mode) belongs in `venusian/framework`'s bundle; installer knowledge (tool discovery, `install:sdk`) in `venusian/installer`'s.

## Package rules — 0.12.1

- Composer `venusian/build` **0.12.1**, type `venusian-tool`. PHP `~8.4.27||^8.5.12`, the framework's floor. No bin: the installer loads the classes named under `extra.venusian.commands` and adds them to `venusian`; `venusian install:sdk` requires `venusian/build:^0.12`, so the version stays on the 0.12 line (`tests/PackageTest.php`).
- The framework ships no build code. Everything that describes or packs an app lives here and runs from the app directory. Never add a `build:*` computer command to the framework.
- App facts live in `build.json` at the app root (`App\BuildJson`: `entry` required, every other key defaulted, unknown keys refused by name, `schema/build.schema.json` beside it); machine facts (which docker context builds which target) in `~/.venusian/build/config.json` (`Hosts\UserConfig`). Never `config/build.php`; no secrets in either.
- The app's identity is `config/app.php` `app.id`. The build only checks it: a `build.json` `id` that differs throws, in these words, which stay: `build.json names {id} but config/app.php resolves app.id to {app_id}; make them match, the toolkit engines get pissy when app ids don't match.`
- The build packs any Venusian app: a main application, a sketch, a console tool, a headless service, a hardware app with no toolkit, a windowed app; no database, sqlite or a server database. Nothing in this package names an app, asks what an app is for, or reads a file an app happens to keep (a second composer file, an env file per platform): an app with several builds moves the files into place in its CI before `composer install`.
- `build.json` `entry` is the command the packaged app runs: a script at the app root and the arguments it always gets. The stub runs it as written, the way `php <script> <arguments>` would; the build never chooses, guesses or falls back, and never asks for a sketch. The boot check bootstraps `bootstrap/app.php` and runs no entry script, and opens the default connection only when the build seeded it.
- The app's top-level `assets/` never goes in the phar: `PharBuilder` writes it beside the phar, and every target ships it beside the phar it installs, where the framework's `assetPath()` looks.
- `Build` packs the phar once and hands it to every `Targets\Target` in `build.targets` whose `available()` holds, reporting the rest. Anything that differs by platform lives behind `Target`, never in an `if` on the OS in `Build`.
- macOS (`MacTarget`): php-src compiled natively with the Venusian SAPI and the extensions compiled in (`build-env/macos/recipe.sh`) against the static library set `build-env/macos/libs.sh` pins, at the macOS 14 floor; a `.app` signed under the hardened runtime, a `.dmg`, notarized with the per-user config's Developer ID and notarytool profile.
- Linux (`DebTarget`): a `.deb` compiled in the build image from `build-env/` (`recipe.sh`, `package.sh`), never a downloaded runtime. Core extension flags are `DebTarget::CORE`; every other name is `php-io-extensions/<name>` from Packagist through `Sources\Sources` on `Pin::LINE` (the `0.12.x-dev` branch, else the newest 0.12 tag; never another line), the SAPI at `Pin::SAPI`, keyed by commit, built from its `php-ext` `build-path` and configure flag, left out when its `os-families` leave Linux out. System packages come from the extension's own `extra.venusian.system` (`apt.build` installed in the container when the image lacks them, `apt.depends`/`apt.recommends` into the `.deb`); never a package list in this repository. The image's static libraries are GLFW 3.4, SDL3 (GLFW's unprefixed `wp_fractional_scale_manager_v1_interface` renamed) and libjpeg-turbo (hidden symbols, since Ubuntu and Debian 13 name and version libjpeg differently); Vulkan headers 1.4.309 sit over the system loader's. Docker only through `Hosts\Docker`, so tests record every command.
- Measured facts in [.okf/core/measured-facts.md](.okf/core/measured-facts.md); re-measure before contradicting one. Composer in the stage runs as `[PHP_BINARY, <composer on PATH>]` so its PHP version check sees that same PHP; it ignores `ext-*` requirements (`--ignore-platform-req=ext-*`), which the build compiles into the target's runtime, whatever this machine loads.
- Tests: Pest v5 (v4 does not install under PHP 8.6), temporary directories only, no network, no real `codesign`/`sips`/`iconutil` (recorded through the `$run` closure), no real docker (`Tests\Fakes\FakeDocker`), no real Packagist (`Tests\Fakes\FakeSources`, whose php.net serves 8.4 and so names that minor to `Sources`; the suite passes under any PHP, and `.github/workflows/tests.yml` runs it on 8.4, 8.5 and 8.6); `composer install` runs only against locks that resolve offline. `Build` takes the host name, so every target is tested on any machine.
- Commits in this repository describe one change in the subject and one paragraph.
