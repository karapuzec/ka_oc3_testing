<?php
/*
	Test versions of is_uploaded_file() and move_uploaded_file() for the Ka Extensions namespace,
	see KaTesting\Uploads. The original functions are called for files not registered in tests.
*/

namespace extension\ka_extensions;

if (!function_exists(__NAMESPACE__ . '\is_uploaded_file')) {

	function is_uploaded_file($filename) {
		return \KaTesting\Uploads::isRegistered($filename) || \is_uploaded_file($filename);
	}

	function move_uploaded_file($from, $to) {
		if (\KaTesting\Uploads::isRegistered($from)) {
			return \KaTesting\Uploads::move($from, $to);
		}
		return \move_uploaded_file($from, $to);
	}
}
