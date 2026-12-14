'use client';

import { useState } from 'react';
import styles from './ApplyForm.module.css';

type Result = { reference: string; jobTitle: string; submittedAt: string; status: 'received' | 'in_review' | 'interview' | 'closed'; label: string };
const STEPS: Result['status'][] = ['received', 'in_review', 'interview', 'closed'];
const STEP_LABEL = { received: 'Reçue', in_review: 'En étude', interview: 'Entretien', closed: 'Terminé' };

export default function StatusLookup() {
  const [result, setResult] = useState<Result | null>(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    setBusy(true);
    setError('');
    setResult(null);
    try {
      const res = await fetch('/api/public/applications/status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ reference: data.get('reference'), email: data.get('email') }),
      });
      if (res.ok) setResult(await res.json());
      else if (res.status === 429) setError('Trop de tentatives. Réessayez dans une heure.');
      else setError('Aucune candidature ne correspond à cette référence et à cette adresse.');
    } catch {
      setError('Connexion impossible. Vérifiez votre réseau.');
    } finally {
      setBusy(false);
    }
  }

  const current = result ? STEPS.indexOf(result.status) : -1;

  return (
    <>
      <form className={styles.form} onSubmit={onSubmit} style={{ marginTop: 24 }}>
        <div className={styles.field}>
          <label htmlFor="reference">Référence</label>
          <input id="reference" name="reference" className="input" required maxLength={10} placeholder="Ex. 3F9A1C27B0" autoComplete="off" style={{ textTransform: 'uppercase' }} />
        </div>
        <div className={styles.field}>
          <label htmlFor="email">E-mail</label>
          <input id="email" name="email" type="email" className="input" required maxLength={254} autoComplete="email" />
        </div>
        {error && <p className={styles.alert} role="alert">{error}</p>}
        <button className="btn" type="submit" disabled={busy}>{busy ? 'Recherche…' : 'Voir où en est ma candidature'}</button>
      </form>

      {result && (
        <section className={styles.done} style={{ marginTop: 24 }} aria-live="polite">
          <strong>{result.jobTitle}</strong>
          <p>
            Statut : <strong>{result.label}</strong>
          </p>
          <ol style={{ display: 'flex', gap: 8, listStyle: 'none', padding: 0, margin: '12px 0 0', flexWrap: 'wrap' }}>
            {STEPS.map((s, i) => (
              <li key={s} className="tag" style={i <= current ? { background: 'var(--accent)', color: '#fff' } : undefined} aria-current={i === current ? 'step' : undefined}>
                {STEP_LABEL[s]}
              </li>
            ))}
          </ol>
        </section>
      )}
    </>
  );
}
