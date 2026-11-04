<?php
/*
	Prepares an existing OpenCart 3 store for tests and saves a database snapshot.

	Usage:
		php bin/prepare-store.php --store=<dir> --url=<url> --db=<name> --snapshot=<file.sql>
			[--storage=<dir>] [--sql=<dump.sql> ...] [--admin-user=admin] [--admin-password=test]

	Steps:
		1. writes config.php and admin/config.php (bin/store-config.php)
		2. recreates the database and imports the --sql files in the given order
		   (without --sql the existing database is kept, e.g. after bin/install-store.php)
		3. sets the admin password
		4. refreshes OCMOD modifications
		5. saves the database snapshot used by test runs (KA_TEST_DB_SNAPSHOT)

	Database credentials are taken from KA_TEST_DB_* environment variables.
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

$options = getopt('', array('store:', 'url:', 'db:', 'snapshot:', 'storage:', 'sql:', 'admin-user:', 'admin-password:'));
foreach (array('store', 'url', 'db', 'snapshot') as $required) {
	if (empty($options[$required])) {
		fwrite(STDERR, "Missing --$required. See the header of this file for usage.\n");
		exit(1);
	}
}

$php        = escapeshellarg(PHP_BINARY);
$bin_dir    = __DIR__ . '/';
$store_dir  = $options['store'];
$db_name    = $options['db'];
$sql_files  = isset($options['sql']) ? (array)$options['sql'] : array();
$admin_user = isset($options['admin-user']) ? $options['admin-user'] : 'admin';
$admin_pass = isset($options['admin-password']) ? $options['admin-password'] : 'test';

function runCommand($command) {
	passthru($command, $code);
	if ($code != 0) {
		fwrite(STDERR, "Failed: $command\n");
		exit($code);
	}
}

runCommand($php . ' ' . escapeshellarg($bin_dir . 'store-config.php') . ' ' . escapeshellarg($store_dir) . ' '
	. escapeshellarg($options['url']) . ' ' . escapeshellarg($db_name)
	. (isset($options['storage']) ? ' ' . escapeshellarg($options['storage']) : '')
);

$database = new \KaTesting\Database();
if (!empty($sql_files)) {
	$database->recreate($db_name);
}
foreach ($sql_files as $file) {
	echo "Importing $file\n";
	$database->import($db_name, $file);
}

$prefix = \KaTesting\Env::get('KA_TEST_DB_PREFIX', 'oc_');
$salt = 'katsalt01';
$hash = sha1($salt . sha1($salt . sha1($admin_pass)));
$database->query($db_name, "UPDATE `{$prefix}user` SET salt = '$salt', password = '$hash', status = 1 WHERE username = '" . addslashes($admin_user) . "'");

runCommand($php . ' ' . escapeshellarg($bin_dir . 'refresh-modifications.php') . ' ' . escapeshellarg($store_dir));

$database->snapshot($db_name, $options['snapshot']);
echo "Snapshot saved to {$options['snapshot']}\n";
