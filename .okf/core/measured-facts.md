---
type: Concept
title: Measured facts
description: What was measured on 2026-10-08 on a Mac (arm64, macOS 15), a Pi 5 (Debian trixie), the gaming PC and the Jetson (Ubuntu 24.04) about phpmicro, php-bin, static-php-cli, PHPacker, signing, system-linked compiles and Linux desktops. The design rests on these; re-measure before contradicting one.
resource: docs/superpowers/specs/2026-10-08-venusian-build-design.md
tags: [build, phpmicro, php-bin, phpacker, codesign, measured]
status: draft
generated: { by: "claude-fable-5-1", at: "2026-10-08T00:00:00Z" }
sources:
  - id: spec
    resource: docs/superpowers/specs/2026-10-08-venusian-build-design.md
    title: design spec, section "Measured facts"
  - id: dist
    resource: docs/superpowers/specs/2026-10-08-venusian-distribution-design.md
    title: distribution design, section "Measured facts the design rests on"
---

Against `phpacker/php-bin` 0.4.0 (PHP 8.4.15 micro, NTS) and Homebrew-built extensions in `/opt/homebrew/lib/php/pecl/20240924`.[^spec]

1. A stock macOS `micro.sfx` loads shared extensions named in its embedded ini: kqueue, appkit, imgdec, opengl, metal all loaded in one process. An extension built against Homebrew PHP 8.4.25 NTS loads in micro 8.4.15 NTS; the API number (20240924) is what matters.
2. `dl()` does not exist in the micro SAPI.
3. PHPacker's `Combine::encodeINI` parses the ini into an associative array: repeated `extension=` keys collapse to the last. Hence `MicroCombiner` writes the block itself.
4. A relative `extension_dir` in the embedded ini resolves against the working directory, not the executable. Hence the launcher `cd`s.
5. The combined binary keeps the `adhoc, linker-signed` signature `micro.sfx` shipped with; the payload is outside the signed range and macOS runs it. The bundle is still signed as a whole.
6. php-bin Linux binaries are fully static musl and cannot `dlopen`. A glibc micro from static-php-cli 2.8.5 (`SPC_TARGET=native-native-gnu`, `--build-micro`, `--enable-zts` to match the Pi's PHP 8.4.20 ZTS) loads the Pi's own `.so` files: epoll, pcurl, gtk, qt, posi in one process (2026-10-08, Pi 5, Debian trixie, glibc 2.41). micro 8.4.26 loads extensions built for 8.4.20; API 20240924 is what matters, as in fact 1. First compile on the Pi took 23.5 minutes including the zig download; a cached runtime makes a build take seconds.
10. The glibc runtime links its libraries statically and exports their symbols. A `.so` that links the system copy of one of them carries versioned references (`curl_multi_socket_action@CURL_OPENSSL_4`), and those bind to the system `.so`, not the runtime's unversioned exports. pcurl 0.10.0 linked `libcurl.so.4`, so its socket action ran the system libcurl on a `CURLM*` that ext-curl made with the runtime's libcurl and segfaulted inside `libcurl.so.4`. pcurl 0.10.1 links no libcurl on any OS; its unversioned references bind to the runtime's copy, and packaged Stargazer fetched APOD over pcurl on the Pi. The same split would hit any extension that operates on another extension's library handles while linking its own copy of that library.
7. The `zenusian` alias runs the installer under `zhp`, PHP 8.4 ZTS; ZTS extensions cannot load into the NTS runtime. Homebrew installs the NTS twin's extensions in the same path without `-zts` (`/opt/homebrew/lib/php/pecl/20240924` beside `…/20240924-zts`), which `PhpFinder` derives. Shell aliases such as `php84` are invisible to a subprocess, so PATH search is not a source.
8. static-php-cli's registry plugin system exists only on its unreleased main branch (3.0); 2.8.5 is current. Nothing here depends on static-php-cli.
9. `PHP_SAPI` is `micro` in the runtime, and PHP serves `php://fd` under `cli` only; pcurl 0.10.1's `curlSocketStream` is how the framework's pcurl driver wraps curl's sockets there. `PHP_BINARY` is empty unless the ini sets `micro.php_binary`, and the binary runs its embedded payload whatever its arguments: the stub is what turns `<binary> <script inside the phar> …` into a worker run.

Facts 11 to 21, from the distribution design (2026-10-08 and 2026-10-09).[^dist]

11. **System-linked compile works.** In an `ubuntu:24.04` container on the gaming PC
    (Ryzen, 16 cores), PHP 8.4.26 ZTS with epoll, pcurl and gtk copied into `php-src/ext/` and
    enabled by their own `config.m4` flags configured and compiled in 33 s (image build 49 s).
    The binary links only Ubuntu's libraries. `dpkg-shlibdeps` produced
    `libc6 (>= 2.38), libcairo2, libcurl4t64, libglib2.0-0t64, libgtk-4-1 (>= 4.13.5), libonig5,
    libsqlite3-0, libssl3t64, libxml2, libzip4t64, zlib1g`. In a fresh `ubuntu:24.04` with only
    those packages installed: `PHP_SAPI` cli, all three extensions loaded, epoll woke on a socket
    pair, pcurl fetched HTTPS 200 through the system curl 8.5.0. Run on the PC host without
    libzip installed it failed on `libzip.so.4`: the Depends line is what makes it portable.
12. **A second libcurl crashes pcurl.** pcurl.so linked against `libcurl.so.4` carries versioned
    references (`curl_multi_socket_action@CURL_OPENSSL_4`) that bind to the system library even
    inside a runtime that carries its own static libcurl; ext-curl's handles come from the other
    copy and the first socket action segfaults. pcurl `e9df4ce` links no libcurl on any OS.
    System-linked mode cannot hit this: one libcurl per process.
13. **The GTK compile-in failure was a header mix.** zig's bundled glibc headers plus
    `-I/usr/include/aarch64-linux-gnu` from GTK's pkg-config flags gave `unknown type name
    '__intmax_t'`. The distro compiler with the distro headers (fact 11) has no second header set.
14. **The build machine sets the floor for everything it links.** gtk.so built on the Pi's
    Debian 13 (GTK 4.18) demands `libgtk-4-1 (>= 4.15.4)` and will not install on Ubuntu 24.04
    (GTK 4.14.5). Build inside the floor release, never on the host.
15. **GTK 4 by release** (packages.ubuntu.com, packages.debian.org): Ubuntu 22.04 4.6.9,
    Ubuntu 24.04 4.14.2, Debian 12 4.8.3, Debian 13 4.18.6. ext-gtk requires 4.12. Floor: Ubuntu
    24.04 (glibc 2.39, GTK 4.14).
16. **Machines.** Jetson Orin Nano: JetPack 7.2 = Ubuntu 24.04.4, aarch64, glibc 2.39, GTK 4.14.5,
    docker, PHP 8.4.8 ZTS. Gaming PC: Ubuntu 24.04.4, x86_64, glibc 2.39, GTK 4.14.5, docker.
    Pi 5: Debian 13, aarch64, glibc 2.41, GTK 4.18.6, no docker. Arduino UNO Q (specs): Debian 13,
    aarch64. VENTUNO Q (specs): aarch64, 16 GB, OS release unannounced. Luckfox Pico Mini (specs):
    Buildroot/BusyBox, uClibc, 32-bit Cortex-A7, 64 MB; its RISC-V core is a companion MCU, not
    the Linux CPU.
17. **`PHP_SAPI === 'cli'` is how libraries detect a terminal process.** In Stargazer's
    dependencies: symfony/var-dumper (HTML dumps otherwise, seen in the packaged app's log),
    error-handler, process, monolog, guzzle, whoops, collision. The framework's packaged mode
    keys off the phar base path, not the SAPI name.
18. **Linux desktop identity is the app's own** (was shared as `org.venusian.Surface` until
    2026-10-09). The GTK and Qt drivers read `config('app.id')` and refuse without it; the GTK
    session sets GLib's program name to it, so X11 `WM_CLASS` matches the `.desktop` file's
    `StartupWMClass` and the GNOME dock shows the app's icon (Stargazer, gaming PC).
19. **Vendor weight.** Stargazer production vendor: 69 packages, 39.5 MB, of which 21.1 MB (54%)
    is tests, docs and non-PHP files; surface 12.8 MB and framework 10.3 MB lead because path
    repositories copy everything `export-ignore` would drop.
20. **Debian tooling needs no manual dependency list.** `dpkg-shlibdeps` reads the shipped
    binaries and emits Depends with version floors (facts 11, 14).
21. The SAPI binary realpaths its own location (PHP's `executable_location` handling), so a `.app` or `.deb` launcher may be a symlink and `PHP_BINARY` is still the real file; `mktemp` paths on macOS resolve through `/private`.
22. **The 24.04 floor against the catalog** (build image, 2026-10-09): gtk4 4.14.5, Qt 6.4.2,
    glfw3 3.3.10, sdl3 absent, vulkan 1.3.275, egl 1.5, glesv2 3.2, libftdi1 1.5, libusb 1.0.27,
    libpng 1.6.43, libjpeg 2.1.5, libtiff 4.5.1, libcurl 8.5.0. ext-qt compiles against 6.4.2
    except five `QEvent` enumerators in its value checks (DevicePixelRatioChange since 6.6;
    ChildWindowAdded, ChildWindowRemoved, ParentWindowAboutToChange, ParentWindowChange since
    6.7). ext-glfw misses 27 constants and 4 functions of GLFW 3.4, and jovian's GLFW driver
    selects the platform through them; Ubuntu's 3.3 is X11-only. Dev machines: the Mac has SDL3
    3.4.4 and GLFW 3.4.0, the Pi SDL3 3.4.9, GLFW 3.4.0, Qt 6.8.2. The Qt Wayland platform
    plugin is the separate `qt6-wayland` package; the xcb plugin ships in `libqt6gui6t64`.
23. **One `.deb` for Ubuntu 24.04 and Debian 13** (Qt Stargazer, 2026-10-09): of the 41
    Depends and Recommends names an Ubuntu 24.04 build of the full catalog produces, Debian 13
    has no installable `libjpeg8` (its libjpeg is `libjpeg62-turbo`, `.so.62`) and none of
    `libqt6gui6t64`, `libqt6widgets6t64`, `libqt6openglwidgets6t64`: it ships those three as
    `libqt6gui6`, `libqt6widgets6`, `libqt6openglwidgets6`, while keeping `t64` names elsewhere
    (`libqt6core6t64`, `libssl3t64`, `libcurl4t64`). `apt-cache show` answers for a name that
    only appears in other packages' relations; `apt-cache policy` shows no candidate. GLFW 3.4 names one Wayland protocol table without its `_glfw_` prefix
    (`wp_fractional_scale_manager_v1_interface`), which SDL3 also defines. ext-vulkan's constants
    need Vulkan headers 1.4.309; the 24.04 loader exports every core function it calls by name.
24. **The macOS path** (M1 Pro, macOS 15.4.1, CLT SDK 15.4, 2026-10-09): library set (OpenSSL,
    OpenLDAP client, Oniguruma, libjpeg-turbo, libpng, libtiff, GLFW, SDL3, libusb, libftdi
    static; Vulkan loader and MoltenVK as dylibs) 190 s, 70 MB, once per pin set. Stargazer with
    pdo_sqlite + imgdec: compile 100 s, 20 s reused, `.dmg` 30.1 MB. Full catalog: binary 32 MB,
    `.app` 81 MB, `.dmg` 35 MB. Binary links `/System/Library/`, `/usr/lib/`, `@rpath/libvulkan`
    only; minos 14.0. The SDK's LDAP is OpenLDAP 2.4.28, lacking `ldap_destroy` and the sort, VLV
    and password-policy control functions PHP 8.4's ldap calls, so OpenLDAP 2.6.15 is built.
    `hdiutil create -srcfolder` sized a 46 MB-phar image short 5 runs in 6 ("No space left on
    device"); an explicit-size HFS+ image never did. Notarization with a Developer ID: Apple
    accepted Stargazer and the full catalog first time, each within the build's run (390 s
    and 201 s end to end); hardened runtime with `allow-jit` only, library validation on, and
    the Vulkan pair signed by the same team loads.
25. **Stargazer's shipped weight** (`d6818ec` plus its stash commits, 2026-10-09): production
    vendor 42.5 MB with path repositories followed (69 packages), of which 17.0 MB is the path
    packages' `.git` directories, 3.1 MB docs, 1.5 MB tests, 0.65 MB markdown/txt/rst; the
    remaining non-PHP files are 0.7 MB and include `vendor/composer/installed.json`, which
    package discovery reads at run time. The four path packages (framework, surface, appkit,
    venusian-stargazer) ship 27.0 MB and publish 8.2 MB under git's rules. Namespace pruning
    to a fixed point drops 1 package (0.01 MB). A token scan of everything shipped names 40
    extensions, including intl in 32 vendor files (21 guarded), gmp, pgsql, dba and redis. An
    external volume mounted `noowners` refuses `hdiutil attach -mountpoint` on itself.
    Shipped under slice 6 (`c2e8beb`, 2026-10-10): phar 26.2 MB (was 46 MB), `.dmg` 13 MB
    (was 30.1 MB), `.app` 48 MB, `.deb` 6.6 MB (was 17.1 MB); the scan over the stage takes
    16.9 s on the M1 Pro and names 31 extensions vendor code calls that the set leaves out.
26. **linux-armhf under emulation** (Ryzen gaming PC, Ubuntu 24.04, docker 29.7.2, qemu-user-static 8.2.2
    in `binfmt_misc`, 2026-12-15): the first build of a skeleton app, image `ubuntu24.04-armhf-<hash>` from
    `build-env/` included, took 15 minutes; the boot check ran under qemu. The binary is ARMv7, VFPv3 with
    NEON, hard-float calls (`readelf -A`); the `.deb` is 6.1 MB and its Depends (libc6 2.38, libcurl4t64,
    libonig5, libsqlite3-0, libssl3t64) were all present on Debian 13 armhf, which has 64-bit `time_t` as
    Ubuntu 24.04 does. On a Luckfox Pico 86 Panel (RV1106G3, Cortex-A7 at 1.2 GHz, 236 MB) it reports
    `PHP_INT_SIZE` 4; a warm start to exit takes 1.85 s and the process holds 14.8 MB resident.

27. **A Topside 0.12 app on macOS** (M1 Pro, macOS 15.4.1, CLT SDK 15.4, 2026-12-27): Incompare, a
    windowed app on AppKit with Raven, AVKit and Mindbrix, built as PHP 8.4.29 ZTS with ctype, filter,
    mbstring, openssl, pdo, kqueue, multicurl, appkit, avkit, fileinfo, iconv, intl, mindbrix, pcntl,
    pdo_sqlite, raven, tokenizer and curl, the six php-io-extensions from their `0.12.x-dev` branches.
    The app's own code calls `IntlDateFormatter`, `NumberFormatter` and `Normalizer`, and the SDK has
    libicucore's C headers only, so `libs.sh` builds ICU 79.1 static with its data linked in
    (`libicudata.a` is 33.6 MB); intl is no longer refused on macOS. The binary is 66.7 MB, the phar
    34.2 MB, the `.app` 98 MB and the `.dmg` 36.2 MB. The boot check passed on a bundle that could not
    open a window: it bootstraps `bootstrap/app.php` and runs no entry, and Topside 0.12.0 and 0.12.1
    compile Sharp views under `basePath('storage/cache/sharp')`, inside the phar, so the entry stopped
    at `mkdir(): phar error`. With Topside compiling under `storagePath('cache/sharp')` the bundle
    opens its 1200 by 828 window. Signed ad hoc; nothing was notarized in this run.

28. **0.12 apps on other machines** (2026-12-28). Golden Gate (macOS 27.3.1, SDK 27.3, Homebrew PHP 8.4.29 ZTS,
    cmake 4.5.2): the library set, ICU included, and Incompare built from clean copies; the binary's
    minimum macOS is 14.0, the `.dmg` 36.1 MB, and the bundle opens its window there. linux-armhf on the
    gamingpc context (x86_64, qemu): an app made by `venusian new` with Topside and ScrapyardIO (epoll,
    multicurl, ftdi) built as a 6 MB `.deb`, the armhf image built from `build-env/` first since the
    registry had none, and passed the boot check; it was not installed on a machine. linux-arm64 on the
    jetson context: fnk0107 (blend2d, box2d, chardev, drm, evdev, glslang, gpiod, lvgl, miniaudio, posi,
    vulkan) compiled and failed at the final link on two extension defects that only a compiled-in
    build meets: ext-glslang chose its link libraries with a test that ext-blend2d's `-lstdc++` satisfied,
    leaving SPIRV-Tools and the C++ runtime off after its static archive, and ext-lvgl added LVGL's own
    sources to the module's object list only (371 undefined `lv_` references). With both `config.m4`
    files fixed the same tree links into a 137 MB binary. A build takes extensions from Packagist, so
    it meets those fixes once they are published. An app whose extension is not on Packagist
    (ext-wad) stops at "is not on Packagist".

[^spec]: design spec, section "Measured facts"
[^dist]: distribution design, section "Measured facts the design rests on"
