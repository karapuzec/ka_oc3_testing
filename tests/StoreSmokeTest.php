<?php

use KaTesting\TestCase;

class StoreSmokeTest extends TestCase {

	public function testCatalogHomePageRenders() {
		$oc = $this->bootCatalog();
		$result = $oc->request('common/home');
		$this->assertStringContainsString('</html>', $result['output']);
	}

	public function testAdminProductListRendersForLoggedUser() {
		$oc = $this->bootAdmin();
		$result = $oc->request('catalog/product');
		$this->assertStringContainsString('id="form-product"', $result['output']);
		$this->assertStringNotContainsString('input-username', $result['output']);
	}

	public function testAdminProductModel() {
		$oc = $this->bootAdmin();
		$product_id = $this->fixtures()->createProduct(array('name' => 'Smoke product'));
		$product = $oc->model('catalog/product')->getProduct($product_id);
		$this->assertSame('Smoke product', $product['name']);
	}

	public function testCustomerLoginAndOrder() {
		$oc = $this->bootCatalog();
		$fixtures = $this->fixtures();
		$product_id = $fixtures->createProduct();
		$customer_id = $fixtures->createCustomer(array('email' => $this->uniq() . '@example.com'));
		$customer = $this->queryRow("SELECT email FROM " . DB_PREFIX . "customer WHERE customer_id = " . (int)$customer_id);

		$oc->loginCustomer($customer['email']);
		$this->assertSame((int)$customer_id, (int)$oc->get('customer')->getId());

		$order_id = $fixtures->createOrder(array($product_id => 2), array('customer_id' => $customer_id));
		$row = $this->queryRow("SELECT quantity FROM " . DB_PREFIX . "order_product WHERE order_id = " . (int)$order_id);
		$this->assertSame('2', $row['quantity']);
	}
}
