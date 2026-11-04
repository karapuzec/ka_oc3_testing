<?php

namespace KaTesting;

/*
	Generic OpenCart 3 test data. Records are inserted with plain SQL so the same
	helpers work in both admin and catalog applications.
*/
class Fixtures {

	/** @var OcApp */
	protected $oc;

	public function __construct(OcApp $oc) {
		$this->oc = $oc;
	}

	protected function db() {
		return $this->oc->db();
	}

	protected function insert($table, $data) {

		$fields = array();
		foreach ($data as $key => $value) {
			$fields[] = "`" . $key . "` = '" . $this->db()->escape($value) . "'";
		}
		$this->db()->query("INSERT INTO `" . DB_PREFIX . $table . "` SET " . implode(', ', $fields));

		return $this->db()->getLastId();
	}

	/**
	 * Stores a setting in the database and in the current config. Arrays are saved as JSON
	 * like OpenCart does it.
	 */
	public function setSetting($code, $key, $value, $store_id = 0) {

		$this->db()->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '" . (int)$store_id . "' AND `key` = '" . $this->db()->escape($key) . "'");
		$this->insert('setting', array(
			'store_id'   => $store_id,
			'code'       => $code,
			'key'        => $key,
			'value'      => is_array($value) ? json_encode($value) : $value,
			'serialized' => is_array($value) ? 1 : 0,
		));
		$this->oc->get('config')->set($key, $value);
	}

	protected function getLanguageIds() {
		$rows = $this->db()->query("SELECT language_id FROM `" . DB_PREFIX . "language`")->rows;
		return array_column($rows, 'language_id');
	}

	/**
	 * @return int customer_id
	 */
	public function createCustomer($data = array()) {

		$salt = 'katsalt01';
		$password = isset($data['password']) ? $data['password'] : 'test1234';
		unset($data['password']);

		$data += array(
			'customer_group_id' => $this->oc->get('config')->get('config_customer_group_id'),
			'store_id'          => 0,
			'language_id'       => 1,
			'firstname'         => 'Test',
			'lastname'          => 'Customer',
			'email'             => 'kat-' . substr(md5(uniqid('', true)), 0, 10) . '@example.com',
			'telephone'         => '1234567',
			'fax'               => '',
			'custom_field'      => '',
			'ip'                => '127.0.0.1',
			'status'            => 1,
			'safe'              => 0,
			'token'             => '',
			'code'              => '',
			'date_added'        => date('Y-m-d H:i:s'),
		);
		$data['salt']     = $salt;
		$data['password'] = sha1($salt . sha1($salt . sha1($password)));

		return $this->insert('customer', $data);
	}

	public function createCustomerGroup($name = '') {

		if (empty($name)) {
			$name = 'Test group ' . substr(md5(uniqid('', true)), 0, 6);
		}
		$customer_group_id = $this->insert('customer_group', array('approval' => 0, 'sort_order' => 0));

		foreach ($this->getLanguageIds() as $language_id) {
			$this->insert('customer_group_description', array(
				'customer_group_id' => $customer_group_id,
				'language_id'       => $language_id,
				'name'              => $name,
				'description'       => '',
			));
		}

		return $customer_group_id;
	}

	/*
		Creates a custom field.
		$location        'account', 'address' or a location added by an extension
		$required_groups customer group ids the field is required for
		$type            'text' or a type with values ('select', 'radio', 'checkbox'), one value 'Option 1' is added
	*/
	public function createCustomField($location, $required_groups, $type = 'text', $name = '') {

		if (empty($name)) {
			$name = 'Test field ' . substr(md5(uniqid('', true)), 0, 6);
		}
		$custom_field_id = $this->insert('custom_field', array(
			'type'       => $type,
			'value'      => '',
			'validation' => '',
			'location'   => $location,
			'status'     => 1,
			'sort_order' => 0,
		));

		foreach ($this->getLanguageIds() as $language_id) {
			$this->insert('custom_field_description', array(
				'custom_field_id' => $custom_field_id,
				'language_id'     => $language_id,
				'name'            => $name,
			));
		}
		foreach ($required_groups as $customer_group_id) {
			$this->insert('custom_field_customer_group', array(
				'custom_field_id'   => $custom_field_id,
				'customer_group_id' => $customer_group_id,
				'required'          => 1,
			));
		}

		if (in_array($type, array('select', 'radio', 'checkbox'))) {
			$custom_field_value_id = $this->insert('custom_field_value', array('custom_field_id' => $custom_field_id, 'sort_order' => 0));
			foreach ($this->getLanguageIds() as $language_id) {
				$this->insert('custom_field_value_description', array(
					'custom_field_value_id' => $custom_field_value_id,
					'language_id'           => $language_id,
					'custom_field_id'       => $custom_field_id,
					'name'                  => 'Option 1',
				));
			}
		}

		return $custom_field_id;
	}

