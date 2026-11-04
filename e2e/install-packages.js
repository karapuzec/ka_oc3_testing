/*
	Installs extension packages into the test store through the admin UI.

	Usage (from a folder where @playwright/test is installed):
		node install-packages.js <package.ocmod.zip> [...] [--extension=<type>:<code> ...]

	For each package: Extensions > Installer upload, then the modification cache is refreshed.
	Then every --extension is installed at Extensions > Extensions in the given order.

	Environment: see helpers.js (KA_TEST_STORE_URL, KA_TEST_ADMIN_USER, KA_TEST_ADMIN_PASSWORD).
*/

const path = require('path');
const helpers = require('./helpers');

const { chromium } = require(require.resolve('@playwright/test', { paths: [process.cwd(), __dirname] }));

async function main() {
	const packages = [];
	const extensions = [];
	for (const arg of process.argv.slice(2)) {
		if (arg.startsWith('--extension=')) {
			const [type, code] = arg.substring('--extension='.length).split(':');
			extensions.push({ type, code });
		} else {
			packages.push(path.resolve(arg));
		}
	}

	const browser = await chromium.launch();
	const page = await browser.newPage();
	page.setDefaultTimeout(60000);
	try {
		await helpers.blockExternalRequests(page);
		const token = await helpers.adminLogin(page);

		for (const file of packages) {
			console.log('Installing package ' + file);
			await helpers.installPackage(page, token, file);
			await helpers.refreshModifications(page, token);
			// the first admin request after a refresh rebuilds the kamod cache and its config
			await page.goto(helpers.adminUrl('customer/customer', token), { waitUntil: 'domcontentloaded' });
		}

		for (const extension of extensions) {
			console.log(`Installing extension ${extension.type}/${extension.code}`);
			await helpers.installExtension(page, token, extension.type, extension.code);
		}
	} finally {
		await browser.close();
	}
}

main().catch((error) => {
	console.error(error.message);
	process.exit(1);
});
