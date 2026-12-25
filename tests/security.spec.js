// Security regressions that need a real WordPress: username enumeration and the
// contact form rate limit. inc/client-ip.php has its own tests in client-ip.test.php.
import { test, expect } from '@playwright/test';

// These need wp-env's `admin` user or use up a rate limit, so never run them elsewhere.
const isWpEnv = (process.env.TEST_URL || '').startsWith('http://localhost:8888');

for (const path of ['/?author=1', '/index.php?author=1', '/author/admin/', '/?author_name=admin']) {
  test(`${path} does not reveal a username`, async ({ request, baseURL }) => {
    test.skip(!isWpEnv, 'wp-env only');
    const response = await request.get(path, { maxRedirects: 0 });
    expect(response.status()).toBe(301);
    expect(response.headers().location).toBe(new URL('/', baseURL).href);
  });
}

test('a spoofed X-Forwarded-For does not reset the contact form limit', async ({ request }) => {
  test.skip(!isWpEnv, 'wp-env only');
  const html = await (await request.get('/')).text();
  const nonce = html.match(/"nonce":"([^"]+)"/)?.[1];
  expect(nonce).toBeTruthy();

  // wp-env's Apache takes the right-most address as REMOTE_ADDR and passes the rest on,
  // like a real proxy. That address is the visitor; the changing one is the spoof. The
  // visitor is random so that a second run doesn't meet the first run's limit.
  const part = () => Math.floor(Math.random() * 65536).toString(16);
  const visitor = `2001:db8:${part()}::${part()}`;
  const statuses = [];
  for (let i = 1; i <= 4; i++) {
    const response = await request.post('/wp-admin/admin-ajax.php', {
      headers: { 'X-Forwarded-For': `1.2.3.${i}, ${visitor}` },
      form: { action: 'wps_contact', nonce }, // no fields: rejected before any mail is sent
    });
    statuses.push(response.status());
  }
  expect(statuses).toEqual([422, 422, 422, 429]);
});