	public function createAddress($customer_id, $data = array()) {

		$data += array(
			'customer_id'  => $customer_id,
			'firstname'    => 'Test',
			'lastname'     => 'Customer',
			'company'      => '',
			'address_1'    => '1 Test street',
			'address_2'    => '',
			'city'         => 'London',
			'postcode'     => 'E1 1AA',
			'country_id'   => 222,
			'zone_id'      => 3553,
			'custom_field' => '',
		);
		$address_id = $this->insert('address', $data);
		$this->db()->query("UPDATE `" . DB_PREFIX . "customer` SET address_id = '" . (int)$address_id . "' WHERE customer_id = '" . (int)$customer_id . "'");

		return $address_id;
	}

	/**
	 * Creates an enabled product in the default store with a description in every language.
	 *
	 * @return int product_id
	 */
	public function createProduct($data = array()) {

		$name = isset($data['name']) ? $data['name'] : 'Test product ' . substr(md5(uniqid('', true)), 0, 6);
		unset($data['name']);

		$data += array(
			'model'           => 'KAT-' . strtoupper(substr(md5(uniqid('', true)), 0, 8)),
			'sku'             => '',
			'upc'             => '',
			'ean'             => '',
			'jan'             => '',
			'isbn'            => '',
			'mpn'             => '',
			'location'        => '',
			'quantity'        => 100,
			'stock_status_id' => 7,
			'image'           => '',
			'manufacturer_id' => 0,
			'shipping'        => 1,
			'price'           => '10.0000',
			'points'          => 0,
			'tax_class_id'    => 0,
			'date_available'  => date('Y-m-d', strtotime('-1 day')),
			'weight'          => 1,
			'weight_class_id' => 1,
			'length'          => 0,
			'width'           => 0,
			'height'          => 0,
			'length_class_id' => 1,
			'subtract'        => 1,
			'minimum'         => 1,
			'sort_order'      => 0,
			'status'          => 1,
			'viewed'          => 0,
			'date_added'      => date('Y-m-d H:i:s'),
			'date_modified'   => date('Y-m-d H:i:s'),
		);
		$product_id = $this->insert('product', $data);

		foreach ($this->getLanguageIds() as $language_id) {
			$this->insert('product_description', array(
				'product_id'       => $product_id,
				'language_id'      => $language_id,
				'name'             => $name,
				'description'      => '',
				'tag'              => '',
				'meta_title'       => $name,
				'meta_description' => '',
				'meta_keyword'     => '',
			));
		}
		$this->insert('product_to_store', array('product_id' => $product_id, 'store_id' => 0));

		return $product_id;
	}

