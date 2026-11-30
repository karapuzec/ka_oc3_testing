# Instructions for AI agents

How to use this platform when writing or running tests for an OpenCart 3 module.
Human-oriented setup is in [README.md](README.md). Follow this file when you are an agent.

## What this is

`ka_oc3_testing` is the shared test platform for OpenCart 3.0.x modules built on Ka Extensions.
It boots the OpenCart admin or catalog in CLI (PHPUnit), installs a fresh store and packages
through the admin UI, restores a database snapshot once per run, captures mail, and provides
Playwright helpers for browser tests.

The platform itself is not a module. Module repositories keep their own tests and pull this
code in as `tests/platform` (preferred) or point to a copy with `KA_TEST_PLATFORM_DIR`.
Target: PHP 8.1+ and OpenCart 3.0.5.x; tested on PHP 8.4 with OpenCart 3.0.5.1.

## Attach it to a module

Get a pinned copy into the module's `tests/platform` (a tag, not an unpinned branch),
or point `KA_TEST_PLATFORM_DIR` at another checkout:

```sh
PLATFORM_DIR=${KA_TEST_PLATFORM_DIR:-tests/platform}
[ -d "$PLATFORM_DIR" ] || git clone -q --depth 1 --branch "${KA_TEST_PLATFORM_REF:-v1.0.1}" \
	https://github.com/karapuzec/ka_oc3_testing "$PLATFORM_DIR"
```

Do not edit files under `tests/platform`; change the platform in this repository and then
update the pinned tag or `KA_TEST_PLATFORM_DIR`.

Typical layout of a module's `tests/`:

| Path | Purpose |
|------|---------|
| `platform/` | This platform (git clone, pinned tag). Not part of the module package. |
| `controller/` | PHPUnit tests (`extends \KaTesting\TestCase`). Some modules use a module-specific name instead. |
| `e2e/` | Playwright specs, `package.json`, `playwright.config.js`. `@playwright/test` is installed here, not in `platform/`. |
| `fixtures/` | Test data: SQL, sample files, schemas. Call this **test data** in reports and comments, not "fixtures". Existing modules often use this directory name; `KaTesting\Fixtures` / `$this->fixtures()` is the platform helper class. |
| `bootstrap.php` | Includes `platform/bootstrap.php` (autoload + one snapshot restore per run). |
| `phpunit.xml.dist` | Module test suite. Do not commit a local `phpunit.xml`. |
| `run.sh` | `setup`, `phpunit`, `e2e` (default: all three). |
| `config.local.sh.dist` | Template for local database and paths. Copy to `config.local.sh` (do not commit the copy). |
| `.htaccess` | Deny web access to `tests/`. |

Exclude `tests/**` from the module package (`exclude_files[]` in `manifest.ini`; `tests/` is
outside `upload_dirs[]`). Do not commit `e2e/node_modules`, `e2e/test-results`, or `.phpunit.result.cache`.

On the first run in `tests/platform`: `composer install`. PHPUnit is then
`tests/platform/vendor/bin/phpunit`. For browser tests and `setup-store.php`:
`cd tests/e2e && npm install --no-audit --no-fund && npx playwright install chromium`.

## Environment

Requirements: PHP 8.1+ CLI with mysqli, zip, gd, curl, mbstring; MySQL/MariaDB plus `mysql`
and `mysqldump`; Composer; Node.js 18+ for Playwright; Java 11+ and the PHP imap extension
only for GreenMail tests (the imap extension is not bundled with PHP 8.4).

