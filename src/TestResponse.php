<?php

namespace KaTesting;

/*
	The standard response calls exit() on redirect, which would stop the test.
*/
class TestResponse extends \Response {

	public function redirect($url, $status = 302) {
		throw new RedirectException($url);
	}
}
