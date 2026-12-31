## Deploy Process

Deploy targets run automatically at the end of a [build](Build.md), as set by the `target` key in `jorobo.ini`. They package and publish the compiled output from `dist/current/`. Several targets can be chained by separating them with spaces. Target names are not case-sensitive.

```ini
; jorobo.ini examples
target = zip
target = zip release
target = package ftp
```

---

### Available targets

| Keyword | Class | Description |
|---|---|---|
| `zip` | `Deploy\Zip` | Installable ZIP of a single extension |
| `package` | `Deploy\Package` | One ZIP per extension, wrapped in a Joomla package ZIP |
| `release` | `Deploy\Release` | GitHub release with changelog and uploaded archive |
| `ftp` | `Deploy\FtpUpload` | FTP/FTPS upload of the ZIP or package ZIP |

> **Dependency note:** `ftp` and `release` both need an archive to upload. Always place `zip` or `package` before them in the `target` list.

An unknown target name stops the build with an error before anything is deployed.

---

### `zip` – Installable ZIP of a single extension

**Produces:** `dist/<extension>-<version>.zip` (an existing archive with the same name is replaced)

Joomla expects the extension manifest in the root of an installable ZIP. The `zip` target therefore picks the folder that becomes the root of the archive:

1. If `dist/current/` contains a manifest (`*.xml`) in its root, the whole build folder is zipped. This is the case for components, whose manifest the build copies to the root.
2. Otherwise, if the build contains exactly one module (site or administrator), plugin, template or library, that extension's folder (e.g. `plugins/system/foo/`) becomes the root of the archive.
3. If the build contains several extensions and no manifest in its root, the target fails with an error. Use the `package` target for those builds.

```ini
target = zip
```

---

### `package` – Joomla Package ZIP

**Produces:** `dist/pkg-<extension>-<version>.zip` (an existing archive with the same name is replaced)
**Also creates:** `dist/pkg-<extension>-current.zip`, a hard link on Windows and a symlink elsewhere, always pointing to the latest package

