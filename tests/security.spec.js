// Security regressions that need a real WordPress: username enumeration and the
// contact form rate limit. inc/client-ip.php has its own tests in client-ip.test.php.
import { test, expect } from '@playwright/test';

// These need wp-env's `admin` user or use up a rate limit, so never run them elsewhere.
const isWpEnv = (process.env.TEST_URL || '').startsWith('http://localhost:8888');

// The login name, except in WordPress's own asset names such as wp-admin or admin-bar.
const USERNAME = /(?<![\w-])admin(?![\w-])/;

const logIn = async (page) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
};

test.describe('usernames stay private for visitors', () => {
  test.skip(!isWpEnv, 'wp-env only');

  // [existing author, made-up author]: both must get the same answer.
  for (const [real, fake] of [
    ['/?author=1', '/?author=9999'],
    ['/index.php?author=1', '/index.php?author=9999'],
    ['/?author_name=admin', '/?author_name=nobody'],
    ['/author/admin/', '/author/nobody/'],
    ['/author/admin/feed/', '/author/nobody/feed/'],
  ]) {
    test(`${real} answers like ${fake}`, async ({ request, baseURL }) => {
      for (const path of [real, fake]) {
        const response = await request.get(path, { maxRedirects: 0 });
        expect(response.status(), path).toBe(301);
        expect(response.headers().location, path).toBe(new URL('/', baseURL).href);
      }
    });
  }

  for (const path of [
    '/wp-json/wp/v2/users',
    '/wp-json/wp/v2/users/1',
    '/wp-json/wp/v2/users/9999',
    '/?rest_route=/wp/v2/users',
    '/?rest_route=/WP/V2/Users/1',
  ]) {
    test(`${path} needs a login`, async ({ request }) => {
      const response = await request.get(path);
      expect(response.status()).toBe(401);
      expect((await response.json()).code).toBe('rest_user_forbidden');
    });
  }

  test('there is no users sitemap', async ({ request }) => {
    expect(await (await request.get('/wp-sitemap.xml')).text()).not.toContain('sitemap-users');
    expect((await request.get('/wp-sitemap-users-1.xml')).status()).toBe(404);
  });

  // wp-env's "Hello world!" post was written by `admin`, whose display name is also `admin`.
  for (const path of [
    '/wp-json/wp/v2/posts?_embed=author',
    '/wp-json/wp/v2/comments?_embed',
    '/feed/',
    '/feed/atom/',
    '/comments/feed/',
    '/hello-world/',
  ]) {
    test(`${path} does not contain the username`, async ({ request }) => {
      const response = await request.get(path);
      expect(response.status()).toBe(200);
      expect(await response.text()).not.toMatch(USERNAME);
    });
  }

  test('feeds show the site name instead of the login name', async ({ request }) => {
    const feed = await (await request.get('/feed/')).text();
    const siteName = feed.match(/<title>([^<]*)<\/title>/)?.[1];
    expect(feed).toContain(`<dc:creator><![CDATA[${siteName}]]></dc:creator>`);
  });
});

test.describe('administrators keep access to users', () => {
  test.skip(!isWpEnv, 'wp-env only');

  test('in wp-admin, REST and the block editor', async ({ page }) => {
    await logIn(page);
    const refused = [];
    page.on('response', (r) => {
      if (/users/.test(decodeURIComponent(r.url())) && r.status() >= 400) refused.push(r.url());
    });
    await page.goto('/wp-admin/edit.php?author=1');
    await expect(page.locator('td.author').first()).toHaveText('admin');
    await page.goto('/wp-admin/post.php?post=1&action=edit');
    await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId() === 1);
    const users = await page.evaluate(() => window.wp.apiFetch({ path: '/wp/v2/users?context=edit' }));
    expect(users.map((user) => user.slug)).toContain('admin');
    const embedded = await page.evaluate(() => window.wp.apiFetch({ path: '/wp/v2/posts/1?_embed=author' }));
    expect(embedded._embedded.author[0].name).toBe('admin');
    await expect(page.locator('.interface-complementary-area')).toContainText(/Author\s*admin/);
    expect(refused).toEqual([]);
  });
});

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
