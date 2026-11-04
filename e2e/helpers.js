/*
	Shared Playwright helpers for OpenCart 3 stores (default theme markup).

	The file has no dependencies, so a module can require it from tests/platform/e2e/helpers.js
	while @playwright/test is installed in the module's own e2e folder.

	Environment:
		KA_TEST_STORE_URL       store URL with a trailing slash
		KA_TEST_ADMIN_USER      admin username (default: admin)
		KA_TEST_ADMIN_PASSWORD  admin password (default: test)
		KA_TEST_PHP             PHP binary for runPhp() (default: php)
*/

const { execFileSync } = require('child_process');
const path = require('path');

const storeUrl = (process.env.KA_TEST_STORE_URL || 'http://localhost/').replace(/\/?$/, '/');

function url(route, params = {}) {
	const query = new URLSearchParams(Object.assign({ route }, params));
	return storeUrl + 'index.php?' + query.toString();
}

function adminUrl(route, token, params = {}) {
	const query = new URLSearchParams(Object.assign({ route, user_token: token }, params));
	return storeUrl + 'admin/index.php?' + query.toString();
}

/*
	Runs a PHP script (e.g. a fixture seeder) and returns its JSON output.
*/
function runPhp(script, args = []) {
	const output = execFileSync(process.env.KA_TEST_PHP || 'php', [script].concat(args), { encoding: 'utf8' });
	return JSON.parse(output);
}

/*
	Restores the database snapshot (KA_TEST_DB_SNAPSHOT) with bin/db.php of the platform.
	Use it in a Playwright globalSetup.
*/
function restoreDatabase() {
	const snapshot = process.env.KA_TEST_DB_SNAPSHOT;
	if (!snapshot) {
		return;
	}
	execFileSync(process.env.KA_TEST_PHP || 'php', [
		path.join(__dirname, '..', 'bin', 'db.php'), 'restore', process.env.KA_TEST_DB_NAME, snapshot
	], { stdio: 'inherit' });

	// PHP scripts started by tests must not restore the database again
	process.env.KA_TEST_DB_RESTORED = '1';
}

/*
	Aborts requests to other hosts (analytics, share buttons, CDNs). Test stores often run
	without internet access, and such requests delay the page load event.
*/
async function blockExternalRequests(page) {
	const host = new URL(storeUrl).host;
	await page.route('**/*', (route) => {
		if (new URL(route.request().url()).host === host) {
			return route.continue();
		}
		return route.abort();
	});
}

/*
	Logs in to the admin area and returns the user_token.

	The login starts from a light page (customer list by default) because OpenCart returns
	to it after the login; the dashboard widgets may call remote services and load slowly.
*/
async function adminLogin(page, username, password, route = 'customer/customer') {
	await page.goto(storeUrl + 'admin/index.php?route=' + route, { waitUntil: 'domcontentloaded' });
	await page.fill('#input-username', username || process.env.KA_TEST_ADMIN_USER || 'admin');
	await page.fill('#input-password', password || process.env.KA_TEST_ADMIN_PASSWORD || 'test');
	await page.click('button[type=submit]');
	await page.waitForURL(/user_token=/, { waitUntil: 'domcontentloaded' });

	return new URL(page.url()).searchParams.get('user_token');
}

/*
	Uploads an .ocmod.zip package at Extensions > Installer and waits until all install steps
	(upload, unzip, move, xml, remove) are done. Throws the installer error message on failure.
*/
async function installPackage(page, token, zipFile) {
	await page.goto(adminUrl('marketplace/installer', token), { waitUntil: 'domcontentloaded' });
	const chooser = page.waitForEvent('filechooser');
	await page.click('#button-upload');
	await (await chooser).setFiles(zipFile);

	const result = page.locator('#progress-text .text-success, #progress-text .text-danger');
	await result.first().waitFor({ timeout: 120000 });
	const error = page.locator('#progress-text .text-danger');
	if (await error.count()) {
		throw new Error('Cannot install ' + zipFile + ': ' + await error.first().innerText());
	}
}

/*
	Refreshes the OCMOD modification cache at Extensions > Modifications.
*/
async function refreshModifications(page, token) {
	await page.goto(adminUrl('marketplace/modification', token), { waitUntil: 'domcontentloaded' });
	await Promise.all([
		page.waitForURL(/route=marketplace\/modification/, { waitUntil: 'domcontentloaded' }),
		page.click('a[href*="marketplace/modification/refresh"]'),
	]);
	await page.locator('.alert-success').waitFor();
}

/*
	Installs an extension at Extensions > Extensions (type = extension type, e.g. 'module'
	or 'ka_extensions') by its code. Does nothing when the extension is installed already.
*/
async function installExtension(page, token, type, code) {
	const button = page.locator(`a[href*="/install"][href*="extension=${code}"]`);
	// the list is loaded by AJAX; right after a package upload the first load may miss new extensions
	for (let attempt = 1; ; attempt++) {
		await page.goto(adminUrl('marketplace/extension', token, { type }), { waitUntil: 'domcontentloaded' });
		try {
			await button.first().waitFor({ state: 'attached', timeout: 10000 });
			break;
		} catch (error) {
			if (attempt == 3) {
				throw error;
			}
		}
	}
	await Promise.all([
		page.waitForResponse(/extension\/.*install/),
		button.first().click(),
	]);
	await page.locator(`a[href*="/uninstall"][href*="extension=${code}"]`).first().waitFor({ state: 'attached' });
}

