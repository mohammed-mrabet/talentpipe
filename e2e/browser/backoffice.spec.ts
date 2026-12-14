import { expect, test, type Page } from '@playwright/test';
import { BACKOFFICE, login } from './fixtures';

/**
 * One session for the whole file. Logging in before every test would hit the
 * gateway's login rate limit (5/min), and reusing a saved session would trip
 * refresh-token reuse detection: both are security features working as intended.
 */
test.describe.configure({ mode: 'serial' });

test.describe('Back-office (recruiter journey)', () => {
  let page: Page;

  test.beforeAll(async ({ browser }) => {
    page = await (await browser.newContext()).newPage();
  });
  test.afterAll(async () => {
    await page.context().close();
  });

  test('protected pages redirect to the login page, wrong passwords are refused', async () => {
    await page.goto(`${BACKOFFICE}/pipeline`);
    await expect(page).toHaveURL(/\/login\?next=(%2F|\/)pipeline/);
    await page.getByLabel('E-mail professionnel').fill('admin@talentpipe.local');
    await page.getByLabel('Mot de passe').fill('wrong-password');
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page.getByRole('alert')).toHaveText(/Identifiants incorrects|Trop de tentatives/);
  });

  test('the dashboard shows the recruiting funnel', async () => {
    await login(page);
    await expect(page.getByText('Candidatures', { exact: true })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Entonnoir' })).toBeVisible();
  });

  test('drag & drop moves a candidate to the next stage, and refusing requires a reason', async () => {
    await page.getByRole('link', { name: 'Pipeline' }).click();
    const columns = page.locator('section.col');
    const applied = columns.filter({ hasText: 'Nouvelles' });
    const screening = columns.filter({ hasText: 'Présélection' });
    const rejected = columns.filter({ hasText: 'Refusés' });
    await expect(applied.locator('article').first()).toBeVisible();

    const card = applied.locator('article').first();
    const name = (await card.locator('strong').textContent())!.trim();
    await card.dragTo(screening);
    const moved = screening.locator('article', { hasText: name }).first();
    await expect(moved).toBeVisible();

    // An impossible move is refused on the client and never sent.
    await moved.dragTo(columns.filter({ hasText: 'Embauchés' }));
    await expect(page.getByText('ne respecte pas le processus')).toBeVisible();

    await moved.dragTo(rejected);
    const dialog = page.getByRole('dialog', { name: 'Refuser la candidature' });
    await expect(dialog.getByRole('button', { name: 'Refuser' })).toBeDisabled();
    await dialog.getByLabel('Motif').fill('Profil trop éloigné du poste');
    await dialog.getByRole('button', { name: 'Refuser' }).click();
    await expect(rejected.locator('article', { hasText: name }).first()).toBeVisible();
  });

  test('the application panel shows the CV relevance as an aid, with the audit trail', async () => {
    await page.locator('section.col').filter({ hasText: 'Refusés' }).locator('article').first().click();
    const panel = page.getByRole('dialog', { name: 'Candidature' });
    await expect(panel.getByRole('heading', { name: 'Pertinence du CV' })).toBeVisible();
    await expect(panel.getByText('RGPD, art. 22')).toBeVisible();
    await expect(panel.getByRole('heading', { name: 'Historique' })).toBeVisible();
    await panel.getByRole('button', { name: 'Fermer' }).click();
  });

  test('the interview calendar and the team page are reachable', async () => {
    await page.getByRole('link', { name: 'Entretiens' }).click();
    await expect(page.getByRole('heading', { name: 'Entretiens' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cette semaine' })).toBeVisible();
    await page.getByRole('link', { name: 'Équipe' }).click();
    await expect(page.getByRole('cell', { name: 'admin@talentpipe.local' })).toBeVisible();
  });

  test('logging out closes the session', async () => {
    await page.getByRole('button', { name: 'Se déconnecter' }).click();
    await expect(page).toHaveURL(/\/login/);
    await page.goto(`${BACKOFFICE}/`);
    await expect(page).toHaveURL(/\/login/);
  });
});
