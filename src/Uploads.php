<?php

namespace KaTesting;

/*
	Files "uploaded" by OcApp::request() in tests. PHP accepts only real HTTP uploads in
	is_uploaded_file() and move_uploaded_file(), so the platform defines both functions in the
	\extension\ka_extensions namespace (see uploads_shim.php). Code of that namespace, for example
	\extension\ka_extensions\PostedFiles, calls them unqualified and gets the test versions, which
	accept the files registered here. Other namespaces still use the original PHP functions.
*/
class Uploads {

	protected static $files = array();

	/**
	 * Creates a temporary file with the content and returns one $_FILES entry for it.
	 */
	public static function create($name, $content, $type = 'application/octet-stream') {
		$tmp_name = tempnam(sys_get_temp_dir(), 'kat-upload-');
		file_put_contents($tmp_name, $content);
		static::$files[$tmp_name] = true;

		return array(
			'name'     => $name,
			'type'     => $type,
			'tmp_name' => $tmp_name,
			'error'    => UPLOAD_ERR_OK,
			'size'     => strlen($content),
		);
	}

	public static function isRegistered($file) {
		return isset(static::$files[(string)$file]);
	}

	public static function move($from, $to) {
		if (!static::isRegistered($from) || !rename($from, $to)) {
			return false;
		}
		unset(static::$files[$from]);
		return true;
	}
}
