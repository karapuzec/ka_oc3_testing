<?php
/*
	PHPUnit bootstrap of the platform. Module test suites include it from their own bootstrap
	or use it directly (bootstrap="platform/bootstrap.php").

	When KA_TEST_DB_SNAPSHOT is set, the store database (KA_TEST_DB_NAME) is restored from
	that file once before the test run.
*/

// KA_TEST_ERROR_REPORTING allows hiding e.g. deprecations of old store code on new PHP versions
$error_reporting = getenv('KA_TEST_ERROR_REPORTING');
error_reporting($error_reporting !== false && $error_reporting !== '' ? (int)$error_reporting : E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/vendor/autoload.php');

// isolated test processes include this file too; they inherit KA_TEST_DB_RESTORED
$snapshot = \KaTesting\Env::get('KA_TEST_DB_SNAPSHOT');
if (!empty($snapshot) && !getenv('KA_TEST_DB_RESTORED')) {
	$database = new \KaTesting\Database();
	$database->restore(\KaTesting\Env::get('KA_TEST_DB_NAME'), $snapshot);
	putenv('KA_TEST_DB_RESTORED=1');
}
