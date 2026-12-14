import Link from 'next/link';

export default function NotFound() {
  return (
    <main className="container" style={{ padding: '80px 0', textAlign: 'center' }}>
      <h1 style={{ fontFamily: 'var(--serif)', fontWeight: 500 }}>Cette offre n’est plus disponible</h1>
      <p className="muted">Elle a peut-être été pourvue ou clôturée.</p>
      <Link className="btn" href="/#offres">Voir les offres ouvertes</Link>
    </main>
  );
}
