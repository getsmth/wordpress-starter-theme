// Security regressions that need a real WordPress: username enumeration, login and
// password reset answers, and the contact form rate limit. inc/client-ip.php has its
// own tests in client-ip.test.php. tests/mu-plugins/ has the helpers wp-env loads.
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

test.describe('login and password reset do not confirm accounts', () => {
  test.skip(!isWpEnv, 'wp-env only');
  test.describe.configure({ mode: 'default' }); // one by one: they share the last caught email

  const EMAIL = 'wordpress@example.com'; // wp-env's admin

  // Everything a visitor can compare. The page repeats the submitted name, so mask that.
  const submit = async (request, path, form, headers = {}) => {
    const response = await request.post(path, { form, headers, maxRedirects: 0 });
    const name = form.log ?? form.user_login;
    return {
      status: response.status(),
      headers: response
        .headersArray()
        .filter((h) => !/^(date|expires|content-length|keep-alive)$/i.test(h.name))
        .map((h) => `${h.name}: ${h.value}`),
      body: (await response.text()).replaceAll(`value="${name}"`, 'value="NAME"'),
    };
  };

  test('failed logins look the same', async ({ request }) => {
    for (const extra of [{}, { 'interim-login': '1' }]) {
      const attempt = (log) => submit(request, '/wp-login.php', { log, pwd: 'wrong', ...extra });
      const known = await attempt('admin');
      expect(known.status).toBe(200);
      expect(known.body).toContain('Invalid username, email address or incorrect password.');
      expect(known.body).toContain('value="NAME"');
      expect(known.body).toContain("classList.add('shake')");
      for (const log of ['nobody', EMAIL, 'nobody@example.com']) {
        expect(await attempt(log), log).toEqual(known);
      }
    }
  });

  test('plugins still get the original login error codes', async ({ request }) => {
    for (const [log, code] of [
      ['admin', 'incorrect_password'],
      ['nobody', 'invalid_username'],
      ['nobody@example.com', 'invalid_email'],
    ]) {
      const response = await request.post('/wp-login.php', { form: { log, pwd: 'wrong' }, headers: { 'X-Test-Login': '1' } });
      expect(response.headers()['x-test-login-code'], log).toBe(code);
    }
  });

  test('harmless messages stay', async ({ request }) => {
    const text = async (path, form) => (await (form ? request.post(path, { form }) : request.get(path))).text();
    expect(await text('/wp-login.php', { log: '', pwd: 'x' })).toContain('The username field is empty.');
    expect(await text('/wp-login.php', { log: 'admin', pwd: '' })).toContain('The password field is empty.');
    expect(await text('/wp-login.php?loggedout=true')).toContain('You are now logged out.');
    expect(await text('/wp-login.php?interim-login=1')).toContain('Your session has expired.');
    expect(await text('/wp-login.php?action=lostpassword', { user_login: '' })).toContain('Please enter a username or email address.');
    expect(await text('/wp-login.php?action=lostpassword&error=expiredkey')).toContain('Your password reset link has expired.');
  });

  test('a correct login works', async ({ page }) => {
    await logIn(page);
    await expect(page.locator('#wpadminbar')).toBeVisible();
  });

  test('password resets look the same', async ({ request }) => {
    for (const [query, extra, target] of [
      ['', {}, 'wp-login.php?checkemail=confirm'],
      ['&error=invalidkey', {}, 'wp-login.php?checkemail=confirm'],
      ['', { redirect_to: '/?sent=1' }, '/?sent=1'],
    ]) {
      const reset = (user_login, headers) =>
        submit(request, `/wp-login.php?action=lostpassword${query}`, { user_login, ...extra }, headers);
      const known = await reset('admin');
      expect(known.status).toBe(302);
      expect(known.headers.find((h) => /^location:/i.test(h))).toMatch(new RegExp(`${target.replace(/[?]/g, '\\?')}$`));
      for (const user_login of ['nobody', EMAIL, 'nobody@example.com']) {
        expect(await reset(user_login), user_login).toEqual(known);
      }
      expect(await reset('admin', { 'X-Test-Mail': 'fail' }), 'email not sent').toEqual(known);
    }
    expect(await (await request.get('/wp-login.php?checkemail=confirm')).text()).toContain('If an account matches');
  });

  test('only a real account gets the reset email', async ({ request }) => {
    const lastMail = async () => (await request.get('/?test-mail')).json();
    const reset = (user_login) => request.post('/wp-login.php?action=lostpassword', { form: { user_login } });
    await lastMail(); // drop emails from earlier tests
    await reset('nobody');
    expect(await lastMail()).toBe(false);
    for (const user_login of ['admin', EMAIL]) {
      await reset(user_login);
      const mail = await lastMail();
      expect(mail.to).toBe(EMAIL);
      expect(mail.message).toMatch(/wp-login\.php\?login=admin&key=\w+&action=rp/);
    }
  });

  test('application passwords do not confirm accounts', async ({ page, playwright, baseURL }) => {
    await logIn(page);
    await page.goto('/wp-admin/post.php?post=1&action=edit');
    const api = (options) => page.evaluate((o) => window.wp.apiFetch(o), options);
    const path = '/wp/v2/users/me/application-passwords';
    const created = await api({ path, method: 'POST', data: { name: `test ${Date.now()}` } });
    const visitor = await playwright.request.newContext({ baseURL });
    const call = async (user, password) => {
      const credentials = Buffer.from(`${user}:${password}`).toString('base64');
      const headers = { Authorization: `Basic ${credentials}`, 'X-Test-Early-User': '1' };
      const response = await visitor.get('/wp-json/wp/v2/users/me', { headers });
      return { status: response.status(), json: await response.json() };
    };
    try {
      const known = await call('admin', 'wrong');
      expect(known.status).toBe(401);
      expect(known.json.code).toBe('incorrect_password');
      for (const user of ['nobody', EMAIL, 'nobody@example.com']) {
        expect(await call(user, 'wrong'), user).toEqual(known);
      }
      expect((await call('admin', created.password)).json.slug).toBe('admin');
    } finally {
      await api({ path: `${path}/${created.uuid}`, method: 'DELETE' });
      await visitor.dispose();
    }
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
