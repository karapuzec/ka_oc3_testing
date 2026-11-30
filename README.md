# ka_oc3_testing

Test platform for OpenCart 3.0.x extensions built on the [Ka Extensions](https://github.com/karapuzec/ka_extensions)
library: PHPUnit tests that boot the OpenCart admin or storefront in CLI, fixtures, fast database snapshots,
a one-command fresh store (clean OpenCart + your packages installed through the admin UI), mail capture and a local
SMTP/IMAP server, and Playwright helpers for browser tests. Module repositories keep their own tests and use this
platform as a dependency. Tested with OpenCart 3.0.1.2 - 3.0.5.1.

See [AGENTS.md](AGENTS.md) for instructions for AI agents.

## Requirements

- PHP 8.1+ CLI with mysqli, zip, gd, curl, mbstring (PHP 7.4 works with `composer config platform-check false`
  and PHPUnit 9.6)
- MySQL or MariaDB with the client tools `mysql` and `mysqldump`
- Composer
- Node.js 18+ and `@playwright/test` for browser tests and the admin UI install step
- Java 11+ only for the mail server tests (GreenMail)

OpenCart, GreenMail and the Ka Extensions package are downloaded by the scripts; nothing third-party is bundled.

## Install

```sh
git clone --depth 1 --branch v1.0.1 https://github.com/karapuzec/ka_oc3_testing
cd ka_oc3_testing && composer install
```

## Contents

| Path | Purpose |
|------|---------|
| `bootstrap.php` | PHPUnit bootstrap: autoload, restores the DB snapshot once per run |
| `src/OcApp.php` | Boots the OC admin or catalog application in CLI, calls controllers (`request()`), models (`model()`), logs in admin/customer |
| `src/TestCase.php` | Base test case: every test runs in a separate process (one OC app per process) |
| `src/Fixtures.php` | `createCustomer`, `updateCustomer`, `createAddress`, `createProduct`, `createOrder`, `createUser`, `createUserGroup`, `setSetting` |
| `src/Uploads.php`, `src/uploads_shim.php` | Test uploads for `OcApp::request(..., $files)`: `TestCase::upload()` makes a `$_FILES` entry accepted by `is_uploaded_file()` / `move_uploaded_file()` in the `\extension\ka_extensions` namespace (e.g. `PostedFiles`) |
| `src/GreenMail.php`, `bin/greenmail.php` | Local SMTP + IMAP server (GreenMail standalone, Java) for mail import tests: `appendMessage()`, `getMessages()`, `sendSmtp()`, `useSmtpForStore()`; `TestCase::requireMailServer()` skips a test without it or without ext-imap |
| `src/Database.php` | DB recreate / import / snapshot / restore through the mysql tools |
| `src/Mail/Test.php`, `src/MailBox.php` | Mail engine `Test`: collects emails instead of sending; `TestCase::getSentMails()`, `clearSentMails()`, `getSentMailsTo()`, `assertMailSent()`; `TestCase::setMailFailure()` makes sending throw like a broken mail server |
| `src/TestResponse.php` | `redirect()` throws `RedirectException` instead of `exit()` |
| `bin/setup-store.php` | One step fresh store: clean OpenCart + packages installed in the admin UI + test SQL + snapshot |
| `bin/install-store.php` | Deploys a clean OpenCart store from the cached clean store archive (default); with `--zip`, `--no-archive` or `KA_TEST_STORE_ARCHIVE=0` installs it from the release zip (`cli_install`) |
| `src/StoreSnapshot.php`, `bin/store-cache.php` | Cache of complete test stores (files + DB dump) after `setup-store.php` installed the packages; `store-cache.php list`, `clear [<db name>]`, `keep <n>` |
| `bin/build-store-archive.php` | (Re)builds the clean store archive: release install into a temporary folder + DB dump, packed into `opencart-<version>.zip` |
| `bin/download-ka-extensions.php` | Prints a Ka Extensions package: built from the latest `v*` tag of the git repository (cached per tag, see `src/KaExtensionsPackage.php`), or the latest release from ka-station.com when git or ka_build is not available |
| `bin/build-package.php` | Builds an `.ocmod.zip` of a Ka module working copy with `ka_build.php` + `ka_gen.php` (public copies of the Ka Extensions repository by default); `--manifest=manifest.other.ini` for another manifest of the working copy |
| `bin/prepare-store.php` | Writes config files, imports SQL, sets the admin password, refreshes modifications, saves a snapshot |
| `bin/db.php` | `snapshot` / `restore` |
| `e2e/helpers.js` | Playwright helpers: admin/customer login, package/extension install, add to cart, checkout, DB restore |
| `e2e/install-packages.js` | Installs packages at Extensions > Installer and extensions at Extensions > Extensions |
| `tests/` | Smoke tests of the platform itself |

## Environment

| Variable | Meaning |
|----------|---------|
| `KA_TEST_STORE_DIR` | Store root (contains `index.php`) |
| `KA_TEST_STORE_URL` | Store URL, e.g. `http://localhost:8090/` |
| `KA_TEST_DB_NAME` | Test database |
| `KA_TEST_DB_SNAPSHOT` | Snapshot restored before each run |
| `KA_TEST_DB_HOST`, `KA_TEST_DB_PORT`, `KA_TEST_DB_USER`, `KA_TEST_DB_PASSWORD`, `KA_TEST_DB_PREFIX` | Database access (defaults: localhost, 3306, root, empty password, `oc_`) |
| `KA_TEST_ERROR_REPORTING` | Optional error_reporting level for the store code |
| `KA_TEST_PHP` | PHP binary used by Playwright helpers (default `php`) |
| `KA_BUILD_TOOLS` | Folder with `ka_build.php` and `ka_gen.php` (used as is) |
| `KA_BUILD_TOOLS_GIT` | Raw url root of the public copies, default `https://raw.githubusercontent.com/karapuzec/ka_extensions/main` |
| `KA_BUILD_TOOLS_URL` | Optional svn repository with `ka_build.o2/ka_build.php` and `ka_gen/ka_gen.php` instead of the github copies |
| `KA_BUILD_SVN` | svn command for `KA_BUILD_TOOLS_URL` and for `ka_build.php` (default `svn`) |
| `KA_TEST_CACHE_DIR` | Folder of the clean store archives (default `~/.cache/ka_oc3_testing`) |
| `KA_TEST_NO_SNAPSHOT` | `1` (or `setup-store.php --no-snapshot`): do not restore a cached complete store, install fresh (the result is cached again) |
| `KA_TEST_SNAPSHOT_KEEP` | Cached complete stores kept per database name (default 3) |
| `KA_TEST_SVN` | svn command for the local `svnversion` / `svn diff` of the store cache key (default `svn`) |
| `KA_TEST_STORE_ARCHIVE` | Clean store archive to deploy (default `<KA_TEST_CACHE_DIR>/opencart-<version>.zip`); `0` installs from the release zip |

## Fresh store and snapshots

```sh
composer install
export KA_TEST_DB_USER=... KA_TEST_DB_PASSWORD=...
php bin/setup-store.php --force --version=3.0.5.1 \
	--dir=/tmp/oc_test --url=http://localhost:8091/ --db=kat_clean --snapshot=/tmp/oc_test.sql \
	--package=$(php bin/download-ka-extensions.php) --package=/src/ka_module \
	--extension=ka_extensions:ka_module --sql=/src/ka_module/tests/fixtures/settings.sql \
	--node-dir=/src/ka_module/tests/e2e
```

1. a clean OpenCart (`install-store.php`), config files and the admin password (`prepare-store.php`). The store is
   unpacked from the clean store archive of the version with its DB dump; the archive is built once on the first run
   (`build-store-archive.php`, run it again to rebuild). `--zip` or `KA_TEST_STORE_ARCHIVE=0` use the release installer
2. a ready `.ocmod.zip` given as `--package` is used as is; for a source folder (svn working copy) the package is
   built with `ka_build.php --out=<temp dir>` (`build-package.php`), exactly like a release: the files changed since
   `start_revision` of `manifest.ini` that match `upload_dirs[]` / `upload_files[]`, and `install.xml` from `ka_gen.php`
3. the packages are uploaded at Extensions > Installer, modifications are refreshed and every `--extension`
   is installed at Extensions > Extensions, in a headless browser (`e2e/install-packages.js`, needs
   `@playwright/test` in `--node-dir`); the PHP built-in server is started for a localhost url
4. `--sql` files (test settings) are imported and the snapshot is saved; test runs restore it in about a second
5. the complete store (files + the snapshot) is cached in `<KA_TEST_CACHE_DIR>/stores/<db>-<key>.zip`. The key covers
   the OpenCart source, dir, url, database, extensions, `--sql` files, the platform setup scripts and every package:
   the checksum of a package file, or for an svn working copy `svnversion` + the checksum of `svn diff` without
   `tests/` (local svn commands, no package build). The next setup with the same key restores the store in about
   a second and skips steps 1-4.

Without packages it gives a plain OpenCart store, which is enough for the platform smoke tests:

```sh
KA_TEST_STORE_DIR=/tmp/oc_test KA_TEST_STORE_URL=http://localhost:8091/ \
KA_TEST_DB_NAME=kat_clean KA_TEST_DB_SNAPSHOT=/tmp/oc_test.sql vendor/bin/phpunit
```

`setup-store.php --package` also accepts a manifest file of a working copy, e.g.
`--package=/src/ka_module/manifest.ka_other.ini`, to build a second module kept in the same repository.

## Mail: capture and GreenMail

`php bin/greenmail.php start` downloads GreenMail standalone (needs Java 11+) and starts SMTP on port 3025 and
IMAP on port 3143 without authentication: every address gets a mailbox, any password works. The IMAP helpers need
the PHP imap extension, which is not bundled with PHP 8.4 (Ubuntu 24.04: `sudo apt install php8.3-imap`,
run the tests with `php8.3`). Without the server or the extension `requireMailServer()` skips the test.
GreenMail 2.1.9+ is required: older versions return NIL for In-Reply-To in the IMAP ENVELOPE (`imap_fetch_overview()`).
`KA_TEST_GREENMAIL_JAR` points to an already downloaded jar.

## Browser tests (e2e helpers)

`e2e/helpers.js` gives Playwright helpers: `adminLogin()`, `installPackage()`, `refreshModifications()`,
`installExtension()`, `customerLogin()`, add to cart and checkout, DB restore. `e2e/install-packages.js` is used by
`setup-store.php` to install packages at Extensions > Installer. Settings: `KA_TEST_STORE_URL`, `KA_TEST_ADMIN_USER`,
`KA_TEST_ADMIN_PASSWORD`, `KA_TEST_PHP`.

## Writing tests

```php
class MyTest extends \KaTesting\TestCase {
	public function testSomething() {
		$oc = $this->bootAdmin();          // or bootCatalog()
		$result = $oc->request('catalog/product/edit', array('product_id' => 42), $post);
		// uploads: $oc->request($route, $get, $post, array('file' => $this->upload('a.txt', 'text')));
		// $result['output'], $result['json'], $result['redirect']
	}
}
```

Each test runs in its own process; pass data between steps through the database.
Use the browser tests (Playwright) for JS-driven flows; run the PHP built-in server with
`PHP_CLI_SERVER_WORKERS=4`, otherwise parallel AJAX requests block.

## Hooking it into a module

1. Get the platform in the test runner of the module, pinned to a tag, and let a local copy override it:

   ```sh
   PLATFORM_DIR=${KA_TEST_PLATFORM_DIR:-tests/platform}
   [ -d "$PLATFORM_DIR" ] || git clone -q --depth 1 --branch "${KA_TEST_PLATFORM_REF:-v1.0.1}" \
   	https://github.com/karapuzec/ka_oc3_testing "$PLATFORM_DIR"
   [ -d "$PLATFORM_DIR/vendor" ] || (cd "$PLATFORM_DIR" && composer install)
   ```

2. In the PHPUnit bootstrap of the module: `require getenv('KA_TEST_PLATFORM_DIR') . '/vendor/autoload.php';`
   (and `bootstrap.php` of the platform for the store snapshot), tests extend `\KaTesting\TestCase`.
3. Build the store with `bin/setup-store.php` (Ka Extensions from `bin/download-ka-extensions.php`, the module
   package or working copy as `--package`), run `$PLATFORM_DIR/vendor/bin/phpunit`.

See `tests/run.sh` of [ka_extensions](https://github.com/karapuzec/ka_extensions) for a complete example.

## Notes

- Database access defaults to `root` with an empty password, the admin of a test store is `admin` / `test`:
  local test stores only.
- Every test runs in its own process (one OpenCart application per process).

## License

GPL-3.0, see [LICENSE](LICENSE). OpenCart is GPL-3.0 as well; it is downloaded, not distributed here.
