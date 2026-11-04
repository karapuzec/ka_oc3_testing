<?php
/*
	Rebuilds the OCMOD modification cache of a store, like the Refresh button in
	Extensions > Modifications does.

	Usage: php bin/refresh-modifications.php <store_dir>
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

if ($argc != 2) {
	fwrite(STDERR, "Usage: php refresh-modifications.php <store_dir>\n");
	exit(1);
}

$oc = new \KaTesting\OcApp('admin', $argv[1]);
$result = $oc->request('marketplace/modification/refresh');
if (empty($result['redirect'])) {
	fwrite(STDERR, "Modification refresh failed:\n" . strip_tags($result['output']) . "\n");
	exit(1);
}
echo "Modifications refreshed\n";
