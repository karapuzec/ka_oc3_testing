<?php

namespace KaTesting;

/*
	Base class for controller and model tests.

	Every test runs in its own PHP process, so a test can boot either the admin or
	the catalog application. Data shared between tests should be passed with @depends
	or stored in the database.
*/
abstract class TestCase extends \PHPUnit\Framework\TestCase {

	/** @var OcApp */
	protected $oc;

	/*
		PHPUnit 9 passes @dataProvider sets only to a constructor with two or more declared
		parameters (TestBuilder), a variadic constructor got no data and tests failed with
		ArgumentCountError.
	*/
	public function __construct($name = null, array $data = array(), $dataName = '') {
		parent::__construct($name, $data, $dataName);
		$this->setRunTestInSeparateProcess(true);
		$this->setPreserveGlobalState(false);
	}

	protected function bootAdmin($session = array()) {
		$this->oc = new OcApp('admin', Env::getStoreDir(), $session);
		return $this->oc;
	}

	protected function bootCatalog($session = array()) {
		$this->oc = new OcApp('catalog', Env::getStoreDir(), $session);
		return $this->oc;
	}

	protected function fixtures() {
		return new Fixtures($this->oc);
	}

	protected function queryRow($sql) {
		return $this->oc->db()->query($sql)->row;
	}

	protected function queryRows($sql) {
		return $this->oc->db()->query($sql)->rows;
	}

	/**
	 * Returns a unique string for test data, e.g. emails or product models.
	 */
	protected function uniq($prefix = 'kat') {
		return $prefix . '-' . substr(md5(uniqid('', true)), 0, 10);
	}

	/**
	 * @return array emails collected by the Test mail engine, see MailBox::getMessages()
	 */
	protected function getSentMails() {
		return MailBox::getMessages();
	}

	protected function clearSentMails() {
		MailBox::clear();
	}

	/**
	 * Makes sending of emails fail (true) or work again (false), see MailBox::setFailure().
	 */
	protected function setMailFailure($fail = true, $error = 'Test mail server failure') {
		MailBox::setFailure($fail ? $error : null);
	}

	/**
	 * Skips the test when the local mail server (GreenMail) or the PHP imap extension is not available.
	 */
	protected function requireMailServer() {
		$reason = GreenMail::getUnavailableReason();
		if ($reason !== '') {
			$this->markTestSkipped('Mail server tests: ' . $reason);
		}
	}

	/**
	 * Returns one $_FILES entry of a test upload for OcApp::request(), see Uploads.
	 */
	protected function upload($name, $content, $type = 'application/octet-stream') {
		return Uploads::create($name, $content, $type);
	}

	/**
	 * Returns a $_FILES entry of a multiple file field (<input type="file" name="field[]">) the way
	 * PHP builds it: ['name' => [0 => ...], 'type' => [...], 'tmp_name' => [...], ...].
	 * $files is [file name => content].
	 */
	protected function uploadMultiple($files) {
		$result = array();
		foreach (array_values(array_keys($files)) as $index => $name) {
			foreach ($this->upload($name, $files[$name]) as $key => $value) {
				$result[$key][$index] = $value;
			}
		}
		return $result;
	}

	/**
	 * Returns emails sent to the address.
	 */
	protected function getSentMailsTo($to) {
		$result = array();
		foreach (MailBox::getMessages() as $message) {
			$recipients = is_array($message['to']) ? $message['to'] : explode(',', (string)$message['to']);
			if (in_array($to, array_map('trim', $recipients))) {
				$result[] = $message;
			}
		}
		return $result;
	}

	/**
	 * Asserts that exactly one email with the subject part was sent to the address and its
	 * html or text body contains all $body_parts. Returns the email.
	 */
	protected function assertMailSent($to, $subject, $body_parts = array()) {
		$found = array();
		$subjects = array();
		foreach ($this->getSentMailsTo($to) as $message) {
			$subjects[] = $message['subject'];
			if (strpos($message['subject'], $subject) !== false) {
				$found[] = $message;
			}
		}
		$this->assertCount(1, $found, "Expected one email '$subject' to $to. Sent to $to: " . json_encode($subjects));

		$body = $found[0]['html'] . "\n" . $found[0]['text'];
		foreach ($body_parts as $part) {
			$this->assertStringContainsString($part, $body, "The email '$subject' to $to does not contain: $part");
		}
		return $found[0];
	}
}
