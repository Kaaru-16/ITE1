// Read-only HTTP check of the project on XAMPP Apache: pages, assets, API responses and hidden files.
// Run: node tests/smoke.cjs   (set TEYVAT_URL to check another address)
const assert = require('node:assert/strict');

const root = process.env.TEYVAT_URL || 'http://localhost/ITelect/ITE1/';

async function request(route, statuses, options) {
    const url = new URL(route, root);
    const response = await fetch(url, { ...options, redirect: 'manual', signal: AbortSignal.timeout(10000) });
    assert.ok(statuses.includes(response.status), `${url.pathname} returned HTTP ${response.status}`);
    return response;
}

async function checkPage(route, title) {
    const response = await request(route, [200]);
    assert.match(response.headers.get('content-type') || '', /text\/html/i);
    assert.match(await response.text(), title);
}

async function checkAsset(route, contentType) {
    const response = await request(route, [200], { method: 'HEAD' });
    assert.match(response.headers.get('content-type') || '', contentType);
}

async function verify() {
    await Promise.all([
        checkPage('teyvat-site/', /<title>[^<]*Teyvat Travel Services/i),
        checkPage('teyvat-site/mondstadt.html', /<title>[^<]*Mondstadt/i),
        checkPage('teyvat-site/departures.php', /<title>[^<]*Departures/i),
        checkPage('guild-portal/', /<title>[^<]*Guild Portal/i),
        checkAsset('teyvat-site/css/company.css', /text\/css/i),
        checkAsset('teyvat-site/image/site-icon.png', /image\/png/i),
        checkAsset('guild-portal/css/portal.css', /text\/css/i),
        checkAsset('shared/css/departures.css', /text\/css/i),
        checkAsset('shared/image/home-imgLogo12.png', /image\/png/i),
    ]);

    // Traveler pages send signed-out visitors to sign in.
    for (const page of ['bookings.php', 'settings.php']) {
        const signedOut = await request(`teyvat-site/${page}`, [303]);
        assert.match(signedOut.headers.get('location') || '', /^login\.php$/);
    }

    const inquiry = 'teyvat-site/api/submit-inquiry.php';
    const unsupportedMethod = await request(inquiry, [405], { method: 'HEAD' });
    assert.equal(unsupportedMethod.headers.get('allow'), 'POST');
    // Bookings need a signed-in traveler and the session's CSRF token.
    const invalidInquiry = await request(inquiry, [403], {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
    });
    assert.equal((await invalidInquiry.json()).success, false);
    const account = await request('teyvat-site/api/account.php', [200]);
    assert.equal((await account.json()).signedIn, false);
    const session = await request('guild-portal/api/portal-data.php?action=session', [200]);
    assert.equal((await session.json()).authenticated, false);
    const dashboard = await request('guild-portal/api/portal-data.php?action=dashboard_data', [401]);
    assert.ok((await dashboard.json()).error);

    const hidden = ['.git/config', '.gitignore', '.htaccess', 'tests/smoke.cjs', 'database/connection.php',
        'database/departures.php', 'shared/session.php', 'shared/payment-methods.php', 'teyvat-site/includes/customer.php',
        'guild-portal/includes/director-fragment.php', 'guild-portal/api/mysql-store.php', 'guild-portal/data/', 'shared/'];
    for (const route of hidden) await request(route, [403, 404], { method: 'HEAD' });
    console.log('XAMPP pages, assets, PHP responses and hidden files passed.');
}

verify().catch(error => { console.error(error.message); process.exitCode = 1; });
