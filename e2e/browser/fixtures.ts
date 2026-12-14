import { expect, type Page } from '@playwright/test';

export const BACKOFFICE = process.env.BACKOFFICE_URL ?? 'http://localhost:8080';
export const CAREERS = process.env.CAREERS_URL ?? 'http://localhost:3001';
export const ADMIN = {
  email: process.env.ADMIN_EMAIL ?? 'admin@talentpipe.local',
  password: process.env.ADMIN_PASSWORD ?? 'Admin-Demo-2027!',
};
export const RUN = Date.now().toString(36);

export async function login(page: Page, email = ADMIN.email, password = ADMIN.password) {
  await page.goto(`${BACKOFFICE}/login`);
  await page.getByLabel('E-mail professionnel').fill(email);
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page.getByRole('heading', { name: /^Bonjour/ })).toBeVisible();
}

/** A small real PDF with extractable text (fictitious CV). */
export function cvPdf(text: string): Buffer {
  const stream = `BT /F1 11 Tf 40 780 Td (${text.replace(/[()\\]/g, '')}) Tj ET`;
  const objs = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
    `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
  ];
  let pdf = '%PDF-1.7\n';
  const offsets = objs.map((body, i) => {
    const at = pdf.length;
    pdf += `${i + 1} 0 obj\n${body}\nendobj\n`;
    return at;
  });
  const xref = pdf.length;
  pdf += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}`;
  pdf += `trailer << /Size ${objs.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
  return Buffer.from(pdf);
}
