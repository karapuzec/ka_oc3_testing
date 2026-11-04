<?php
/*
	Starts or stops the local GreenMail mail server (SMTP + IMAP) for tests, see src/GreenMail.php.

	Usage:
		php bin/greenmail.php start   downloads greenmail-standalone.jar if required and starts it in background
		php bin/greenmail.php stop
		php bin/greenmail.php status

	Requires Java 11+ (Ubuntu: sudo apt install default-jre-headless).

	Environment:
		KA_TEST_GREENMAIL_JAR  jar file (default: $TMPDIR/ka_test_downloads/greenmail-standalone-<version>.jar)
		KA_TEST_MAIL_HOST, KA_TEST_SMTP_PORT, KA_TEST_IMAP_PORT, KA_TEST_MAIL_API_PORT  see src/GreenMail.php
*/

require_once(dirname(__DIR__) . '/vendor/autoload.php');

use KaTesting\GreenMail;

const GREENMAIL_VERSION = '2.1.14';

$command = isset($argv[1]) ? $argv[1] : 'status';
$pid_file = sys_get_temp_dir() . '/ka_test_greenmail.pid';

function isRunning() {
	$socket = @fsockopen(GreenMail::getHost(), GreenMail::getImapPort(), $errno, $errstr, 1);
	if ($socket) {
		fclose($socket);
		return true;
	}
	return false;
}

if ($command == 'status') {
	echo isRunning() ? "running\n" : "stopped\n";
	exit(0);
}

if ($command == 'stop') {
	if (is_file($pid_file)) {
		$pid = (int)file_get_contents($pid_file);
		if ($pid > 0) {
			exec('kill ' . $pid . ' 2>/dev/null');
		}
		unlink($pid_file);
	}
	// wait until the server releases the ports
	for ($i = 0; $i < 50 && isRunning(); $i++) {
		usleep(200000);
	}
	echo "GreenMail stopped\n";
	exit(0);
}

if ($command != 'start') {
	fwrite(STDERR, "Unknown command: $command\n");
	exit(1);
}

if (isRunning()) {
	echo "GreenMail is running already\n";
	exit(0);
}

exec('command -v java', $output, $result);
if ($result != 0) {
	fwrite(STDERR, "java is not found. Install Java 11+ (Ubuntu: sudo apt install default-jre-headless)\n");
	exit(1);
}

$jar = getenv('KA_TEST_GREENMAIL_JAR');
if (empty($jar)) {
	$dir = sys_get_temp_dir() . '/ka_test_downloads';
	if (!is_dir($dir)) {
		mkdir($dir, 0777, true);
	}
	$jar = $dir . '/greenmail-standalone-' . GREENMAIL_VERSION . '.jar';
	if (!is_file($jar)) {
		$url = 'https://repo1.maven.org/maven2/com/icegreen/greenmail-standalone/' . GREENMAIL_VERSION . '/greenmail-standalone-' . GREENMAIL_VERSION . '.jar';
		echo "Downloading $url\n";
		$data = file_get_contents($url);
		if (empty($data)) {
			fwrite(STDERR, "Cannot download $url\n");
			exit(1);
		}
		file_put_contents($jar, $data);
	}
}

$host = GreenMail::getHost();
$args = array(
	'-Dgreenmail.smtp.hostname=' . $host,
	'-Dgreenmail.smtp.port=' . GreenMail::getSmtpPort(),
	'-Dgreenmail.imap.hostname=' . $host,
	'-Dgreenmail.imap.port=' . GreenMail::getImapPort(),
	'-Dgreenmail.auth.disabled',
	'-Dgreenmail.hostname=' . $host,
	'-Dgreenmail.api.hostname=' . $host,
	'-Dgreenmail.api.port=' . GreenMail::getApiPort(),
	'-jar', $jar,
);
$log = sys_get_temp_dir() . '/ka_test_greenmail.log';
$cmd = 'nohup java ' . implode(' ', array_map('escapeshellarg', $args)) . ' > ' . escapeshellarg($log) . ' 2>&1 & echo $!';
$pid = (int)trim(shell_exec($cmd));
file_put_contents($pid_file, $pid);

for ($i = 0; $i < 100; $i++) {
	usleep(200000);
	if (isRunning()) {
		echo "GreenMail started (pid $pid): SMTP $host:" . GreenMail::getSmtpPort() . ", IMAP $host:" . GreenMail::getImapPort() . "\n";
		exit(0);
	}
}
fwrite(STDERR, "GreenMail did not start, see $log\n");
exit(1);
