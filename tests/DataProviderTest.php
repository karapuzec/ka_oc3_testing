<?php

use KaTesting\TestCase;

/*
	Data providers work with the platform TestCase (tests run in separate processes).
*/
class DataProviderTest extends TestCase {

	public function values() {
		return array(
			'number' => array(1, 'one'),
			'text'   => array(2, "O'Brien; \"Ltd\""),
		);
	}

	/**
	 * @dataProvider values
	 */
	public function testDataProviderArgumentsArePassed($id, $name) {
		$this->assertIsInt($id);
		$this->assertNotSame('', $name);
		$this->assertSame(array($id, $name), $this->getProvidedData());
	}
}
