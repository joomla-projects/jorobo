# JoRobo Documentation

JoRobo is a [Robo.li](https://robo.li) task library for Joomla! extension development. It covers the full lifecycle from a fresh repository to a published release:

- **Organise** your source code in a single repository using the standard Joomla directory layout
- **Build** all extension types (components, modules, plugins, libraries, templates, packages) into installable ZIP files
- **Deploy** builds as a GitHub release, FTP upload, or plain ZIP
- **Map** your source directly into a running Joomla installation via symlinks for live development
- **Maintain** copyright headers, version placeholders, and web-asset manifests across your codebase

---

## Prerequisites

| Requirement | Version |
|-------------|---------|
| PHP | 8.1 or later |
| Composer | 2.x |
| Git | any recent version |

---

## Quick start

```bash
# 1. Create composer.json (follow the interactive prompts)
composer init

# 2. Add JoRobo as a dev dependency
composer require --dev joomla-projects/jorobo

# 3. Initialise the repository (copies RoboFile.php and jorobo.dist.ini)
vendor/bin/jorobo init
```

Edit `jorobo.dist.ini` (or copy it to `jorobo.ini`) to set your extension name, version, and deploy targets, then run your first build:

```bash
vendor/bin/robo build
```

---

## Command overview

| Command | Description |
|---------|-------------|
| `vendor/bin/robo build` | Compile `src/` into an installable package under `dist/` and run configured deploy targets |
| `vendor/bin/robo build --dev` | Same as above, but stamps the version with the current git commit hash |
| `vendor/bin/robo map <target>` | Symlink extension folders into an existing Joomla installation at `<target>` |
| `vendor/bin/robo unmap <target>` | Remove the links created by `map` from the Joomla installation at `<target>` |
| `vendor/bin/robo headers` | Inject or update copyright headers in all source files |
| `vendor/bin/robo bump` | Replace `__DEPLOY_VERSION__` placeholders with the version from `jorobo.ini` |
| `vendor/bin/robo asset:json` | Generate or update `joomla.asset.json` files for the web-asset manager |
| `vendor/bin/robo changelog` | Generate or extend `changelog.xml` from version history |

---

## Documentation

| Topic | Description |
|-------|-------------|
| [Setup](Setup.md) | Repository structure, `jorobo.ini` configuration, and first-time initialisation |
| [Build](Build.md) | Build pipeline, auto-detection of extension types, placeholder tokens, and output layout |
| [Deploy](Deploy.md) | Deploy targets: `zip`, `package`, `release` (GitHub), and `ftp` |
| [Additional Tools](Misc.md) | `map`, `headers`, `bump`, and `asset:json` in detail |
