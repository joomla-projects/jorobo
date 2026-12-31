## Additional Tools
### Map into Joomla installation
With the command `vendor/bin/robo map <target>` you can map the extension folders into an existing Joomla installation. Each main extension folder is mapped individually with a symlink. Please note that for this to work in Windows, the command has to be run in an elevated command prompt.

### Add Copyright header
The command `vendor/bin/robo headers` removes the file docblock from each php file in the source folder and adds in the header which has been set up in the `jorobo.ini`.

### Bump version in docblocks
The command `vendor/bin/robo bump` replaces the string `__DEPLOY_VERSION__` in all php files in the source folder with the version set in the `jorobo.ini`.

### Generate joomla.asset.json files
The command `vendor/bin/robo asset:json` will generate a `joomla.asset.json` file for every folder in the `/media` folder inside the source folder. If the file already exists, it will try to add new entries to it. It scans the `css` and `js` folders for css and script files and will try to add the minified version over the normal file, denoted with a `.min.css` or `.min.js` at the end. The `joomla.asset.json` is not necessarily complete, since you still have to add for example dependencies for your assets.

### Add a CI setup
`vendor/bin/jorobo ci` asks for the platform (`github` or `gitlab`) and copies a CI configuration into the project: `.github/workflows/ci.yml` or `.gitlab-ci.yml`. Existing files are not overwritten.

For GitHub, the workflow is then validated with [actionlint](https://github.com/rhysd/actionlint) if `actionlint` is on the `PATH`. Problems are printed and the command exits with 1. Without actionlint, the check is skipped with a note. There is no local validator for the GitLab configuration.

`vendor/bin/jorobo ci --check` only validates the workflows in `.github/workflows/` (`*.yml` and `*.yaml`) and copies nothing. Use it after editing a workflow.
