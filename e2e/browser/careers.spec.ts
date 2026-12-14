import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { CAREERS, cvPdf, RUN } from './fixtures';

test.describe('Careers site (candidate journey)', () => {
  test('a candidate finds an offer, applies, then follows the application', async ({ page }) => {
    await page.goto(CAREERS);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await page.getByRole('link').filter({ has: page.getByRole('heading', { level: 2 }) }).first().click();
    await expect(page.getByRole('heading', { name: 'Postuler' })).toBeVisible();

    // Client-side validation first (the server validates again).
    await page.getByRole('button', { name: 'Envoyer ma candidature' }).click();
    await expect(page.getByText('Indiquez votre nom complet.')).toBeVisible();
    await expect(page.getByText('Ajoutez votre CV au format PDF.')).toBeVisible();

    const email = `camille.${RUN}@example.com`;
    await page.getByLabel('Nom complet').fill('Camille Navigateur');
    await page.getByLabel('E-mail').fill(email);
    await page.getByLabel(/^CV/).setInputFiles({ name: 'cv.pdf', mimeType: 'application/pdf', buffer: cvPdf('Developpeuse PHP Symfony Docker') });
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Envoyer ma candidature' }).click();

    const status = page.getByRole('status');
    await expect(status).toContainText('votre candidature est bien envoyée');
    const reference = (await status.locator('code').textContent())!.trim();
    expect(reference).toMatch(/^[A-F0-9]{10}$/);

    await status.getByRole('link', { name: 'suivre votre candidature' }).click();
    await page.getByLabel('Référence').fill(reference.toLowerCase());
    await page.getByLabel('E-mail').fill(email);
    await page.getByRole('button', { name: /Voir où en est/ }).click();
    await expect(page.getByText('Statut : Candidature reçue')).toBeVisible();
  });

  test('a wrong reference reveals nothing', async ({ page }) => {
    await page.goto(`${CAREERS}/suivi`);
    await page.getByLabel('Référence').fill('ABCDEF1234');
    await page.getByLabel('E-mail').fill('nobody@example.com');
    await page.getByRole('button', { name: /Voir où en est/ }).click();
    // Not getByRole('alert'): Next.js adds its own role="alert" route announcer.
    await expect(page.locator('form [role=alert]')).toHaveText('Aucune candidature ne correspond à cette référence et à cette adresse.');
  });

  test('pages are served with a strict Content-Security-Policy', async ({ page }) => {
    const response = await page.goto(CAREERS);
    const csp = response!.headers()['content-security-policy'];
    expect(csp).toContain("script-src 'self' 'nonce-");
    expect(csp).toContain("frame-ancestors 'none'");
  });

  test('home page and application form have no serious accessibility violations', async ({ page }) => {
    await page.goto(CAREERS);
    const home = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze();
    expect(home.violations.filter((v) => ['serious', 'critical'].includes(v.impact ?? ''))).toEqual([]);

    await page.getByRole('link').filter({ has: page.getByRole('heading', { level: 2 }) }).first().click();
    await expect(page.getByRole('heading', { name: 'Postuler' })).toBeVisible();
    const form = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).analyze();
    expect(form.violations.filter((v) => ['serious', 'critical'].includes(v.impact ?? ''))).toEqual([]);
  });
});
