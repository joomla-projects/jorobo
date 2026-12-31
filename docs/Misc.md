## Additional Tools
### Map into Joomla installation
With the command `vendor/bin/robo map <target>` you can map the extension folders into an existing Joomla installation. Each main extension folder is mapped individually with a symlink. Please note that for this to work in Windows, the command has to be run in an elevated command prompt.

### Add Copyright header
The command `vendor/bin/robo headers` removes the file docblock from each php file in the source folder and adds in the header which has been set up in the `jorobo.ini`.

### Bump version in docblocks
The command `vendor/bin/robo bump` replaces the string `__DEPLOY_VERSION__` in all php files in the source folder with the version set in the `jorobo.ini`.

### Generate joomla.asset.json files
The command `vendor/bin/robo asset:json` will generate a `joomla.asset.json` file for every folder in the `/media` folder inside the source folder. If the file already exists, it will try to add new entries to it. It scans the `css` and `js` folders for css and script files and will try to add the minified version over the normal file, denoted with a `.min.css` or `.min.js` at the end. The `joomla.asset.json` is not necessarily complete, since you still have to add for example dependencies for your assets.

### Check the setup
The command `vendor/bin/jorobo doctor` checks whether a project and the PHP installation are ready for JoRobo:

- the PHP extensions JoRobo needs (`dom`, `simplexml`, `zip`), plus `curl` for the `release` target and `ftp` for the `ftp` target when those targets are configured
- that `jorobo.ini` exists (falling back to `jorobo.dist.ini` with a warning), can be parsed, sets `extension`, `version` and `source`, and that the source folder exists
- values that still contain `##…##` placeholders, e.g. `extension = ##PROJECT##` right after `jorobo init`. Placeholders in the main section are errors; in other sections such as `[header]` they are warnings. `##YEAR##` and `##DATE##` are fine, because the headers task replaces them itself.
- whether symlinks can be created, which `robo map` and the `dist/current` link of `robo build` need. On Windows this requires Developer Mode or an elevated shell.

The command exits with 1 if a check failed, so it can be used in scripts. Warnings don't change the exit code.

`doctor` is a `jorobo` command rather than a Robo command because it has to work before the project is set up correctly: it doesn't depend on the project's `RoboFile.php`, and it reports a missing or broken `jorobo.ini` instead of failing on it like the Robo tasks do.
