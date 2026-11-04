<?php
/*
	Installs a clean OpenCart 3.0.x store for tests.

	Usage:
		php bin/install-store.php --dir=<store dir> --url=<store url> --db=<name>
			[--zip=<opencart.zip> | --version=3.0.5.1] [--no-archive] [--archive=<archive.zip>]
			[--admin-user=admin] [--admin-password=test] [--email=admin@example.com]

	By default the store is deployed from the clean store archive of the version
	(<KA_TEST_CACHE_DIR>/opencart-<version>.zip, or --archive / KA_TEST_STORE_ARCHIVE=<file>):
		1. builds the archive with bin/build-store-archive.php when it does not exist
		2. unpacks the store files into --dir, recreates the database and imports the clean dump
		   (the oc_ table prefix is replaced with KA_TEST_DB_PREFIX)
		3. writes config.php and admin/config.php (bin/store-config.php), sets the admin user, password and email

	The release installer is used with --zip, --no-archive or KA_TEST_STORE_ARCHIVE=0:
		1. downloads the OpenCart release zip (unless --zip is given) and unpacks its upload/ folder into --dir
		2. recreates the database and runs install/cli_install.php
		3. removes the install/ folder

	Then run bin/prepare-store.php (bin/setup-store.php does all steps) on the store to refresh modifications and save a snapshot.
	Database credentials are taken from KA_TEST_DB_* environment variables.
	Requires the zip extension and a PHP version supported by the OpenCart release.
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

use KaTesting\Database;
use KaTesting\Env;

$options = getopt('', array('dir:', 'url:', 'db:', 'zip:', 'version:', 'no-archive', 'archive:', 'admin-user:', 'admin-password:', 'email:'));
foreach (array('dir', 'url', 'db') as $required) {
	if (empty($options[$required])) {
		fwrite(STDERR, "Missing --$required. See the header of this file for usage.\n");
		exit(1);
	}
}

$store_dir  = rtrim($options['dir'], '/');
$version    = isset($options['version']) ? $options['version'] : '3.0.5.1';
$admin_user = isset($options['admin-user']) ? $options['admin-user'] : 'admin';
$admin_pass = isset($options['admin-password']) ? $options['admin-password'] : 'test';
$email      = isset($options['email']) ? $options['email'] : 'admin@example.com';
$url        = rtrim($options['url'], '/') . '/';

if (file_exists($store_dir . '/index.php')) {
	fwrite(STDERR, "The store directory is not empty: $store_dir\n");
	exit(1);
}

$archive = isset($options['archive']) ? $options['archive'] : Env::get('KA_TEST_STORE_ARCHIVE');
if (!isset($options['zip']) && !isset($options['no-archive']) && $archive !== '0') {
	if (empty($archive)) {
		$archive = Env::getCacheDir() . "opencart-$version.zip";
	}
	deployArchive($archive, $version, $store_dir, $url, $options['db'], $admin_user, $admin_pass, $email);
	echo "Deployed OpenCart from $archive into $store_dir\n";
	exit(0);
}

// 1. unpack the release
//
$zip_file = isset($options['zip']) ? $options['zip'] : '';
if (empty($zip_file)) {
	$zip_file = sys_get_temp_dir() . "/opencart-$version.zip";
	if (!file_exists($zip_file)) {
		$source = "https://github.com/opencart/opencart/releases/download/$version/opencart-$version.zip";
		echo "Downloading $source\n";
		if (!copy($source, $zip_file)) {
			fwrite(STDERR, "Cannot download $source\n");
			exit(1);
		}
	}
}

$zip = new ZipArchive();
if ($zip->open($zip_file) !== true) {
	fwrite(STDERR, "Cannot open $zip_file\n");
	exit(1);
}
$tmp_dir = sys_get_temp_dir() . '/ka_oc_' . uniqid();
$zip->extractTo($tmp_dir);
$zip->close();

if (!is_dir($tmp_dir . '/upload')) {
	fwrite(STDERR, "No upload/ folder in $zip_file\n");
	exit(1);
}
copyDir($tmp_dir . '/upload', $store_dir);
removeDir($tmp_dir);
rename($store_dir . '/config-dist.php', $store_dir . '/config.php');
rename($store_dir . '/admin/config-dist.php', $store_dir . '/admin/config.php');

// 2. install
//
$db = new Database();
$db->recreate($options['db']);

$args = array(
	'install',
	'--db_hostname', Env::get('KA_TEST_DB_HOST', 'localhost'),
	'--db_username', Env::get('KA_TEST_DB_USER', 'root'),
	'--db_password', Env::get('KA_TEST_DB_PASSWORD'),
	'--db_database', $options['db'],
	'--db_driver',   'mysqli',
	'--db_port',     Env::get('KA_TEST_DB_PORT', '3306'),
	'--db_prefix',   'oc_',
	'--username',    $admin_user,
	'--password',    $admin_pass,
	'--email',       $email,
	'--http_server', $url,
);
$command = escapeshellarg(PHP_BINARY) . ' cli_install.php ' . implode(' ', array_map('escapeshellarg', $args));
$cwd = getcwd();
chdir($store_dir . '/install');
passthru($command, $code);
chdir($cwd);
if ($code != 0) {
	fwrite(STDERR, "cli_install.php failed\n");
	exit(1);
}

// 3. cleanup
//
removeDir($store_dir . '/install');

echo "Installed OpenCart into $store_dir\n";


/*
	Deploys the clean store from the archive made by bin/build-store-archive.php (built first when missing).
*/
function deployArchive($archive, $version, $store_dir, $url, $db_name, $admin_user, $admin_pass, $email) {

	if (!file_exists($archive)) {
		$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/build-store-archive.php')
			. ' --version=' . escapeshellarg($version) . ' --out=' . escapeshellarg($archive);
		passthru($command, $code);
		if ($code != 0) {
			fwrite(STDERR, "Failed: $command\n");
			exit(1);
		}
	}

	$zip = new ZipArchive();
	if ($zip->open($archive) !== true) {
		fwrite(STDERR, "Cannot open $archive\n");
		exit(1);
	}
	$zip->extractTo($store_dir);
	$zip->close();

	$dump = $store_dir . '/ka_oc3_testing.sql';
	if (!is_file($dump)) {
		fwrite(STDERR, "No ka_oc3_testing.sql in $archive\n");
		exit(1);
	}

	$prefix = Env::get('KA_TEST_DB_PREFIX', 'oc_');
	if ($prefix != 'oc_') {
		file_put_contents($dump, str_replace('`oc_', '`' . $prefix, file_get_contents($dump)));
	}

	$db = new Database();
	$db->recreate($db_name);
	$db->import($db_name, $dump);
	unlink($dump);

	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/store-config.php') . ' '
		. escapeshellarg($store_dir) . ' ' . escapeshellarg($url) . ' ' . escapeshellarg($db_name);
	exec($command, $output, $code);
	if ($code != 0) {
		fwrite(STDERR, "Failed: $command\n");
		exit(1);
	}

	$salt = substr(md5(uniqid('', true)), 0, 9);
	$hash = sha1($salt . sha1($salt . sha1($admin_pass)));
	$db->query($db_name, "UPDATE `{$prefix}user` SET username = '" . addslashes($admin_user) . "', salt = '$salt', password = '$hash', email = '" . addslashes($email) . "' WHERE user_id = '1'");
	$db->query($db_name, "UPDATE `{$prefix}setting` SET `value` = '" . addslashes($email) . "' WHERE `key` = 'config_email' AND store_id = '0'");
}

function copyDir($source, $target) {
	if (!is_dir($target)) {
		mkdir($target, 0777, true);
	}
	foreach (scandir($source) as $item) {
		if ($item == '.' || $item == '..') {
			continue;
		}
		if (is_dir("$source/$item")) {
			copyDir("$source/$item", "$target/$item");
		} else {
			copy("$source/$item", "$target/$item");
		}
	}
}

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