async function customerLogin(page, email, password) {
	await page.goto(url('account/login'), { waitUntil: 'domcontentloaded' });
	await page.fill('#input-email', email);
	await page.fill('#input-password', password);
	await page.click('#content input[type=submit]');
	await page.waitForURL(/route=account\/account/, { waitUntil: 'domcontentloaded' });
}

async function customerLogout(page) {
	await page.goto(url('account/logout'), { waitUntil: 'domcontentloaded' });
}

/*
	Adds a product to the cart from its product page.
*/
async function addToCart(page, productId, quantity = 1) {
	await page.goto(url('product/product', { product_id: productId }), { waitUntil: 'domcontentloaded' });
	await page.fill('#input-quantity', String(quantity));
	const response = page.waitForResponse(/route=checkout\/cart\/add/);
	await page.click('#button-cart');
	await response;
}

/*
	Clicks a checkout step button and waits for the AJAX request it triggers.
*/
async function checkoutStep(page, buttonSelector) {
	const button = page.locator(buttonSelector);
	await button.waitFor({ state: 'visible' });
	await button.click();
	await page.waitForLoadState('networkidle');
}

/*
	Passes the standard checkout of a logged in customer with an existing address.
	Selects the first available option of every shipping and payment method group.
	Returns the order success page URL.
*/
async function checkoutAsCustomer(page) {
	await page.goto(url('checkout/checkout'), { waitUntil: 'domcontentloaded' });
	await page.waitForLoadState('networkidle');

	await checkoutStep(page, '#button-payment-address');
	await checkoutStep(page, '#button-shipping-address');
	await checkFirstRadioInGroups(page, '#collapse-shipping-method');
	await checkoutStep(page, '#button-shipping-method');
	await checkFirstRadioInGroups(page, '#collapse-payment-method');
	const agree = page.locator('#collapse-payment-method input[name=agree]');
	if (await agree.count()) {
		await agree.check();
	}
	await checkoutStep(page, '#button-payment-method');
	await page.locator('#button-confirm').click();
	await page.waitForURL(/route=checkout\/success/);

	return page.url();
}

/*
	Fills visible custom fields named like "<prefix>[id]" inside the container with the
	first available value. Required custom fields are common in real stores.
*/
async function fillCustomFields(page, prefix, container = 'body') {
	const scope = page.locator(container);
	for (const input of await scope.locator(`input[type=text][name^="${prefix}["]:visible, textarea[name^="${prefix}["]:visible`).all()) {
		await input.fill('Test value');
	}
	for (const select of await scope.locator(`select[name^="${prefix}["]:visible`).all()) {
		await select.selectOption({ index: 1 });
	}
	const names = new Set();
	for (const input of await scope.locator(`input[type=radio][name^="${prefix}["]:visible, input[type=checkbox][name^="${prefix}["]:visible`).all()) {
		const name = await input.getAttribute('name');
		if (!names.has(name)) {
			names.add(name);
			await input.check();
		}
	}
}

/*
	Passes the standard checkout as a guest. The payment address is used for shipping.
	Returns the order success page URL.
*/
async function checkoutAsGuest(page, customer = {}) {
	const data = Object.assign({
		firstname: 'Guest',
		lastname: 'Customer',
		email: `guest-${Date.now()}@example.com`,
		telephone: '1234567',
		address_1: '1 Test street',
		city: 'London',
		postcode: 'E1 1AA',
		country_id: '222',
		zone_id: '3553',
	}, customer);

	await page.goto(url('checkout/checkout'), { waitUntil: 'domcontentloaded' });
	await page.waitForLoadState('networkidle');
	await page.locator('input[name=account][value=guest]').check();
	await checkoutStep(page, '#button-account');

	for (const field of ['firstname', 'lastname', 'email', 'telephone', 'address-1', 'city', 'postcode']) {
		await page.fill('#input-payment-' + field, data[field.replace('-', '_')]);
	}
	// zones are reloaded by AJAX on every country change
	const zones = page.waitForResponse(/route=checkout\/checkout\/country/);
	await page.selectOption('#input-payment-country', data.country_id);
	await zones;
	await page.locator(`#input-payment-zone option[value="${data.zone_id}"]`).waitFor({ state: 'attached' });
	await page.selectOption('#input-payment-zone', data.zone_id);
	await fillCustomFields(page, 'custom_field', '#collapse-payment-address');
	await checkoutStep(page, '#button-guest');

	await checkFirstRadioInGroups(page, '#collapse-shipping-method');
	await checkoutStep(page, '#button-shipping-method');
	await checkFirstRadioInGroups(page, '#collapse-payment-method');
	const agree = page.locator('#collapse-payment-method input[name=agree]');
	if (await agree.count()) {
		await agree.check();
	}
	await checkoutStep(page, '#button-payment-method');
	await page.locator('#button-confirm').click();
	await page.waitForURL(/route=checkout\/success/);

	return page.url();
}

async function checkFirstRadioInGroups(page, containerSelector) {
	const radios = page.locator(containerSelector + ' input[type=radio]');
	await radios.first().waitFor({ state: 'visible' });
	const names = new Set();
	for (const radio of await radios.all()) {
		const name = await radio.getAttribute('name');
		if (!names.has(name)) {
			names.add(name);
			await radio.check();
		}
	}
}

module.exports = {
	storeUrl,
	url,
	adminUrl,
	runPhp,
	blockExternalRequests,
	restoreDatabase,
	adminLogin,
	installPackage,
	refreshModifications,
	installExtension,
	customerLogin,
	customerLogout,
	addToCart,
	fillCustomFields,
	checkoutAsCustomer,
	checkoutAsGuest,
	checkFirstRadioInGroups,
};