| Variable | Meaning |
|----------|---------|
| `KA_TEST_STORE_DIR` | Store root (must be **outside** the module checkout; `setup` may delete it) |
| `KA_TEST_STORE_URL` | Store URL, e.g. `http://localhost:8091/` |
| `KA_TEST_DB_NAME` | Test database (one database per module; do not reuse another module's store or DB) |
| `KA_TEST_DB_SNAPSHOT` | SQL snapshot restored once per PHPUnit run |
| `KA_TEST_DB_HOST`, `KA_TEST_DB_PORT`, `KA_TEST_DB_USER`, `KA_TEST_DB_PASSWORD`, `KA_TEST_DB_PREFIX` | Database access (defaults: localhost, 3306, root, empty password, `oc_`) |
| `KA_TEST_ADMIN_USER`, `KA_TEST_ADMIN_PASSWORD` | Browser login (defaults: `admin` / `test`) |
| `KA_TEST_PLATFORM_DIR` | Alternative platform path |
| `KA_TEST_PHP` | PHP binary for Playwright helpers (default `php`) |
| `KA_TEST_ERROR_REPORTING` | Leave unset so the store runs with `E_ALL` |
| `KA_TEST_KA_EXTENSIONS_GIT` | Local Ka Extensions git clone used to build the package (default: a cached clone) |
| `KA_TEST_NO_SNAPSHOT` | `1` forces a fresh `setup-store.php` even when a cached complete store exists |

Database defaults are for local test stores only. Put real credentials in `tests/config.local.sh`.

## Fresh store

`bin/setup-store.php` is the one-step pipeline: clean OpenCart, packages installed in the
admin UI, optional test-data SQL, then a snapshot. `tests/run.sh setup` of a module wraps it.

```sh
export KA_TEST_DB_USER=... KA_TEST_DB_PASSWORD=...
php bin/setup-store.php --force --version=3.0.5.1 \
	--dir=/tmp/oc_module_store --url=http://localhost:8091/ --db=kat_module --snapshot=/tmp/oc_module_store.sql \
	--package=$(php bin/download-ka-extensions.php) --package=/path/to/module \
	--extension=ka_extensions:ka_module --sql=/path/to/module/tests/fixtures/settings.sql \
	--node-dir=/path/to/module/tests/e2e
```

`--package` accepts a ready `.ocmod.zip` or a module working copy (built with `ka_build.php`,
**committed changes only** — commit the module before `setup`). `--package=.../manifest.other.ini`
builds a second module from the same working copy. `--extension=type:code` installs that
extension after the packages are uploaded. Without packages you get a plain OpenCart store,
which is enough for the platform smoke tests in `tests/`.

**Ka Extensions** must come from `php bin/download-ka-extensions.php`. That script builds the
package from the latest `v*` tag of a local git clone (`src/KaExtensionsPackage.php`; cached
per tag, fetched at most once a day). Point `KA_TEST_KA_EXTENSIONS_GIT` at an existing clone
if you already have one. Do not set `KA_TEST_KA_EXTENSIONS_GIT=0` and do not download the
zip from ka-station.com unless git or `ka_build` is unavailable.

A complete store (files + snapshot) is cached under `~/.cache/ka_oc3_testing/stores/` and
reused when the inputs match, so a later `setup` with the same packages is about a second.
`KA_TEST_NO_SNAPSHOT=1` or `--no-snapshot` installs fresh and caches the result again.

Some paid modules show Register instead of Install in the Ka Extensions list. Those modules
run their own `tests/bin/install-*.php` after `setup-store.php`, then save the snapshot again
with `php bin/db.php snapshot ...`.

## Run PHPUnit and e2e

In a module, prefer its wrapper:

```sh
tests/run.sh                            # setup + phpunit + e2e
tests/run.sh setup                      # fresh store and snapshot only
tests/run.sh phpunit e2e                # reuse the store
tests/run.sh --group=admin phpunit      # one PHPUnit group
```

Platform smoke tests (plain store, `KA_TEST_STORE_*` and `KA_TEST_DB_*` already set):

```sh
vendor/bin/phpunit
```

PHPUnit tests extend `\KaTesting\TestCase`. Each test runs in its own process, so boot one
application per test (`bootAdmin()` or `bootCatalog()`). Share data through the database,
not through PHP state.

```php
class MyTest extends \KaTesting\TestCase {
	public function testSomething() {
		$oc = $this->bootAdmin();
		$id = $this->fixtures()->createProduct(array('name' => 'Test product'));
		$result = $oc->request('catalog/product/edit', array('product_id' => $id));
		// $result['output'], $result['json'], $result['redirect']
		// uploads: $oc->request($route, $get, $post, array('file' => $this->upload('a.txt', 'text')));
	}
}
```

Use Playwright only for JS-driven flows. Start the PHP built-in server with
`PHP_CLI_SERVER_WORKERS=4`, otherwise parallel AJAX requests block. Helpers:
`tests/platform/e2e/helpers.js` (`adminLogin`, `customerLogin`, `installPackage`,
`addToCart`, `checkout`, `restoreDatabase`, `blockExternalRequests`).

Keep tests fast: prefer PHPUnit; keep e2e few; do not make tests depend on each other;
create test data in the test (or with `$this->fixtures()` / `$this->uniq()`); the snapshot
is restored once per run, not after every test.

## Database snapshot and reset

- `setup-store.php` saves `--snapshot` after install (and caches the complete store).
- `platform/bootstrap.php` restores `KA_TEST_DB_SNAPSHOT` into `KA_TEST_DB_NAME` once per PHPUnit run (`KA_TEST_DB_RESTORED`).
- `php bin/db.php snapshot <db_name> <file.sql>` and `php bin/db.php restore <db_name> <file.sql>` for a manual reset (for example after a module install script).
- Playwright `globalSetup` can call `restoreDatabase()` from `e2e/helpers.js`.
- `php bin/store-cache.php list` / `clear [<db name>]` / `keep <n>` manages cached complete stores.

## Mail

The store mail engine is set to `Test`: outgoing mail is collected, not sent.
`$this->getSentMails()`, `clearSentMails()`, `getSentMailsTo()`, `assertMailSent()`,
`setMailFailure()` (sending throws, like a broken server). Never send mail to real addresses.

For tests that need a real SMTP/IMAP server: `php bin/greenmail.php start` (Java 11+;
SMTP 3025, IMAP 3143, no authentication). `$this->requireMailServer()` skips the test when
the server or ext-imap is missing. `php bin/greenmail.php status` / `stop`.

## Debugging requirements

Run module tests so deprecated Ka API calls and PHP notices are visible. Fail the run if they appear.

1. **Full error reporting.** Leave `KA_TEST_ERROR_REPORTING` unset (`bootstrap.php` uses `E_ALL`,
   `display_errors=1`). `OcApp` restores the PHP error handler so notices reach PHPUnit, not
   only the OpenCart log. In the module `phpunit.xml.dist` set
   `convertNoticesToExceptions="true"` and `convertWarningsToExceptions="true"`.
2. **Active assertions.** `zend.assertions=1` (and preferably `assert.exception=1`). A typical
   way: a small ini with `zend.assertions=1` and `PHP_INI_SCAN_DIR=":/path/to/that/dir"`, or
   `php -d zend.assertions=1`. Many production PHP builds ship with `zend.assertions=-1`;
   without the override, `assert()` is compiled out and deprecated-API checks do nothing.
3. **`KA_DEBUG_DEPRECATED`.** In tests that exercise admin and catalog flows, define
   `KA_DEBUG_DEPRECATED` as `1` (`define('KA_DEBUG_DEPRECATED', 1);` before booting, or in a
   dedicated test group). Fail if a deprecated Ka API assertion or message appears, including
   `kamodel_`, `tbl_`, legacy `kamodel()`, `setOutput()`, and `kadb`. Never leave this flag
   enabled on a production or live store.
4. **Store log.** After a run, check `$KA_TEST_STORE_DIR/system/storage/logs/` (usually `error.log`)
   for notices and warnings that did not become PHPUnit exceptions.

## Rules

- Never edit OpenCart core files in the test store or in a source tree.
- Never touch live sites or live databases. Test stores and databases are local only.
- Put new tests and fixes on side branches of the module. Do not merge into the module's
  main branch without the owner's word.
- Change this platform in its own repository, not through a module's `tests/platform` copy.
- Commit module changes before `setup`: `ka_build.php` packs only committed files.
- In reports and comments say **test data**, not "fixtures".
- Keep the suite fast (see above). Mail stays on the Test engine or GreenMail.
- Do not leave `KA_DEBUG_DEPRECATED` enabled outside the test store.

## Logs and screenshots

| Where | What |
|-------|------|
| Terminal | PHPUnit output; `setup-store.php` command log |
| `$KA_TEST_STORE_DIR/system/storage/logs/` | OpenCart `error.log` and other store logs |
| `tests/e2e/test-results/` | Playwright artifacts (typical config: `screenshot: 'only-on-failure'`, `trace: 'retain-on-failure'`) |

Do not commit logs, screenshots, traces, or `test-results/`. Keep them next to the module tests
or under `/tmp` for the report, then clean up when the task is done.
