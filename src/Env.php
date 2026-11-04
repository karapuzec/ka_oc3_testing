<?php

namespace KaTesting;

/*
	Test settings come from environment variables (phpunit.xml <env> or the shell):

	KA_TEST_STORE_DIR   OpenCart root directory with config.php and admin/config.php
	KA_TEST_STORE_URL   Store URL, used by browser tests
	KA_TEST_ADMIN_USER  Admin username for browser tests (default: admin)
	KA_TEST_ADMIN_PASSWORD
	KA_TEST_CACHE_DIR   Folder for cached files like the clean store archive (default: ~/.cache/ka_oc3_testing)
*/
class Env {

	public static function get($name, $default = '') {
		$value = getenv($name);
		if ($value === false || $value === '') {
			return $default;
		}
		return $value;
	}

	public static function getCacheDir() {
		$dir = static::get('KA_TEST_CACHE_DIR');
		if (empty($dir)) {
			$home = static::get('HOME', static::get('USERPROFILE', sys_get_temp_dir()));
			$dir = $home . '/.cache/ka_oc3_testing';
		}
		return rtrim($dir, '/\\') . '/';
	}

	public static function getStoreDir() {
		$dir = static::get('KA_TEST_STORE_DIR');
		if (empty($dir) || !is_file($dir . '/config.php')) {
			throw new \RuntimeException('KA_TEST_STORE_DIR must point to an OpenCart store with config.php');
		}
		return rtrim($dir, '/') . '/';
	}
}
