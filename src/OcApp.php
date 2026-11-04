<?php
/*
	OpenCart 3 application booted in CLI for controller and model tests.

	One PHP process can host only one OpenCart application (admin or catalog) because both
	define the same constants and class names. Test cases therefore run each test in a separate
	process (see TestCase).
*/

namespace KaTesting;

class OcApp {

	protected $registry;
	protected $app;
	protected $store_dir;
	protected $user_token = '';
	protected $initial_session = array();

	/**
	 * @param string $app       'admin' or 'catalog'
	 * @param string $store_dir OpenCart root directory (where index.php is located)
	 * @param array  $session   Initial session data
	 */
	public function __construct($app, $store_dir, $session = array()) {
		$this->app       = $app;
		$this->store_dir = rtrim(realpath($store_dir), '/') . '/';
		$this->boot($session);
	}

	protected function boot($initial_session) {

		if (defined('DIR_APPLICATION')) {
			throw new \RuntimeException('OpenCart is already booted in this process.');
		}

		$app_dir = $this->store_dir . ($this->app == 'admin' ? 'admin/' : '');
		chdir($app_dir);

		$version = $this->readVersion($app_dir . 'index.php');
		define('VERSION', $version);
		require_once($app_dir . 'config.php');

		$url = parse_url(HTTP_SERVER);
		$_SERVER['HTTP_HOST']       = $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
		$_SERVER['PHP_SELF']        = (isset($url['path']) ? $url['path'] : '/') . 'index.php';
		$_SERVER['SCRIPT_NAME']     = $_SERVER['PHP_SELF'];
		$_SERVER['REQUEST_URI']     = $_SERVER['PHP_SELF'];
		$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
		$_SERVER['REQUEST_METHOD']  = 'GET';
		$_SERVER['HTTP_USER_AGENT'] = 'ka_oc3_testing';
		$_SERVER['HTTPS']           = '';
		$_SERVER['SERVER_PORT']     = isset($url['port']) ? (string)$url['port'] : '80';

		$_GET    = array('route' => $this->app == 'admin' ? 'common/login' : 'common/language');
		$_POST   = array();
		$_COOKIE = array();

		// is_uploaded_file() and move_uploaded_file() accepting test uploads, see Uploads
		require_once(__DIR__ . '/uploads_shim.php');

		$vqmod = $this->store_dir . 'vqmod/vqmod.php';
		if (is_file($vqmod)) {
			require_once($vqmod);
			\VQMod::bootup();
			require_once(\VQMod::modCheck(DIR_SYSTEM . 'startup.php'));
		} else {
			require_once(DIR_SYSTEM . 'startup.php');
		}

		// framework.php defines its own local variables ($session, $config, ...)
		$this->initial_session = $initial_session;
		$application_config = $this->app;

		// framework.php runs all startup pre-actions and dispatches the boot route above
		ob_start();
		require(DIR_SYSTEM . 'framework.php');
		ob_end_clean();

		$this->registry = $registry;
		$this->registry->set('response', new TestResponse());
		$this->registry->get('config')->set('config_mail_engine', 'Test');

		$oc_session = $this->registry->get('session');
		$oc_session->data = is_array($oc_session->data) ? array_merge($oc_session->data, $this->initial_session) : $this->initial_session;

		// log in the first active administrator, like a browser session would do
		if ($this->app == 'admin') {
			$user = $registry->get('db')->query("SELECT user_id FROM `" . DB_PREFIX . "user` WHERE status = '1' ORDER BY user_id LIMIT 1")->row;
			$this->loginUser($user['user_id']);
		}

		// errors must reach PHPUnit, not only the OpenCart log
		restore_error_handler();
	}

	protected function readVersion($index_file) {
		if (preg_match("/define\('VERSION',\s*'([^']+)'\)/", file_get_contents($index_file), $matches)) {
			return $matches[1];
		}
		return '3.0.3.1';
	}

	public function getRegistry() {
		return $this->registry;
	}

	public function get($key) {
		return $this->registry->get($key);
	}

	public function getUserToken() {
		return $this->user_token;
	}

	/**
	 * Logs in another administrator on the admin side (e.g. one created by Fixtures::createUser()).
	 * A new user_token is issued.
	 */
	public function loginUser($user_id) {
		$oc_session = $this->registry->get('session');
		$this->user_token = bin2hex(random_bytes(16));
		$oc_session->data['user_id']    = (int)$user_id;
		$oc_session->data['user_token'] = $this->user_token;
		$this->registry->set('user', new \Cart\User($this->registry));
	}

	/**
	 * Calls a controller as an HTTP request would do and returns its output.
	 *
	 * A redirect does not stop the process; it is returned as ['redirect' => url].
	 *
	 * $files is the $_FILES array; make its entries with Uploads::create() (TestCase::upload())
	 * so that is_uploaded_file() accepts them in Ka Extensions code (see Uploads).
	 *
	 * @return array ['output' => string, 'json' => array|null, 'redirect' => string]
	 */
	public function request($route, $get = array(), $post = array(), $files = array()) {

		$_GET = $get;
		$_GET['route'] = $route;
		if ($this->user_token) {
			$_GET['user_token'] = $this->user_token;
		}
		$_POST = $post;
		$_FILES = $files;
		$_REQUEST = array_merge($_GET, $_POST);
		$_SERVER['REQUEST_METHOD'] = (empty($post) && empty($files)) ? 'GET' : 'POST';

		$this->registry->set('request', new \Request());
		$response = new TestResponse();
		$this->registry->set('response', $response);

		$result = array('output' => '', 'json' => null, 'redirect' => '');

		ob_start();
		try {
			$returned = $this->registry->get('load')->controller($route);
		} catch (RedirectException $e) {
			$result['redirect'] = $e->getUrl();
			$returned = '';
		}
		$echoed = ob_get_clean();

		$output = $response->getOutput();
		if ($output === null || $output === '') {
			$output = is_string($returned) ? $returned : '';
		}
		$result['output'] = $echoed . $output;
		$result['json']   = json_decode($output, true);

		if ($returned instanceof \Exception) {
			throw $returned;
		}

		return $result;
	}

	/**
	 * Loads an OpenCart model and returns it, e.g. model('catalog/product').
	 */
	public function model($route) {
		$this->registry->get('load')->model($route);
		return $this->registry->get('model_' . str_replace('/', '_', $route));
	}

	/**
	 * Logs a customer in on the catalog side without a password.
	 */
	public function loginCustomer($email) {
		$customer = $this->registry->get('customer');
		if (!$customer->login($email, '', true)) {
			throw new \RuntimeException("Cannot login customer $email");
		}
		$this->registry->get('session')->data['customer_id'] = $customer->getId();
		$this->registry->get('config')->set('config_customer_group_id', $customer->getGroupId());
	}

	public function db() {
		return $this->registry->get('db');
	}
}
