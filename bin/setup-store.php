<?php
/*
	Creates a fresh test store in one step and saves a database snapshot for fast resets.

	Usage:
		php bin/setup-store.php --dir=<store dir> --url=<store url> --db=<name> --snapshot=<file.sql>
			[--version=3.0.5.1 | --zip=<opencart.zip>] [--force]
			[--package=<module source dir or .ocmod.zip> ...] [--extension=<type>:<code> ...] [--sql=<file.sql> ...]
			[--node-dir=<folder with node_modules/@playwright/test>]

	Steps:
		1. bin/install-store.php: a clean OpenCart (--force removes an existing --dir first)
		2. bin/prepare-store.php: config files, admin password, modification cache
		3. bin/build-package.php: an .ocmod.zip of every --package given as a source folder (svn working
		   copy), built with ka_build.php (see KA_BUILD_TOOLS, KA_BUILD_SVN in build-package.php)
		   (a ready .ocmod.zip, e.g. the Ka Extensions release, is used as is; a path to an .ini file
		   of a working copy, e.g. /src/module/manifest.ka_other.ini, builds the package of that manifest)
		4. e2e/install-packages.js: uploads the packages at Extensions > Installer, refreshes
		   modifications and installs every --extension (e.g. ka_extensions:ka_multivendor)
		5. imports the --sql files (test settings) and saves --snapshot

	Complete stores are cached (src/StoreSnapshot.php): when a store with the same inputs (OpenCart source,
	dir, url, database, packages, extensions, --sql files) was set up before, its files and database are
	restored and steps 1-5 are skipped; otherwise the store is cached after step 5.
	--no-snapshot or KA_TEST_NO_SNAPSHOT=1 forces a fresh install. bin/store-cache.php lists or clears the cache.

	The store must be reachable at --url during step 4. For a localhost url without a running
	server the script starts the PHP built-in server itself.
	Database credentials are taken from KA_TEST_DB_* environment variables.
*/

$options = getopt('', array('dir:', 'url:', 'db:', 'snapshot:', 'version:', 'zip:', 'force', 'package:', 'extension:', 'sql:', 'node-dir:', 'no-snapshot'));
foreach (array('dir', 'url', 'db', 'snapshot') as $required) {
	if (empty($options[$required])) {
		fwrite(STDERR, "Missing --$required. See the header of this file for usage.\n");
		exit(1);
	}
}

require_once(dirname(__DIR__) . '/vendor/autoload.php');

$php        = escapeshellarg(PHP_BINARY);
$bin_dir    = __DIR__ . '/';
$store_dir  = rtrim($options['dir'], '/');
$url        = rtrim($options['url'], '/') . '/';
$packages   = isset($options['package']) ? (array)$options['package'] : array();
$extensions = isset($options['extension']) ? (array)$options['extension'] : array();
$sql_files  = isset($options['sql']) ? (array)$options['sql'] : array();
$node_dir   = isset($options['node-dir']) ? $options['node-dir'] : getcwd();

function runCommand($command, $cwd = null) {
	echo "> $command\n";
	$process = proc_open($command, array(STDIN, STDOUT, STDERR), $pipes, $cwd);
	$code = proc_close($process);
	if ($code != 0) {
		fwrite(STDERR, "Failed: $command\n");
		exit($code);
	}
}

if (isset($options['force']) && is_dir($store_dir)) {
	runCommand('rm -rf ' . escapeshellarg($store_dir));
}

// a cached store with the same inputs
//
if (isset($options['no-snapshot'])) {
	putenv('KA_TEST_NO_SNAPSHOT=1');
}
$store_snapshot = new \KaTesting\StoreSnapshot($options['db'], array(
	'oc'         => isset($options['zip']) ? 'zip:' . md5_file($options['zip']) : 'version:' . (isset($options['version']) ? $options['version'] : '3.0.5.1'),
	'dir'        => $store_dir,
	'url'        => $url,
	'db'         => $options['db'],
	'packages'   => $packages,
	'extensions' => $extensions,
	'sql'        => $sql_files,
	'scripts'    => array(__FILE__, $bin_dir . 'install-store.php', $bin_dir . 'prepare-store.php', dirname(__DIR__) . '/e2e/install-packages.js'),
));
if (!file_exists($store_dir . '/index.php')) {
	$created = !is_dir($store_dir);
	if ($created) {
		mkdir($store_dir, 0777, true);
	}
	if ($store_snapshot->restore($store_dir, $options['db'], $options['snapshot'])) {
		echo "Store restored from the cache: " . $store_snapshot->getFile() . "\n";
		echo "Store ready: $store_dir, snapshot {$options['snapshot']}\n";
		exit(0);
	}
	if ($created) {
		rmdir($store_dir);
	}
}

