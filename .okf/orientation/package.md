---
type: Orientation
title: Package
description: venusian/build 0.11.1 — the venusian-tool package that adds `venusian build` to the installer.
resource: composer.json
tags: [orientation, build, installer, 0.11]
status: draft
generated: { by: "claude-fable-5-1", at: "2026-10-08T00:00:00Z" }
sources:
  - id: composer
    resource: composer.json
    title: name, type, extra.venusian.commands
  - id: command
    resource: src/Console/BuildCommand.php
    title: BuildCommand
  - id: test
    resource: tests/PackageTest.php
    title: declared command classes exist
---

# What it is

| Field | Value |
|---|---|
| Name | `venusian/build` 0.11.1[^composer] |
| Type | `venusian-tool`[^composer][^test] |
| PHP | `~8.4.27\|\|^8.5.12` |
| Namespace | `Venusian\Build\` → `src/` |
| Bin | none; `extra.venusian.commands` names `Venusian\Build\Console\BuildCommand`[^composer][^test] |
| Install | `venusian install:sdk` = `composer global require venusian/build` |

The installer's `bin/venusian` reads every installed package of type `venusian-tool` through `Composer\InstalledVersions::getInstalledPackagesByType()` and adds the classes under `extra.venusian.commands`. No package → no `build` command.

# Boundary

The framework ships no build code. This package reads the app's files itself (`build.json`, `config/app.php`, `bootstrap/main.php` and the entry script, `app/Runner/Sketches`, the composer file and its lock) and packs the phar in a child PHP. The framework's only part is packaged mode: where a phar-based app writes, and `assetPath()`, where it reads the `assets/` a build ships beside the phar.[^command]

[^composer]: name, type, extra.venusian.commands
[^command]: BuildCommand
[^test]: declared command classes exist
