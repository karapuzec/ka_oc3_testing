<?php

namespace KaTesting;

/*
	Ka Extensions package built from the git repository https://github.com/karapuzec/ka_extensions.

	By default the latest version tag (v*, version sorted) of a local clone is built with ka_build.php
	(bin/build-package.php) in a temporary `git worktree`, so the clone is not changed. The package is
	cached by the tag name and built once per tag. Looking up the tag is local; `git fetch --tags`
	runs at most once a day.

	Settings:
		KA_TEST_KA_EXTENSIONS_GIT    local clone (default <KA_TEST_CACHE_DIR>/ka_extensions.git, cloned when missing)
		KA_TEST_KA_EXTENSIONS_URL    repository to clone (default https://github.com/karapuzec/ka_extensions.git)
		KA_TEST_KA_EXTENSIONS_REF    a branch or commit instead of the latest tag, e.g. main (cached by the commit hash)
		KA_TEST_KA_EXTENSIONS_FETCH  1: fetch now, 0: never fetch (default: once a day)
		KA_TEST_GIT                  git command (default: git)
	Packages: <KA_TEST_CACHE_DIR>/ka_extensions/ka_extensions_<tag or ref>-<hash>.ocmod.zip
*/
class KaExtensionsPackage {

	const DEFAULT_URL = 'https://github.com/karapuzec/ka_extensions.git';
	const FETCH_PERIOD = 86400;

	protected $git;
	protected $clone_dir;

	public function __construct() {
		$this->git = Env::get('KA_TEST_GIT', 'git');
		$this->clone_dir = rtrim(Env::get('KA_TEST_KA_EXTENSIONS_GIT', Env::getCacheDir() . 'ka_extensions.git'), '/\\');
	}

	/*
		Returns the path of the package, builds it when needed. Throws an exception on errors.
	*/
	public function getPackage() {

		$this->prepareClone();

		$ref = Env::get('KA_TEST_KA_EXTENSIONS_REF');
		if (empty($ref)) {
			$tag = $this->getLatestTag();
			// the commit is a part of the name: a moved tag gets a new package
			$commit = $this->resolveRef($tag);
			$name = $tag . '-' . substr($commit, 0, 12);
		} else {
			$commit = $this->resolveRef($ref);
			$name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $ref) . '-' . substr($commit, 0, 12);
		}

		$file = Env::getCacheDir() . 'ka_extensions/ka_extensions_' . $name . '.ocmod.zip';
		if (!is_file($file)) {
			$this->build($commit, $file);
		}

		return $file;
	}

	protected function git($args) {
		$command = $this->git . ' -C ' . escapeshellarg($this->clone_dir) . ' ' . $args . ' 2>&1';
		exec($command, $output, $code);
		if ($code != 0) {
			throw new \RuntimeException("Failed: $command\n" . implode("\n", $output));
		}
		return $output;
	}

	protected function prepareClone() {

		$stamp = Env::getCacheDir() . 'ka_extensions_fetch.stamp';
		if (!is_dir($this->clone_dir . '/.git')) {
			if (!is_dir(dirname($this->clone_dir))) {
				mkdir(dirname($this->clone_dir), 0777, true);
			}
			$url = Env::get('KA_TEST_KA_EXTENSIONS_URL', static::DEFAULT_URL);
			$command = $this->git . ' clone -q --no-checkout ' . escapeshellarg($url) . ' ' . escapeshellarg($this->clone_dir) . ' 2>&1';
			exec($command, $output, $code);
			if ($code != 0) {
				throw new \RuntimeException("Failed: $command\n" . implode("\n", $output));
			}
			touch($stamp);
			return;
		}

		$fetch = Env::get('KA_TEST_KA_EXTENSIONS_FETCH');
		if ($fetch === '1' || ($fetch !== '0' && (!is_file($stamp) || time() - filemtime($stamp) > static::FETCH_PERIOD))) {
			try {
				$this->git('fetch -q --tags --force --prune origin');
				touch($stamp);
			} catch (\RuntimeException $e) {
				// offline: the local tags are used
				fwrite(STDERR, "Cannot fetch {$this->clone_dir}, the local tags are used\n");
			}
		}
	}

	protected function getLatestTag() {
		$tags = $this->git("tag -l 'v*' --sort=-version:refname");
		if (empty($tags)) {
			throw new \RuntimeException("No version tags (v*) in {$this->clone_dir}");
		}
		return trim($tags[0]);
	}

	protected function resolveRef($ref) {
		foreach (array('origin/' . $ref, $ref) as $name) {
			try {
				$output = $this->git('rev-parse --verify -q ' . escapeshellarg($name . '^{commit}'));
				return trim($output[0]);
			} catch (\RuntimeException $e) {
			}
		}
		throw new \RuntimeException("Unknown ref $ref in {$this->clone_dir}");
	}

	protected function build($commit, $file) {

		$worktree = sys_get_temp_dir() . '/ka_extensions_' . uniqid();
		$this->git('worktree add -q --detach ' . escapeshellarg($worktree) . ' ' . escapeshellarg($commit));

		try {
			if (!is_dir(dirname($file))) {
				mkdir(dirname($file), 0777, true);
			}
			$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/bin/build-package.php')
				. ' --src=' . escapeshellarg($worktree) . ' --out=' . escapeshellarg($file . '.tmp');
			exec($command . ' 2>&1', $output, $code);
			if ($code != 0 || !is_file($file . '.tmp')) {
				throw new \RuntimeException("Failed: $command\n" . implode("\n", array_slice($output, -20)));
			}
			rename($file . '.tmp', $file);
		} finally {
			$this->git('worktree remove --force ' . escapeshellarg($worktree));
		}
	}
}
