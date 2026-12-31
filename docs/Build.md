## Build Process

The build task compiles all source files from the `src/` folder into an installable Joomla extension package under `dist/`. It auto-detects all extension types present in the source tree, processes each one in turn, replaces placeholder tokens, and then hands off to the configured deploy target(s).

### Invoking the build

In your `RoboFile.php`, call:

```php
$this->task(\Joomla\Jorobo\Tasks\Build::class, $params)->run();
```

The default `RoboFile.php` provided by JoRobo exposes this as the `build` command:

```bash
vendor/bin/robo build
```

Pass `dev=true` to stamp the version with the current git commit hash instead of the configured version number:

```bash
vendor/bin/robo build --dev
```

---

### Configuration (`jorobo.ini`)

The build task reads all its settings from `jorobo.ini` in the repository root.

| Key | Description |
|-----|-------------|
| `extension` | Short name of the extension (e.g. `weblinks`) |
| `version` | Release version (e.g. `5.0.0`) |
| `source` | Source folder, relative to the repository root (default: `src`) |
| `target` | Space-separated list of deploy targets to run after the build (e.g. `zip`, `package`, `zip release`) |

Example:

```ini
extension = weblinks
version   = 5.0.0
source    = src
target    = zip
```

---

### Build pipeline

```
Build::run()
  └─ Extension::run()          ← auto-detects sub-extension types
       ├─ Component::run()     ← one per com_* folder
       ├─ Module::run()        ← one per modules/mod_* folder
       ├─ Module::run()        ← one per administrator/modules/mod_* folder
       ├─ Plugin::run()        ← one per plugins/<type>/<name> folder
       ├─ Library::run()       ← one per libraries/<name> folder
       ├─ Template::run()      ← one per templates/<name> folder
       ├─ File::run()          ← when administrator/manifests/files/ exists
       └─ Package::run()       ← when administrator/manifests/packages/ exists
```

**Step 1 – Prepare the output directory**

`dist/<extension>-<version>/` is created (or cleaned if it already exists).

**Step 2 – Auto-detect extension types**

`Extension` scans the source tree and enables only the sub-tasks for structures that are actually present:

| Detected path | Sub-task |
|---|---|
| `src/administrator/components/com_*` | `Component` |
| `src/modules/mod_*` | `Module` (frontend) |
| `src/administrator/modules/mod_*` | `Module` (backend) |
| `src/plugins/<type>/<name>` | `Plugin` |
| `src/libraries/<name>` | `Library` |
| `src/templates/<name>` | `Template` |
| `src/administrator/manifests/files/` | `File` |
| `src/administrator/manifests/packages/` | `Package` |

**Step 3 – Build each sub-extension**

Every sub-task follows the same pattern:

1. Create the target directory inside `dist/<extension>-<version>/`
2. Copy all source files to the target directory
3. Build media assets from `src/media/<ext-name>/` if the folder exists
4. Copy language files from `src/language/` or `src/administrator/language/`
5. Generate the installer XML by replacing file-list placeholders

**Step 4 – Placeholder replacement**

After all sub-extensions have been built, every `.php` and `.js` file in the output directory is scanned for the following tokens, which are replaced with live values:

| Token | Replaced with |
|---|---|
| `##DATE##` | Current date (`Y-m-d`) |
| `##YEAR##` | Current year (`Y`) |
| `##VERSION##` | Version from `jorobo.ini` (or git hash in dev mode) |

**Step 5 – `dist/current` symlink**

A symlink (or junction on Windows) named `dist/current` is created or updated to point at the freshly built `dist/<extension>-<version>/` directory so that scripts and CI jobs always have a stable path to the latest build output.

**Step 6 – Deploy targets**

Each target listed in `jorobo.ini` under `target` is executed in order:

| Target keyword | Task | Description |
|---|---|---|
| `zip` | `Deploy\Zip` | Creates `dist/<extension>-<version>.zip` from the build folder |
| `package` | `Deploy\Package` | Creates a Joomla package ZIP (`pkg-<extension>-<version>.zip`) |
| `release` | `Deploy\Release` | Creates a GitHub release and uploads the ZIP asset |
| `ftp` | `Deploy\FtpUpload` | Uploads the ZIP to an FTP server |

Multiple targets can be combined: `target = zip release` runs `Zip` first, then `Release`.

---

### Installer XML placeholders

The sub-tasks generate installer manifest files by replacing placeholder tokens in the XML files you provide in `src/`. In addition to the date/version tokens above, the following structural placeholders are filled with auto-generated file lists:

| Placeholder | Filled with |
|---|---|
| `##BACKEND_COMPONENT_FILES##` | Files copied to `administrator/components/com_<name>/` |
| `##FRONTEND_COMPONENT_FILES##` | Files copied to `components/com_<name>/` |
| `##API_COMPONENT_FILES##` | Files copied to `api/components/com_<name>/` |
| `##BACKEND_LANGUAGE_FILES##` | Language files for the component backend |
| `##FRONTEND_LANGUAGE_FILES##` | Language files for the component frontend |
| `##MODULE_FILES##` | Files copied to `modules/mod_<name>/` |
| `##FILES##` | Files copied into a plugin directory |
| `##LANGUAGE_FILES##` | Language files for a module or plugin |
| `##MEDIA_FILES##` | Files copied into the `media/` subtree |

#### Component manifest

A component is built from up to three source folders: `administrator/components/com_<name>/`,
`components/com_<name>/` and `api/components/com_<name>/` (Joomla 4+ web services). The manifest lives in the
administrator folder (`administrator/components/com_<name>/<name>.xml`) and is copied to the root of the build.
Each part is only installed if the manifest has a matching section, so a component with an API part needs an
`<api>` block:

```xml
<extension type="component" method="upgrade">
    <name>com_foo</name>
    <version>##VERSION##</version>
    <creationDate>##DATE##</creationDate>

    <files folder="components/com_foo">
        ##FRONTEND_COMPONENT_FILES##
    </files>
    <languages folder="language">
        ##FRONTEND_LANGUAGE_FILES##
    </languages>

    <media folder="media/com_foo" destination="com_foo">
        ##MEDIA_FILES##
    </media>

    <administration>
        <files folder="administrator/components/com_foo">
            ##BACKEND_COMPONENT_FILES##
        </files>
        <languages folder="administrator/language">
            ##BACKEND_LANGUAGE_FILES##
        </languages>
    </administration>

    <api>
        <files folder="api/components/com_foo">
            ##API_COMPONENT_FILES##
        </files>
    </api>
</extension>
```

Leave out the sections for parts your component doesn't have.

---

### Output directory layout

A completed build produces the following structure:

```
dist/
├─ current/                          ← symlink → <extension>-<version>/
├─ <extension>-<version>/            ← installable folder (unzipped)
│  ├─ administrator/
│  │  └─ components/com_<name>/
│  ├─ components/com_<name>/
│  ├─ modules/mod_<name>/
│  ├─ plugins/<type>/<name>/
│  ├─ media/
│  ├─ language/
│  └─ <name>.xml                     ← root manifest (copied from component)
└─ <extension>-<version>.zip         ← if target = zip
```

---

### Developer mode

When `dev=true` is passed, `JTask` runs `git rev-parse --short HEAD` and replaces the configured version with `git<hash>` (e.g. `git3f2a1c4`). The build output folder is named accordingly and `##VERSION##` tokens in all files reflect the hash. This is useful for nightly or PR builds where a precise version number is not meaningful.

```bash
vendor/bin/robo build --dev
```
