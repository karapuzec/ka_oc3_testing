<?php

namespace Mail;

/*
	OpenCart mail adaptor for tests. OcApp switches config_mail_engine to 'Test', so emails
	are collected in \KaTesting\MailBox instead of being sent.

	\KaTesting\MailBox::setFailure() makes send() fail like a broken mail server: the email is
	not collected and an exception is thrown (OpenCart mail adaptors report errors this way).
*/
#[\AllowDynamicProperties]
class Test {

	public function send() {
		$failure = \KaTesting\MailBox::getFailure();
		if ($failure !== null) {
			\KaTesting\MailBox::addFailed(get_object_vars($this));
			throw new \Exception($failure);
		}
		\KaTesting\MailBox::add(get_object_vars($this));
	}
}
