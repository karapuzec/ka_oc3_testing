<?php

namespace KaTesting;

/*
	Cache of complete test stores (files + database dump) made by bin/setup-store.php after the
	packages and extensions are installed. A store is looked up by a key built from the setup inputs,
	so on a hit the packages are not built and the admin UI install is skipped.

	Key inputs: the OpenCart source (version or zip checksum), the store dir, url and database name,
	every package (a file: its checksum; a working copy: `svnversion` + checksum of `svn diff` without
	tests/, both local svn commands; other folders: paths, sizes and modification times), the extensions, the
	checksums of the --sql files and of the platform setup scripts.

	Settings:
		KA_TEST_NO_SNAPSHOT=1   do not use a cached store (a fresh install is done and cached again)
		KA_TEST_SNAPSHOT_KEEP   stores kept per name (default 3, the oldest are removed)
		KA_TEST_SVN             svn command for svnversion/svn diff (default: svn)
	Files: <KA_TEST_CACHE_DIR>/stores/<name>-<key>.zip, <name> is the database name.
*/
class StoreSnapshot {

	const FORMAT = 1;
	const DUMP_FILE = 'ka_oc3_testing_store.sql';

	protected $name;
	protected $key;

	public function __construct($name, $inputs) {
		$this->name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name);
		$this->key  = static::makeKey($inputs);
	}

	public static function getDir() {
		return Env::getCacheDir() . 'stores/';
	}

	public static function isDisabled() {
		return Env::get('KA_TEST_NO_SNAPSHOT') == '1';
	}

	public function getFile() {
		return static::getDir() . $this->name . '-' . $this->key . '.zip';
	}

	public function getKey() {
		return $this->key;
	}

	/*
		$inputs: ['oc' => .., 'dir' => .., 'url' => .., 'db' => .., 'packages' => [..], 'extensions' => [..],
		'sql' => [..], 'scripts' => [..]]
	*/
	protected static function makeKey($inputs) {

		$parts = array('format=' . static::FORMAT);
		foreach (array('oc', 'dir', 'url', 'db') as $k) {
			$parts[] = "$k=" . $inputs[$k];
		}
		foreach ($inputs['packages'] as $package) {
			$parts[] = 'package=' . static::hashPackage($package);
		}
		foreach ($inputs['extensions'] as $extension) {
			$parts[] = 'extension=' . $extension;
		}
		foreach (array_merge($inputs['sql'], $inputs['scripts']) as $file) {
			$parts[] = 'file=' . basename($file) . ':' . md5_file($file);
		}

		return substr(md5(implode("\n", $parts)), 0, 16);
	}

	protected static function hashPackage($package) {

		if (is_file($package) && substr($package, -4) != '.ini') {
			return md5_file($package);
		}

		$manifest = '';
		if (is_file($package)) {
			$manifest = basename($package) . ':' . md5_file($package) . ':';
			$package  = dirname($package);
		}
		$dir = realpath($package);

		if (is_dir($dir . '/.svn')) {
			$svn = Env::get('KA_TEST_SVN', 'svn');
			// the modified flag is dropped: local changes are in the diff, changes of tests/ are ignored
			$version = rtrim(trim((string)shell_exec('svnversion ' . escapeshellarg($dir))), 'MSP');
			$cwd = getcwd();
			chdir($dir);
			$diff = (string)shell_exec($svn . ' diff --non-interactive');
			chdir($cwd);
			$sections = preg_split('/^(?=Index: )/m', $diff);
			$sections = array_filter($sections, function ($section) {
				return strpos($section, 'Index: tests/') !== 0;
			});
			return $manifest . $dir . ':' . $version . ':' . md5(implode('', $sections));
		}

		$list = array();
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$list[] = $file->getPathname() . ':' . $file->getSize() . ':' . $file->getMTime();
		}
		sort($list);
		return $manifest . $dir . ':' . md5(implode("\n", $list));
	}

	/*
		Restores the cached store into an empty $store_dir and $db_name, writes the snapshot file.
		Returns false when there is no cached store.
	*/
	public function restore($store_dir, $db_name, $snapshot_file) {

		$file = $this->getFile();
		if (static::isDisabled() || !is_file($file)) {
			return false;
		}

		$zip = new \ZipArchive();
		if ($zip->open($file) !== true) {
			return false;
		}
		$zip->extractTo($store_dir);
		$zip->close();

		$dump = $store_dir . '/' . static::DUMP_FILE;
		$database = new Database();
		$database->restore($db_name, $dump);
		rename($dump, $snapshot_file);
		touch($file);

		return true;
	}

	/*
		Saves the store folder and the database snapshot into the cache, removes old stores of the name.
	*/
	public function save($store_dir, $snapshot_file) {

		$dir = static::getDir();
		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		$file = $this->getFile();
		$tmp  = $file . '.tmp';
		if (file_exists($tmp)) {
			unlink($tmp);
		}

		$store_dir = rtrim(realpath($store_dir), '/');
		$zip = new \ZipArchive();
		if ($zip->open($tmp, \ZipArchive::CREATE) !== true) {
			throw new \RuntimeException("Cannot create $tmp");
		}
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($store_dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
		foreach ($files as $item) {
			$name = str_replace('\\', '/', substr($item->getPathname(), strlen($store_dir) + 1));
			if ($item->isDir()) {
				$zip->addEmptyDir($name);
			} else {
				$zip->addFile($item->getPathname(), $name);
				// files are only stored: packing is faster and the cache is local
				$zip->setCompressionName($name, \ZipArchive::CM_STORE);
			}
		}
		$zip->addFile($snapshot_file, static::DUMP_FILE);
		$zip->close();
		rename($tmp, $file);

		static::cleanup($this->name, (int)Env::get('KA_TEST_SNAPSHOT_KEEP', 3));
	}

	/*
		Keeps the $keep most recently used stores of the name (all names when $name is empty).
	*/
	public static function cleanup($name = '', $keep = 0) {

		$files = glob(static::getDir() . ($name === '' ? '*' : $name . '-*') . '.zip');
		if (empty($files)) {
			return array();
		}
		$groups = array();
		foreach ($files as $file) {
			$group = preg_replace('/-[0-9a-f]{16}\.zip$/', '', basename($file));
			$groups[$group][$file] = filemtime($file);
		}

		$removed = array();
		foreach ($groups as $group_files) {
			arsort($group_files);
			foreach (array_slice(array_keys($group_files), max(0, $keep)) as $file) {
				unlink($file);
				$removed[] = $file;
			}
		}
		return $removed;
	}
}
