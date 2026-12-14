import { describe, expect, it } from 'vitest';
import { publishedSince } from '../src/lib/jobs';
import { MAX_CV_BYTES, validateApplication } from '../src/lib/validation';

const ok = { fullName: 'Camille Martin', email: 'camille@example.com', phone: '', consent: true, cv: { name: 'cv.pdf', size: 120_000, type: 'application/pdf' } };

describe('application form validation', () => {
  it('accepts a complete application', () => {
    expect(validateApplication(ok)).toEqual({});
  });

  it('requires consent, a PDF CV, a name and a valid e-mail', () => {
    const errors = validateApplication({ ...ok, consent: false, cv: null, fullName: ' ', email: 'camille@' });
    expect(Object.keys(errors).sort()).toEqual(['consent', 'cv', 'email', 'fullName']);
  });

  it('rejects non-PDF and oversized files', () => {
    expect(validateApplication({ ...ok, cv: { name: 'cv.docx', size: 10, type: 'application/msword' } }).cv).toMatch(/PDF/);
    expect(validateApplication({ ...ok, cv: { ...ok.cv, size: MAX_CV_BYTES + 1 } }).cv).toMatch(/5 Mo/);
  });

  it('rejects markup in the name and malformed phone numbers', () => {
    expect(validateApplication({ ...ok, fullName: '<script>' }).fullName).toBeDefined();
    expect(validateApplication({ ...ok, phone: 'call me' }).phone).toBeDefined();
    expect(validateApplication({ ...ok, phone: '+33 6 12 34 56 78' }).phone).toBeUndefined();
  });
});

describe('publishedSince', () => {
  const now = Date.parse('2027-02-10T12:00:00Z');
  it('formats the age of an offer', () => {
    expect(publishedSince('2027-02-10T08:00:00Z', now)).toBe("Publiée aujourd'hui");
    expect(publishedSince('2027-02-09T08:00:00Z', now)).toBe('Publiée hier');
    expect(publishedSince('2027-02-01T08:00:00Z', now)).toBe('Publiée il y a 9 jours');
    expect(publishedSince(null, now)).toBe('');
  });
});
