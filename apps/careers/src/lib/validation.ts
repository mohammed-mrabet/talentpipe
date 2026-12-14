export const MAX_CV_BYTES = 5 * 1024 * 1024;

export interface ApplicationFields {
  fullName: string;
  email: string;
  phone: string;
  consent: boolean;
  cv: { name: string; size: number; type: string } | null;
}

/**
 * Client-side checks, for a quick answer to the candidate. The server checks
 * everything again (and more: real PDF content, active content, rate limits).
 */
export function validateApplication(f: ApplicationFields): Record<string, string> {
  const errors: Record<string, string> = {};
  if (f.fullName.trim().length < 2) errors.fullName = 'Indiquez votre nom complet.';
  else if (/[<>{}\\]/.test(f.fullName)) errors.fullName = 'Le nom contient des caractères non autorisés.';
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(f.email.trim())) errors.email = 'Adresse e-mail invalide.';
  if (f.phone.trim() && !/^\+?[0-9 .\-()]{6,30}$/.test(f.phone.trim())) errors.phone = 'Numéro de téléphone invalide.';
  if (!f.cv) errors.cv = 'Ajoutez votre CV au format PDF.';
  else if (f.cv.type !== 'application/pdf' && !f.cv.name.toLowerCase().endsWith('.pdf')) errors.cv = 'Le CV doit être un fichier PDF.';
  else if (f.cv.size > MAX_CV_BYTES) errors.cv = 'Le CV ne doit pas dépasser 5 Mo.';
  if (!f.consent) errors.consent = 'Votre accord est nécessaire pour traiter la candidature.';
  return errors;
}
