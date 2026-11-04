<?php

namespace KaTesting;

class RedirectException extends \Exception {

	protected $url;

	public function __construct($url) {
		parent::__construct('Redirect to ' . $url);
		$this->url = str_replace('&amp;', '&', $url);
	}

	public function getUrl() {
		return $this->url;
	}
}
