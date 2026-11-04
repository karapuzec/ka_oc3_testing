<?php

namespace KaTesting;

/*
	Local mail server for tests: GreenMail standalone (https://greenmail-mail-test.github.io/greenmail/)
	with SMTP and IMAP. It is started by bin/greenmail.php with disabled authentication, so every
	address gets a mailbox on the first email or login and any password is accepted. Use unique
	addresses in tests (TestCase::uniq()) instead of cleaning the mailboxes.

	The IMAP helpers need the PHP imap extension (php8.3-imap on Ubuntu 24.04; PHP 8.4 has no
	bundled imap extension). Tests skip themselves with TestCase::requireMailServer().

	Environment:
		KA_TEST_MAIL_HOST  server address      (default 127.0.0.1)
		KA_TEST_SMTP_PORT  SMTP port           (default 3025)
		KA_TEST_IMAP_PORT  IMAP port           (default 3143)
		KA_TEST_MAIL_API_PORT GreenMail API port (default 8181)
*/
class GreenMail {

	public static function getHost() {
		return Env::get('KA_TEST_MAIL_HOST') ?: '127.0.0.1';
	}

	public static function getSmtpPort() {
		return (int)(Env::get('KA_TEST_SMTP_PORT') ?: 3025);
	}

	public static function getImapPort() {
		return (int)(Env::get('KA_TEST_IMAP_PORT') ?: 3143);
	}

	public static function getApiPort() {
		return (int)(Env::get('KA_TEST_MAIL_API_PORT') ?: 8181);
	}

	/**
	 * Returns a reason why mail server tests cannot run or an empty string.
	 */
	public static function getUnavailableReason() {
		if (!extension_loaded('imap')) {
			return 'the PHP imap extension is not loaded (install php8.3-imap and run the tests with PHP 8.3, see README)';
		}
		$socket = @fsockopen(static::getHost(), static::getImapPort(), $errno, $errstr, 1);
		if (!$socket) {
			return 'the local mail server is not running at ' . static::getHost() . ':' . static::getImapPort() . ' (bin/greenmail.php start)';
		}
		fclose($socket);
		return '';
	}

	/**
	 * Returns the c-client mailbox string, e.g. {127.0.0.1:3143/imap/notls}INBOX
	 */
	public static function getMailboxString($folder = '') {
		return '{' . static::getHost() . ':' . static::getImapPort() . '/imap/notls}' . $folder;
	}

	protected static function openImap($login, $folder = 'INBOX') {
		$imap = imap_open(static::getMailboxString($folder), $login, 'any', 0, 1);
		if (!$imap) {
			throw new \RuntimeException('Cannot open the mailbox of ' . $login . ': ' . imap_last_error());
		}
		return $imap;
	}

	/**
	 * Puts a raw email (e.g. an .eml file content) into the folder of the mailbox.
	 */
	public static function appendMessage($login, $raw, $folder = 'INBOX') {
		$imap = static::openImap($login, 'INBOX');
		if ($folder != 'INBOX') {
			@imap_createmailbox($imap, static::getMailboxString($folder));
		}
		$raw = preg_replace("/\r?\n/", "\r\n", $raw);
		$result = imap_append($imap, static::getMailboxString($folder), $raw);
		imap_close($imap);
		if (!$result) {
			throw new \RuntimeException('imap_append failed: ' . imap_last_error());
		}
	}

	/**
	 * Returns emails of the folder: [['uid', 'header' (raw), 'headers' (parsed object), 'body'], ...]
	 * An empty array is returned for a missing folder.
	 */
	public static function getMessages($login, $folder = 'INBOX') {
		$imap = @imap_open(static::getMailboxString($folder), $login, 'any', 0, 1);
		imap_errors();
		if (!$imap) {
			return array();
		}
		$messages = array();
		$uids = imap_search($imap, 'ALL', SE_UID);
		foreach ($uids ?: array() as $uid) {
			$header = imap_fetchheader($imap, $uid, FT_UID);
			$messages[] = array(
				'uid'     => $uid,
				'header'  => $header,
				'headers' => imap_rfc822_parse_headers($header),
				'body'    => imap_body($imap, $uid, FT_UID | FT_PEEK),
			);
		}
		imap_close($imap);
		return $messages;
	}

	/**
	 * Sends a raw email through the SMTP server.
	 */
	public static function sendSmtp($from, $to, $raw) {
		$socket = fsockopen(static::getHost(), static::getSmtpPort(), $errno, $errstr, 5);
		if (!$socket) {
			throw new \RuntimeException("SMTP connection failed: $errstr");
		}
		$commands = array('EHLO ka-oc3-testing', 'MAIL FROM:<' . $from . '>');
		foreach ((array)$to as $address) {
			$commands[] = 'RCPT TO:<' . $address . '>';
		}
		$commands[] = 'DATA';
		static::readSmtp($socket);
		foreach ($commands as $command) {
			fwrite($socket, $command . "\r\n");
			static::readSmtp($socket);
		}
		$raw = preg_replace("/\r?\n/", "\r\n", $raw);
		$raw = preg_replace('/^\./m', '..', $raw);
		fwrite($socket, rtrim($raw, "\r\n") . "\r\n.\r\n");
		static::readSmtp($socket);
		fwrite($socket, "QUIT\r\n");
		fclose($socket);
	}

	protected static function readSmtp($socket) {
		$response = '';
		while (($line = fgets($socket)) !== false) {
			$response .= $line;
			if (strlen($line) < 4 || $line[3] == ' ') {
				break;
			}
		}
		if ($response === '' || $response[0] > '3') {
			throw new \RuntimeException('SMTP error: ' . $response);
		}
		return $response;
	}

	/**
	 * Configures OpenCart to send emails through the SMTP server of GreenMail.
	 */
	public static function useSmtpForStore($config) {
		$config->set('config_mail_engine', 'smtp');
		$config->set('config_mail_smtp_hostname', static::getHost());
		$config->set('config_mail_smtp_port', static::getSmtpPort());
		$config->set('config_mail_smtp_username', '');
		$config->set('config_mail_smtp_password', '');
		$config->set('config_mail_smtp_timeout', 5);
	}
}
