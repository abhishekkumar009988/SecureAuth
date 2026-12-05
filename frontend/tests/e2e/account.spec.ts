import { test, expect } from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { mkdirSync } from 'node:fs';
const inbox = process.env.MAILPIT_URL || 'http://127.0.0.1:8025';
test('register, verify, sign in, reload, edit profile and sign out', async ({
  page,
  request,
}, info) => {
  const email = 'qa-' + randomBytes(5).toString('hex') + '@example.org',
    pw = 'G4!' + randomBytes(16).toString('hex');
  await page.goto('/account/profile');
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByLabel('Password', { exact: true })).toBeVisible();
  if (process.env.SCREENSHOT_DIR) {
    mkdirSync(process.env.SCREENSHOT_DIR, { recursive: true });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({
      animations: 'disabled',
      path: process.env.SCREENSHOT_DIR + '/login-' + info.project.name + '.png',
    });
  }
  await page.goto('/');
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByRole('heading', { name: 'Sign in', exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Create an account', exact: true }).click();
  await page.getByLabel('Full name').fill('Jordan Gray');
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(pw);
  await page.getByLabel('Confirm password', { exact: true }).fill(pw);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page).toHaveURL(/\/verify$/);
  let id = '';
  await expect
    .poll(
      async () => {
        const json = await (
          await request.get(inbox + '/api/v1/search', {
            params: { query: 'to:' + email },
          })
        ).json();
        id = json.messages?.[0]?.ID;
        return !!id;
      },
      { timeout: 20000 },
    )
    .toBe(true);
  const mail = await (
    await request.get(inbox + '/api/v1/message/' + id)
  ).json();
  if (info.project.name === 'mobile') {
    const url = mail.HTML.match(/href="([^"]+\/verify-link#[a-f0-9]+)"/)[1];
    await page.goto(url);
    await page
      .getByRole('button', { name: 'Confirm email', exact: true })
      .click();
  } else {
    await page
      .getByLabel('Verification code')
      .fill(mail.HTML.match(/<strong>(\d{6})<\/strong>/)[1]);
    await page.getByRole('button', { name: 'Verify email' }).click();
  }
  await expect(page).toHaveURL(/\/login$/);
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Password', { exact: true }).fill(pw);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(
    page.getByRole('heading', { name: 'Jordan Gray' }),
  ).toBeVisible();
  await page.reload();
  await expect(page.getByText(email, { exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Profile', exact: true }).click();
  await page.getByLabel('Full name').fill('Jordan Lee');
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page.getByText('Profile saved.')).toBeVisible();
  await page.getByRole('button', { name: 'Sign out', exact: true }).click();
  await expect(page).toHaveURL(/\/login$/);
  await page.goto('/account');
  await expect(page).toHaveURL(/\/login$/);
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
  ).toBeTruthy();
});

test('API reference opens without signing in', async ({page}) => {
  await page.goto('/docs/');
  await expect(page.getByRole('heading', {name: /SecureAuth/}).first()).toBeVisible();
  await expect(page.getByText('Sign in', {exact:true}).first()).toBeVisible();
});
