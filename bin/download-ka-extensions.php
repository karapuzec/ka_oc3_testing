<?php
/*
	Prints the path of a Ka Extensions package (.ocmod.zip) for OpenCart 3.

	Usage:
		php bin/download-ka-extensions.php [<target dir>]

	By default the package is built from the latest version tag of the git repository
	(src/KaExtensionsPackage.php: local clone, built once per tag with ka_build.php, see its settings).
	When git or ka_build is not available, or with KA_TEST_KA_EXTENSIONS_GIT=0, the latest published
	release is downloaded from ka-station.com into <target dir>: the free download of the product page;
	an already downloaded file with the same name is reused.
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

if (getenv('KA_TEST_KA_EXTENSIONS_GIT') !== '0') {
	try {
		$package = new \KaTesting\KaExtensionsPackage();
		echo $package->getPackage() . "\n";
		exit(0);
	} catch (\Exception $e) {
		fwrite(STDERR, "Cannot build Ka Extensions from git, downloading the release instead:\n" . $e->getMessage() . "\n");
	}
}

$page_url = 'https://www.ka-station.com/ka-extensions_for_opencart_3';
$target_dir = rtrim(isset($argv[1]) ? $argv[1] : sys_get_temp_dir(), '/');

$page = @file_get_contents($page_url);
if (empty($page) || !preg_match('/route=product\/product\/downloadFree&(?:amp;)?download_id=(\d+)/', $page, $matches)) {
	fwrite(STDERR, "Cannot find the Ka Extensions download at $page_url\n");
	exit(1);
}
$download_url = 'https://www.ka-station.com/index.php?route=product/product/downloadFree&download_id=' . $matches[1];

// the file name of the release, e.g. ka_extensions_ver4.1.1.25.ocmod.zip
$name = 'ka_extensions_' . $matches[1] . '.ocmod.zip';
if (preg_match('/(ka_extensions_ver[\d.]+\.ocmod\.zip)/', $page, $file_matches)) {
	$name = $file_matches[1];
}

$file = $target_dir . '/' . $name;
if (!is_file($file)) {
	if (!is_dir($target_dir)) {
		mkdir($target_dir, 0777, true);
	}
	if (!copy($download_url, $file . '.tmp') || !rename($file . '.tmp', $file)) {
		fwrite(STDERR, "Cannot download $download_url\n");
		exit(1);
	}
}

$zip = new ZipArchive();
if ($zip->open($file) !== true || $zip->locateName('install.xml') === false) {
	unlink($file);
	fwrite(STDERR, "The downloaded file is not a Ka Extensions package: $download_url\n");
	exit(1);
}
$zip->close();

echo $file . "\n";
