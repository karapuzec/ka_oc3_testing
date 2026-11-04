<?php
/*
	Lists or clears the cache of complete test stores (src/StoreSnapshot.php).

	Usage:
		php bin/store-cache.php list
		php bin/store-cache.php clear [<name>]    removes all cached stores (of the name, i.e. database name)
		php bin/store-cache.php keep <n>          keeps the n most recently used stores per name
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

use KaTesting\StoreSnapshot;

$command = isset($argv[1]) ? $argv[1] : 'list';

if ($command == 'list') {
	foreach ((array)glob(StoreSnapshot::getDir() . '*.zip') as $file) {
		printf("%s  %6.1f MB  %s\n", date('Y-m-d H:i', filemtime($file)), filesize($file) / 1048576, basename($file));
	}
} elseif ($command == 'clear') {
	$removed = StoreSnapshot::cleanup(isset($argv[2]) ? $argv[2] : '', 0);
	echo count($removed) . " cached stores removed\n";
} elseif ($command == 'keep' && isset($argv[2])) {
	$removed = StoreSnapshot::cleanup('', (int)$argv[2]);
	echo count($removed) . " cached stores removed\n";
} else {
	fwrite(STDERR, "See the header of this file for usage.\n");
	exit(1);
}