A Joomla [package extension](https://docs.joomla.org/Package) bundles several extensions into one installable archive. The `package` target builds a separate ZIP for every extension found in `dist/current/`, then combines those ZIPs with the package manifest into the final package archive.

#### Step 1 – Individual extension ZIPs (`dist/zips/`)

| Extension | ZIP filename | Content taken from `dist/current/` |
|---|---|---|
| Component (`com_*`) | `com_<name>.zip` | `administrator/components/com_<name>/`, `components/com_<name>/`, `api/components/com_<name>/`, `media/com_<name>/`, the manifest `<name>.xml` from the build root and the optional `script.php` from the administrator folder. Language files are taken from `src/administrator/language/<tag>/` (`com_<name>.ini`, `com_<name>.sys.ini`) and `src/language/<tag>/` (`com_<name>.ini`). |
| Site module (`mod_*`) | `mod_<name>.zip` | `modules/mod_<name>/` |
| Administrator module (`mod_*`) | `mod_<name>.zip` | `administrator/modules/mod_<name>/` |
| Plugin | `plg_<type>_<name>.zip` | `plugins/<type>/<name>/` |
| Library | `lib_<name>.zip` | `libraries/<name>/` (the `lib_` prefix is only added if the folder name doesn't already start with `lib`) |
| Template | `tpl_<name>.zip` | `templates/<name>/` |

#### Step 2 – Package ZIP

All ZIPs from `dist/zips/` are combined with:

- `administrator/manifests/packages/pkg_<extension>.xml` (package manifest)
- `administrator/manifests/packages/<extension>/script.php` (optional install script)
- package language files matching `pkg_<extension>*.ini` from `administrator/manifests/packages/pkg_<extension>/language/<tag>/`

The result is written to `dist/pkg-<extension>-<version>.zip`.

```ini
target = package
```

#### Required source structure

The build copies the package manifest and optional script from the **source** folder:

```
src/administrator/manifests/packages/
├─ pkg_<extension>.xml
└─ <extension>/
   └─ script.php   (optional)
```

Keep the package language files in `src/language/<tag>/pkg_<extension>.sys.ini`. Files under `src/administrator/language/` are currently not added to the package ZIP.

The `<files>` list in the package manifest is not generated. It has to list every extension ZIP from step 1 by hand.

---

### `release` – GitHub Release

**Produces:** A GitHub pre-release at `github.com/<owner>/<repository>/releases/tag/<version>` with the archive attached.

#### Prerequisites

Configure the `[github]` section in `jorobo.ini`:

```ini
[github]
remote     = origin
branch     = develop
token      = ghp_xxxxxxxxxxxxxxxxxxxx
owner      = my-org
repository = my-extension
```

The `token` needs permission to read and create releases and to upload release assets (`repo` scope for a classic token, or `Contents: read and write` for a fine-grained token). Pushing the commit and the tag uses your local git credentials for `remote`.

The token is sent in the `Authorization` header and SSL certificates are verified. If your PHP's curl has no CA bundle configured (common on XAMPP), the upload fails with a certificate error. Set `curl.cainfo` in `php.ini` in that case.

#### What it does

1. **Collects the changes** from the GitHub API, either commits (`changelog_source = commits`) or merged pull requests (`changelog_source = pr`). Only changes newer than the publication date of the repository's latest release are used. GitHub doesn't count pre-releases as "latest".
2. **Updates `CHANGELOG.md`** with Robo's changelog task, if there are changes.
3. **Commits and pushes** `CHANGELOG.md` to the configured `branch` on `remote`.
4. **Creates and pushes a git tag** named after the version.
5. **Creates a GitHub pre-release** named `<extension> <version>`, with the list of changes as the release body.
6. **Uploads the archive** to the release: `pkg-<extension>-<version>.zip` if `package` is in `target`, otherwise `<extension>-<version>.zip`. Set `assets` to upload other or several files.

Before step 2, the task checks that every file to upload exists. If one is missing, it stops with an error before anything is committed or pushed.

#### `changelog_source` values

| Value | Source |
|---|---|
| `commits` (default) | First line of each commit message |
| `pr` | Titles of merged pull requests; closed but unmerged pull requests are skipped |

#### Several release assets

`assets` is a space-separated list of the files to upload, in this order. Each file is uploaded under its own file name.

| Entry | File |
|---|---|
| `zip` | `dist/<extension>-<version>.zip`, created by the `zip` target |
| `package` | `dist/pkg-<extension>-<version>.zip`, created by the `package` target |
| anything else | A path relative to the project root; `##VERSION##` is replaced. Paths with spaces aren't supported. |

```ini
target = zip package release

[github]
; upload the single ZIP, the package and a checksum file
assets = "zip package dist/checksums-##VERSION##.txt"
```

Without `assets`, only the archive from step 6 is uploaded. The targets that create the archives must run before `release`.

```ini
target = zip release

[github]
remote            = origin
branch            = main
token             = ghp_xxxx
owner             = my-org
repository        = my-extension
changelog_source  = commits
```

---

### `ftp` – FTP / FTPS Upload

**Uploads:** `<extension>-<version>.zip` or `pkg-<extension>-<version>.zip` to an FTP server.

Configure the `[ftp]` section in `jorobo.ini`:

```ini
[ftp]
host     = ftp.example.com
port     = 21
user     = ftpuser
password = secret
ssl      = false
target   = /public_html/downloads
```

| Key | Description |
|---|---|
| `host` | FTP server hostname |
| `port` | Port (default `21`) |
| `user` | FTP username |
| `password` | FTP password |
| `ssl` | `true`, `1`, `on` or `yes` to use FTPS (explicit TLS via `ftp_ssl_connect`) |
| `target` | Remote directory to upload into; it must already exist |

If `package` appears anywhere in the `target` list, `pkg-<extension>-<version>.zip` is uploaded; otherwise `<extension>-<version>.zip`. The file keeps its name on the server. After logging in, the connection switches to passive mode (`PASV`).

The upload fails with an error if the connection, the login, changing to the `target` directory or the upload itself fails.

```ini
target = zip ftp
; or
target = package ftp
```

---

### Combining targets

Targets run in the order they appear in `target`. If a target reports an error, the build stops and the remaining targets are skipped. Common combinations:

| `target` value | What happens |
|---|---|
| `zip` | Build output → single ZIP |
| `package` | Build output → per-extension ZIPs → package ZIP |
| `zip release` | Single ZIP, then GitHub release with that ZIP uploaded |
| `package release` | Package ZIP, then GitHub release with that package ZIP uploaded |
| `zip ftp` | Single ZIP, then FTP upload |
| `package ftp` | Package ZIP, then FTP upload |
| `zip release ftp` | Single ZIP, GitHub release, FTP upload |
