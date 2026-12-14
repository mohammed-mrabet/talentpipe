import type { Metadata } from 'next';
import StatusLookup from '@/components/StatusLookup';

export const metadata: Metadata = { title: 'Suivre ma candidature' };

export default function TrackPage() {
  return (
    <main className="container" style={{ maxWidth: 560, paddingTop: 48 }}>
      <h1 style={{ fontFamily: 'var(--serif)', fontWeight: 500, fontSize: 40, margin: 0 }}>Suivre ma candidature</h1>
      <p className="muted">Indiquez la référence reçue par e-mail et l’adresse utilisée pour postuler.</p>
      <StatusLookup />
    </main>
  );
}
