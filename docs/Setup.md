# Setup

JoRobo allows you to host all custom extensions for a project — or all extensions of an extension package — in one repository. The goal is to commit all code changes to version control, build installable packages automatically, and maintain consistent code quality.

---

## Table of contents

- [Quick setup](#quick-setup)
- [Folder structure](#folder-structure)
- [Configuration (`jorobo.ini`)](#configuration-joroboini)
- [Available commands](#available-commands)
- [Directory layout by extension type](#directory-layout-by-extension-type)

---

## Quick setup

In an empty repository, run the following commands to create a `composer.json`, add JoRobo as a dependency, and initialise the repository with the selected features:

```bash
composer init
composer require --dev joomla-projects/jorobo
vendor/bin/jorobo init
```

`vendor/bin/jorobo init` copies a default `RoboFile.php` and a `jorobo.dist.ini` into the repository root. Edit `jorobo.dist.ini` (or copy it to `jorobo.ini`) to configure your extension name, version, and deploy targets.

`init` asks which optional features to set up: `codestyle` (php-cs-fixer and PHP_CodeSniffer), `gitignore`, `phpstan` and `tests` (phpunit). To run it without questions, for example in a script or CI, pass `--no-interaction` (`-n`). It then sets up all features except the ones you leave out with `--skip` (repeatable or comma-separated):

```bash
vendor/bin/jorobo init -n                          # everything
vendor/bin/jorobo init -n --skip=phpstan,tests     # JoRobo, codestyle and .gitignore only
```

`--skip` also works interactively; skipped features are not asked for. An unknown feature name stops `init` with an error before anything is written.

---

## Folder structure

The recommended structure is:

```
root/
├─ docs/
├─ src/
└─ tests/
```

An example repository with this layout is [Weblinks](https://github.com/joomla-extensions/weblinks).

The `src/` folder holds your source code in the standard Joomla directory layout, so its contents can be copied directly over a Joomla installation:

```
root/
└─ src/
   ├─ administrator/
   │  └─ components/
   │     └─ com_example/
   │        └─ ...
   ├─ components/
   │  └─ com_example/
   │     └─ ...
   └─ modules/
      └─ mod_example/
         └─ ...
```

---

## Configuration (`jorobo.ini`)

All JoRobo tasks read their settings from `jorobo.ini` in the repository root. A template (`jorobo.dist.ini`) is placed there by `jorobo init`.

### Main section

| Key | Description |
|-----|-------------|
| `extension` | Short name of the extension (e.g. `weblinks`) |
| `version` | Release version (e.g. `5.0.0`) |
| `source` | Source folder relative to the repository root (default: `src`) |
| `target` | Space-separated list of deploy targets to run after a build (e.g. `zip`, `package release`) |

```ini
extension = weblinks
version   = 5.0.0
source    = src
target    = package
```

### `[github]` section

Required for the `release` deploy target. See [Deploy.md](Deploy.md) for details.

```ini
[github]
remote            = origin
branch            = develop
token             = ghp_xxxxxxxxxxxxxxxxxxxx
owner             = my-org
repository        = my-extension
changelog_source  = commits
```

### `[ftp]` section

Required for the `ftp` deploy target. See [Deploy.md](Deploy.md) for details.

```ini
[ftp]
host     = ftp.example.com
port     = 21
user     = ftpuser
password = secret
ssl      = false
target   = /public_html/downloads
```

### `[header]` section

Controls automatic copyright-header injection (used by the `headers` command).

```ini
[header]
files   = php,js
exclude =
text    = "
/**
 * @package     MyExtension
 *
 * @copyright   (C) ##YEAR## My Company
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
"
```

---

## Available commands

All commands are invoked via Robo from the repository root:

```bash
vendor/bin/robo <command>
```

| Command | Description |
|---------|-------------|
| `build` | Compile `src/` into an installable package under `dist/`, then run deploy targets. Pass `--dev` to stamp the version with the current git hash. See [Build.md](Build.md). |
| `bump` | Replace `__DEPLOY_VERSION__` placeholders in source files with the version from `jorobo.ini`. |
| `headers` | Inject or update copyright headers in all `.php` and `.js` files under `src/` as configured in `jorobo.ini`. |
| `map <target>` | Symlink (or junction on Windows) the extension source folders into an existing Joomla installation at `<target>` for live development. |
| `asset-j-s-o-n` | Generate or update `joomla.asset.json` files for web-asset manager registration. |
| `changelog` | Generate or extend `changelog.xml` from the current version history. |

---

## Directory layout by extension type

The `src/` folder must follow the standard Joomla layout so JoRobo can auto-detect the extension types present and build each one correctly.

### Component

```
src/administrator/components/com_name/
src/administrator/components/com_name/name.xml    ← manifest
src/administrator/components/com_name/script.php  ← optional install script
src/components/com_name/
src/api/components/com_name/                      ← optional API layer
src/administrator/language/en-GB/en-GB.com_name.ini
src/administrator/language/en-GB/en-GB.com_name.sys.ini
src/language/en-GB/en-GB.com_name.ini
src/media/com_name/
```

### Module

```
src/modules/mod_name/
src/media/mod_name/
src/language/en-GB/en-GB.mod_name.ini
```

### Plugin

```
src/plugins/type/name/
src/media/plg_type_name/
src/administrator/language/en-GB/en-GB.plg_type_name.ini
```

### Library

```
src/libraries/name/
```

### Template

```
src/templates/name/
```

### Package (multiple sub-extensions)

```
src/administrator/manifests/packages/
├─ pkg_name.xml        ← package manifest
└─ name/
   └─ script.php       ← optional package install script
```

A package repository typically combines several of the layouts above under the same `src/` tree. JoRobo detects all present extension types automatically and builds each one in turn. See [Build.md](Build.md) for the full build pipeline.
