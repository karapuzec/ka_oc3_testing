<?php
/*
	Usage:
		php bin/db.php snapshot <db_name> <file.sql>
		php bin/db.php restore  <db_name> <file.sql>
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

if ($argc != 4 || !in_array($argv[1], array('snapshot', 'restore'))) {
	fwrite(STDERR, "Usage: php db.php snapshot|restore <db_name> <file.sql>\n");
	exit(1);
}

$db = new \KaTesting\Database();
if ($argv[1] == 'snapshot') {
	$db->snapshot($argv[2], $argv[3]);
} else {
	$db->restore($argv[2], $argv[3]);
}
echo "Done: $argv[1] $argv[2]\n";
