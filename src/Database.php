<?php

namespace KaTesting;

/*
	Database snapshots with the mysql/mysqldump command line tools.

	Credentials: KA_TEST_DB_HOST, KA_TEST_DB_PORT, KA_TEST_DB_USER, KA_TEST_DB_PASSWORD.
	Tools: KA_TEST_MYSQL (default: mysql), KA_TEST_MYSQLDUMP (default: mysqldump).
*/
class Database {

	protected $credentials_file;

	/*
		Credentials are passed in a temporary option file to keep the password out of the
		process list and to ignore any user option file (~/.my.cnf).
	*/
	protected function getArgs() {

		if (empty($this->credentials_file)) {
			$this->credentials_file = tempnam(sys_get_temp_dir(), 'kat');
			chmod($this->credentials_file, 0600);
			file_put_contents($this->credentials_file, "[client]\n"
				. 'host="' . Env::get('KA_TEST_DB_HOST', 'localhost') . "\"\n"
				. 'port="' . Env::get('KA_TEST_DB_PORT', '3306') . "\"\n"
				. 'user="' . Env::get('KA_TEST_DB_USER', 'root') . "\"\n"
				. 'password="' . Env::get('KA_TEST_DB_PASSWORD') . "\"\n"
			);
		}

		return ' --defaults-file=' . escapeshellarg($this->credentials_file);
	}

	public function __destruct() {
		if (!empty($this->credentials_file) && is_file($this->credentials_file)) {
			unlink($this->credentials_file);
		}
	}

	protected function run($command) {
		exec($command . ' 2>&1', $output, $code);
		if ($code != 0) {
			throw new \RuntimeException("Command failed ($code): " . implode("\n", $output));
		}
	}

	public function snapshot($db_name, $file) {
		$this->run(Env::get('KA_TEST_MYSQLDUMP', 'mysqldump') . $this->getArgs()
			. ' --single-transaction --skip-comments --no-tablespaces '
			. escapeshellarg($db_name) . ' > ' . escapeshellarg($file)
		);
	}

	/**
	 * Imports an SQL dump into an existing database. Statements switching or dropping
	 * databases (CREATE DATABASE, USE, DROP DATABASE) are skipped, so a dump of any
	 * database name can be imported.
	 */
	public function import($db_name, $file) {

		$tmp_file = tempnam(sys_get_temp_dir(), 'kat');
		$in  = fopen($file, 'r');
		$out = fopen($tmp_file, 'w');
		while (($line = fgets($in)) !== false) {
			if (preg_match('/^(\/\*!\d+ )?(CREATE DATABASE|USE `|DROP DATABASE)/i', $line)) {
				continue;
			}
			fwrite($out, $line);
		}
		fclose($in);
		fclose($out);

		$this->run(Env::get('KA_TEST_MYSQL', 'mysql') . $this->getArgs() . ' ' . escapeshellarg($db_name) . ' < ' . escapeshellarg($tmp_file));
		unlink($tmp_file);
	}

	public function recreate($db_name) {
		$this->run(Env::get('KA_TEST_MYSQL', 'mysql') . $this->getArgs() . ' -e ' . escapeshellarg('DROP DATABASE IF EXISTS `' . $db_name . '`; CREATE DATABASE `' . $db_name . '` CHARACTER SET utf8mb4'));
	}

	public function drop($db_name) {
		$this->run(Env::get('KA_TEST_MYSQL', 'mysql') . $this->getArgs() . ' -e ' . escapeshellarg('DROP DATABASE IF EXISTS `' . $db_name . '`'));
	}

	public function query($db_name, $sql) {
		$this->run(Env::get('KA_TEST_MYSQL', 'mysql') . $this->getArgs() . ' ' . escapeshellarg($db_name) . ' -e ' . escapeshellarg($sql));
	}

	public function restore($db_name, $file) {
		if (!is_file($file)) {
			throw new \RuntimeException("Snapshot file not found: $file");
		}
		$this->recreate($db_name);
		$this->run(Env::get('KA_TEST_MYSQL', 'mysql') . $this->getArgs() . ' ' . escapeshellarg($db_name) . ' < ' . escapeshellarg($file));
	}
}
