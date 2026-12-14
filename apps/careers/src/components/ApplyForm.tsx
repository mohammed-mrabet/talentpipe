'use client';

import Link from 'next/link';
import { useState } from 'react';
import { validateApplication } from '@/lib/validation';
import styles from './ApplyForm.module.css';

type State = { kind: 'idle' } | { kind: 'sending' } | { kind: 'done'; reference: string } | { kind: 'error'; message: string };

export default function ApplyForm({ jobId }: { jobId: string }) {
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [state, setState] = useState<State>({ kind: 'idle' });

  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const data = new FormData(form);
    const cv = data.get('cv');
    const found = validateApplication({
      fullName: String(data.get('fullName') ?? ''),
      email: String(data.get('email') ?? ''),
      phone: String(data.get('phone') ?? ''),
      consent: data.get('consent') === '1',
      cv: cv instanceof File && cv.size > 0 ? { name: cv.name, size: cv.size, type: cv.type } : null,
    });
    setErrors(found);
    if (Object.keys(found).length) return;

    setState({ kind: 'sending' });
    try {
      // Same origin: /api/public is rewritten to the gateway by Next.js.
      const res = await fetch(`/api/public/jobs/${jobId}/applications`, { method: 'POST', body: data });
      const body = await res.json().catch(() => ({}));
      if (res.status === 201) return setState({ kind: 'done', reference: body.reference });
      if (res.status === 422 && body.errors) {
        setErrors(Object.fromEntries(Object.entries(body.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]])));
        return setState({ kind: 'idle' });
      }
      const message =
        res.status === 409 ? 'Vous avez déjà postulé à cette offre.'
        : res.status === 429 ? 'Trop de candidatures envoyées. Réessayez plus tard.'
        : 'L’envoi a échoué. Réessayez dans quelques instants.';
      setState({ kind: 'error', message });
    } catch {
      setState({ kind: 'error', message: 'Connexion impossible. Vérifiez votre réseau.' });
    }
  }

  if (state.kind === 'done') {
    return (
      <div className={styles.done} role="status">
        <strong>Merci, votre candidature est bien envoyée.</strong>
        <p>Vous allez recevoir un e-mail de confirmation. Votre référence : <code>{state.reference}</code></p>
        <p>
          Gardez-la : elle permet de <Link href="/suivi">suivre votre candidature</Link>.
        </p>
      </div>
    );
  }

  const err = (k: string) => errors[k] && <span className={styles.error} id={`${k}-error`}>{errors[k]}</span>;

  return (
    <form className={styles.form} onSubmit={onSubmit} noValidate>
      <div className={styles.field}>
        <label htmlFor="fullName">Nom complet</label>
        <input id="fullName" name="fullName" className="input" autoComplete="name" maxLength={120} aria-invalid={!!errors.fullName} aria-describedby="fullName-error" />
        {err('fullName')}
      </div>
      <div className={styles.field}>
        <label htmlFor="email">E-mail</label>
        <input id="email" name="email" type="email" className="input" autoComplete="email" maxLength={254} aria-invalid={!!errors.email} aria-describedby="email-error" />
        {err('email')}
      </div>
      <div className={styles.field}>
        <label htmlFor="phone">Téléphone <span className="muted">(facultatif)</span></label>
        <input id="phone" name="phone" type="tel" className="input" autoComplete="tel" maxLength={30} />
        {err('phone')}
      </div>
      <div className={styles.field}>
        <label htmlFor="cv">CV (PDF, 5 Mo max.)</label>
        <input id="cv" name="cv" type="file" accept="application/pdf,.pdf" className={styles.file} aria-invalid={!!errors.cv} aria-describedby="cv-error" />
        {err('cv')}
      </div>
      <div className={styles.field}>
        <label htmlFor="coverLetter">Un mot pour nous <span className="muted">(facultatif)</span></label>
        <textarea id="coverLetter" name="coverLetter" className="input" rows={4} maxLength={5000} />
      </div>
      {/* Honeypot: invisible to people, filled by bots. */}
      <div aria-hidden="true" className={styles.hp}>
        <label htmlFor="website">Site web</label>
        <input id="website" name="website" tabIndex={-1} autoComplete="off" />
      </div>
      <label className={styles.consent}>
        <input type="checkbox" name="consent" value="1" aria-invalid={!!errors.consent} />
        <span>
          J’accepte que mes données soient utilisées pour traiter ma candidature et conservées 2 ans au plus. <Link href="/confidentialite">En savoir plus</Link>
        </span>
      </label>
      {err('consent')}
      {state.kind === 'error' && <p className={styles.alert} role="alert">{state.message}</p>}
      <button className="btn" type="submit" disabled={state.kind === 'sending'}>
        {state.kind === 'sending' ? 'Envoi…' : 'Envoyer ma candidature'}
      </button>
    </form>
  );
}