	/**
	 * Places an order from the catalog side through the standard checkout model, so
	 * extensions overriding checkout/order (addOrder, addOrderHistory) are executed.
	 *
	 * Must be called in a catalog application. Products are [product_id => quantity].
	 * The order gets $data['order_status_id'] (default: config_order_status_id); pass 0 to
	 * keep it as a missing order.
	 *
	 * @return int order_id
	 */
	public function createOrder($products, $data = array()) {

		$cart = $this->oc->get('cart');
		$cart->clear();
		foreach ($products as $product_id => $quantity) {
			$cart->add($product_id, $quantity);
		}

		$order_products = array();
		foreach ($cart->getProducts() as $product) {
			$order_products[] = $product + array(
				'option'   => array(),
				'download' => array(),
				'reward'   => 0,
				'tax'      => 0,
			);
		}

		$sub_total = $cart->getSubTotal();
		$address = array(
			'firstname'  => 'Test',
			'lastname'   => 'Customer',
			'company'    => '',
			'address_1'  => '1 Test street',
			'address_2'  => '',
			'city'       => 'London',
			'postcode'   => 'E1 1AA',
			'country'    => 'United Kingdom',
			'country_id' => 222,
			'zone'       => 'Greater London',
			'zone_id'    => 3553,
			'address_format' => '',
			'custom_field'   => array(),
		);

		$order = $data + array(
			'invoice_prefix' => 'KAT-',
			'store_id'       => 0,
			'store_name'     => 'Test store',
			'store_url'      => HTTP_SERVER,
			'customer_id'    => 0,
			'customer_group_id' => $this->oc->get('config')->get('config_customer_group_id'),
			'firstname'      => 'Test',
			'lastname'       => 'Customer',
			'email'          => 'kat-guest@example.com',
			'telephone'      => '1234567',
			'custom_field'   => array(),
			'payment_method' => 'Cash On Delivery',
			'payment_code'   => 'cod',
			'shipping_method' => 'Flat Shipping Rate',
			'shipping_code'   => 'flat.flat',
			'products'       => $order_products,
			'vouchers'       => array(),
			'comment'        => '',
			'total'          => $sub_total,
			'affiliate_id'   => 0,
			'commission'     => 0,
			'marketing_id'   => 0,
			'tracking'       => '',
			'language_id'    => $this->oc->get('config')->get('config_language_id'),
			'currency_id'    => 2,
			'currency_code'  => 'USD',
			'currency_value' => 1,
			'ip'             => '127.0.0.1',
			'forwarded_ip'   => '',
			'user_agent'     => 'ka_oc3_testing',
			'accept_language' => '',
			'totals'         => array(
				array('code' => 'sub_total', 'title' => 'Sub-Total', 'value' => $sub_total, 'sort_order' => 1),
				array('code' => 'total', 'title' => 'Total', 'value' => $sub_total, 'sort_order' => 9),
			),
		);
		foreach (array('payment', 'shipping') as $type) {
			foreach ($address as $key => $value) {
				if (!isset($order[$type . '_' . $key])) {
					$order[$type . '_' . $key] = $value;
				}
			}
		}

		$order_status_id = isset($data['order_status_id']) ? $data['order_status_id'] : $this->oc->get('config')->get('config_order_status_id');
		unset($order['order_status_id']);

		$model_order = $this->oc->model('checkout/order');
		$order_id = $model_order->addOrder($order);
		if (!empty($order_status_id)) {
			$model_order->addOrderHistory($order_id, $order_status_id);
		}
		$cart->clear();

		return $order_id;
	}

	/**
	 * Updates fields of a customer record, e.g. columns added by extensions
	 * (['email_verified' => 1] of the Customer Email Verification extension).
	 */
	public function updateCustomer($customer_id, $fields) {
		$sets = array();
		foreach ($fields as $key => $value) {
			$sets[] = "`" . $key . "` = '" . $this->db()->escape($value) . "'";
		}
		$this->db()->query("UPDATE `" . DB_PREFIX . "customer` SET " . implode(', ', $sets) . " WHERE customer_id = '" . (int)$customer_id . "'");
	}

	/**
	 * Creates an administrator group. $permissions is ['access' => [routes], 'modify' => [routes]].
	 *
	 * @return int user_group_id
	 */
	public function createUserGroup($permissions = array(), $name = '') {
		if (empty($name)) {
			$name = 'Test group ' . substr(md5(uniqid('', true)), 0, 6);
		}
		$permissions += array('access' => array(), 'modify' => array());

		return $this->insert('user_group', array(
			'name'       => $name,
			'permission' => json_encode($permissions),
		));
	}

	/**
	 * Creates an administrator. Without user_group_id the user gets the group of the first
	 * active administrator (full permissions in a fresh store). Log in with OcApp::loginUser().
	 *
	 * @return int user_id
	 */
	public function createUser($data = array()) {
		$salt = 'katsalt1';
		$password = isset($data['password']) ? $data['password'] : 'test1234';
		unset($data['password']);

		if (!isset($data['user_group_id'])) {
			$row = $this->db()->query("SELECT user_group_id FROM `" . DB_PREFIX . "user` WHERE status = '1' ORDER BY user_id LIMIT 1")->row;
			$data['user_group_id'] = $row['user_group_id'];
		}
		$uniq = substr(md5(uniqid('', true)), 0, 10);
		$data += array(
			'username'   => 'kat-' . $uniq,
			'firstname'  => 'Test',
			'lastname'   => 'Admin',
			'email'      => 'kat-admin-' . $uniq . '@example.com',
			'image'      => '',
			'code'       => '',
			'ip'         => '127.0.0.1',
			'status'     => 1,
			'date_added' => date('Y-m-d H:i:s'),
		);
		$data['salt']     = $salt;
		$data['password'] = sha1($salt . sha1($salt . sha1($password)));

		return $this->insert('user', $data);
	}
}
