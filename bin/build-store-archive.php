<?php
/*
	Builds the archive of a clean OpenCart 3.0.x store that bin/install-store.php deploys by default.

	Usage:
		php bin/build-store-archive.php [--version=3.0.5.1 | --zip=<opencart.zip>] [--out=<archive.zip>]

	The store is installed with the release installer (bin/install-store.php --no-archive) into
	a temporary folder and database, the folder and a dump of the database (ka_oc3_testing.sql)
	are packed into one zip. Admin: admin / test, admin@example.com, table prefix oc_.

	Default archive: <KA_TEST_CACHE_DIR>/opencart-<version>.zip (see Env::getCacheDir()).
	Database credentials are taken from KA_TEST_DB_* environment variables.
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

use KaTesting\Database;
use KaTesting\Env;

$options = getopt('', array('version:', 'zip:', 'out:'));
$version = isset($options['version']) ? $options['version'] : '3.0.5.1';
$out     = isset($options['out']) ? $options['out'] : Env::getCacheDir() . "opencart-$version.zip";

$uniq      = uniqid();
$store_dir = sys_get_temp_dir() . '/ka_oc_archive_' . $uniq;
$db_name   = 'kat_archive_' . $uniq;

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/install-store.php') . ' --no-archive'
	. ' --dir=' . escapeshellarg($store_dir) . ' --url=http://localhost/ --db=' . escapeshellarg($db_name)
	. (isset($options['zip']) ? ' --zip=' . escapeshellarg($options['zip']) : ' --version=' . escapeshellarg($version));
passthru($command, $code);
if ($code != 0) {
	fwrite(STDERR, "Failed: $command\n");
	exit(1);
}

$database = new Database();
$database->snapshot($db_name, $store_dir . '/ka_oc3_testing.sql');
$database->drop($db_name);

if (!is_dir(dirname($out))) {
	mkdir(dirname($out), 0777, true);
}
$tmp_out = $out . '.tmp';
if (file_exists($tmp_out)) {
	unlink($tmp_out);
}
$zip = new ZipArchive();
if ($zip->open($tmp_out, ZipArchive::CREATE) !== true) {
	fwrite(STDERR, "Cannot create $tmp_out\n");
	exit(1);
}
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($store_dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($files as $file) {
	$name = str_replace('\\', '/', substr($file->getPathname(), strlen($store_dir) + 1));
	if ($file->isDir()) {
		$zip->addEmptyDir($name);
	} else {
		$zip->addFile($file->getPathname(), $name);
	}
}
$zip->close();
rename($tmp_out, $out);

removeDir($store_dir);

echo "Store archive saved to $out\n";


function removeDir($dir) {
	foreach (scandir($dir) as $item) {
		if ($item == '.' || $item == '..') {
			continue;
		}
		if (is_dir("$dir/$item")) {
			removeDir("$dir/$item");
		} else {
			unlink("$dir/$item");
		}
	}
	rmdir($dir);
}