// 1. clean OpenCart
//
$source = isset($options['zip']) ? '--zip=' . escapeshellarg($options['zip']) : '--version=' . escapeshellarg(isset($options['version']) ? $options['version'] : '3.0.5.1');
runCommand("$php {$bin_dir}install-store.php --dir=" . escapeshellarg($store_dir) . ' --url=' . escapeshellarg($url)
	. ' --db=' . escapeshellarg($options['db']) . ' ' . $source);

// 2. config, admin password, modifications
//
runCommand("$php {$bin_dir}prepare-store.php --store=" . escapeshellarg($store_dir) . ' --url=' . escapeshellarg($url)
	. ' --db=' . escapeshellarg($options['db']) . ' --snapshot=' . escapeshellarg($options['snapshot']));

// 3. packages of source folders are built with ka_build.php
//
$package_files = array();
$package_dir = sys_get_temp_dir() . '/ka_packages_' . uniqid();
mkdir($package_dir);
foreach ($packages as $index => $package) {
	$manifest = '';
	if (is_file($package) && substr($package, -4) == '.ini') {
		$manifest = ' --manifest=' . escapeshellarg(basename($package));
		$package  = dirname($package);
	} elseif (is_file($package)) {
		$package_files[] = realpath($package);
		continue;
	}
	$file = $package_dir . '/' . $index . '_' . basename(realpath($package)) . '.ocmod.zip';
	runCommand("$php {$bin_dir}build-package.php --src=" . escapeshellarg($package) . ' --out=' . escapeshellarg($file) . $manifest);
	$package_files[] = $file;
}

// 4. install through the admin UI
//
if (!empty($package_files) || !empty($extensions)) {
	$server = startServer($url, $store_dir);

	$args = array_map('escapeshellarg', $package_files);
	foreach ($extensions as $extension) {
		$args[] = escapeshellarg('--extension=' . $extension);
	}
	putenv('KA_TEST_STORE_URL=' . $url);
	runCommand('node ' . escapeshellarg(dirname(__DIR__) . '/e2e/install-packages.js') . ' ' . implode(' ', $args), $node_dir);

	if ($server) {
		proc_terminate($server);
		proc_close($server);
	}
}
foreach ($package_files as $file) {
	if (strpos($file, $package_dir) === 0) {
		unlink($file);
	}
}
rmdir($package_dir);

// 5. test settings and the snapshot
//
$database = new \KaTesting\Database();
foreach ($sql_files as $file) {
	echo "Importing $file\n";
	$database->import($options['db'], $file);
}
$database->snapshot($options['db'], $options['snapshot']);
$store_snapshot->save($store_dir, $options['snapshot']);
echo "Store cached: " . $store_snapshot->getFile() . "\n";
echo "Store ready: $store_dir, snapshot {$options['snapshot']}\n";


/*
	Starts the PHP built-in server for a localhost url unless the url responds already.
	Returns the process or null.
*/
function startServer($url, $store_dir) {
	$parts = parse_url($url);
	if (@file_get_contents($url . 'robots.txt') !== false) {
		return null;
	}
	if (!in_array($parts['host'], array('localhost', '127.0.0.1'))) {
		fwrite(STDERR, "The store is not reachable at $url\n");
		exit(1);
	}

	$address = $parts['host'] . ':' . (isset($parts['port']) ? $parts['port'] : 80);
	$command = 'exec ' . escapeshellarg(PHP_BINARY) . ' -S ' . escapeshellarg($address);
	$server = proc_open($command, array(array('file', '/dev/null', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $pipes, $store_dir, array_merge(getenv(), array('PHP_CLI_SERVER_WORKERS' => '4')));

	for ($i = 0; $i < 50; $i++) {
		usleep(100000);
		if (@file_get_contents($url . 'robots.txt') !== false) {
			return $server;
		}
	}
	fwrite(STDERR, "Cannot start the PHP built-in server at $address\n");
	exit(1);
}
