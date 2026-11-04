<?php

namespace KaTesting;

class MailBox {

	protected static $messages = array();
	protected static $failed   = array();
	protected static $failure  = null;

	public static function add($message) {
		static::$messages[] = $message;
	}

	/**
	 * @return array messages with keys: to, from, sender, subject, html, text
	 */
	public static function getMessages() {
		return static::$messages;
	}

	public static function clear() {
		static::$messages = array();
		static::$failed   = array();
	}

	/**
	 * Makes the Test mail engine fail with the error message; null restores normal sending.
	 */
	public static function setFailure($error = 'Test mail server failure') {
		static::$failure = $error;
	}

	public static function getFailure() {
		return static::$failure;
	}

	public static function addFailed($message) {
		static::$failed[] = $message;
	}

	/**
	 * @return array messages which were not sent because of setFailure()
	 */
	public static function getFailedMessages() {
		return static::$failed;
	}
}
