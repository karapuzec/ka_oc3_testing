<?php
/*
	Builds the OCMOD package (.ocmod.zip) of a Ka module with ka_build.php, the same tool that
	builds the release packages.

	Usage:
		php bin/build-package.php --src=<module working copy> --out=<file.ocmod.zip> [--manifest=<file.ini>]

	ka_build.php runs in --src (an svn working copy with manifest.ini) with --out=<temp dir>,
	so the working copy stays clean. --manifest selects another manifest file of the working copy
	(e.g. manifest.ka_ticket_tasks.ini for a second module kept in the same repository), it is
	passed to ka_build.php as the first argument. It packs the files changed since start_revision of
	manifest.ini (svn diff) and generates install.xml with ka_gen.php.

	Environment:
		KA_BUILD_TOOLS      folder with ka_build.php and ka_gen.php (used as is when set)
		KA_BUILD_TOOLS_GIT  public copies of ka_build.php and ka_gen.php: the root of a raw github url,
		                    default https://raw.githubusercontent.com/karapuzec/ka_extensions/main
		                    (both files are in the root of the Ka Extensions repository); used when
		                    KA_BUILD_TOOLS and KA_BUILD_TOOLS_URL are not set
		KA_BUILD_TOOLS_URL  optional: an svn repository with ka_build.o2/ka_build.php and
		                    ka_gen/ka_gen.php (e.g. the private ka_tools of the karapuz team), exported
		                    with KA_BUILD_SVN instead of the github copies
		KA_BUILD_SVN    svn command (default: svn), also used by ka_build.php
*/

$options = getopt('', array('src:', 'out:', 'manifest:'));
foreach (array('src', 'out') as $required) {
	if (empty($options[$required])) {
		fwrite(STDERR, "Missing --$required. See the header of this file for usage.\n");
		exit(1);
	}
}

$manifest = isset($options['manifest']) ? basename($options['manifest']) : 'manifest.ini';
$src_dir  = realpath($options['src']);
if (empty($src_dir) || !is_file($src_dir . '/' . $manifest)) {
	fwrite(STDERR, "No $manifest in {$options['src']}\n");
	exit(1);
}

$tools_dir = getToolsDir();
$out_dir   = sys_get_temp_dir() . '/ka_build_' . uniqid();

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tools_dir . '/ka_build.php');
if ($manifest != 'manifest.ini') {
	$command .= ' ' . escapeshellarg($manifest);
}
$command .= ' ' . escapeshellarg('--out=' . $out_dir);
$cwd = getcwd();
chdir($src_dir);
passthru($command, $result);
chdir($cwd);
if ($result != 0) {
	fwrite(STDERR, "ka_build.php failed with exit code $result\n");
	exit(1);
}

$zips = glob($out_dir . '/tmp_pack/*.zip');
if (count($zips) != 1) {
	fwrite(STDERR, "ka_build.php did not create a package in $out_dir/tmp_pack\n");
	exit(1);
}
if (!copy($zips[0], $options['out'])) {
	fwrite(STDERR, "Cannot copy {$zips[0]} to {$options['out']}\n");
	exit(1);
}
removeDir($out_dir);
echo "Package: {$options['out']}\n";


/*
	Returns the folder with ka_build.php and ka_gen.php.
*/
function getToolsDir() {
	$dir = getenv('KA_BUILD_TOOLS');
	if (!empty($dir)) {
		$dir = rtrim($dir, '/\\');
		foreach (array('ka_build.php', 'ka_gen.php') as $file) {
			if (!is_file($dir . '/' . $file)) {
				fwrite(STDERR, "KA_BUILD_TOOLS: no $file in $dir\n");
				exit(1);
			}
		}
		return $dir;
	}

	$dir = sys_get_temp_dir() . '/ka_build_tools_' . uniqid();
	mkdir($dir);

	$url = getenv('KA_BUILD_TOOLS_URL');
	if (!empty($url)) {
		$svn = getenv('KA_BUILD_SVN');
		if (empty($svn)) {
			$svn = 'svn';
		}
		$files = array('ka_build.o2/ka_build.php' => 'ka_build.php', 'ka_gen/ka_gen.php' => 'ka_gen.php');
		foreach ($files as $path => $file) {
			passthru($svn . ' export -q --force ' . escapeshellarg(rtrim($url, '/') . '/' . $path) . ' ' . escapeshellarg($dir . '/' . $file), $result);
			if ($result != 0 || !is_file($dir . '/' . $file)) {
				fwrite(STDERR, "Cannot export $url/$path, set KA_BUILD_TOOLS to a folder with ka_build.php and ka_gen.php\n");
				exit(1);
			}
		}
	} else {
		$git = getenv('KA_BUILD_TOOLS_GIT');
		if (empty($git)) {
			$git = 'https://raw.githubusercontent.com/karapuzec/ka_extensions/main';
		}
		foreach (array('ka_build.php', 'ka_gen.php') as $file) {
			$content = @file_get_contents(rtrim($git, '/') . '/' . $file);
			if (empty($content) || file_put_contents($dir . '/' . $file, $content) === false) {
				fwrite(STDERR, "Cannot download $git/$file, set KA_BUILD_TOOLS to a folder with ka_build.php and ka_gen.php\n");
				exit(1);
			}
		}
	}
	register_shutdown_function('removeDir', $dir);

	return $dir;
}


function removeDir($dir) {
	if (!is_dir($dir)) {
		return;
	}
	$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($items as $item) {
		$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
	}
	rmdir($dir);
}
