import Link from 'next/link';
import { CONTRACT_LABEL, listJobs, MODE_LABEL, publishedSince } from '@/lib/jobs';
import styles from './page.module.css';

export default async function Home({ searchParams }: { searchParams: Promise<{ q?: string; contract?: string }> }) {
  const { q = '', contract = '' } = await searchParams;
  const { items, total } = await listJobs({ q, contract });

  return (
    <main>
      <section className={styles.hero}>
        <div className="container">
          <p className={styles.kicker}>Toulouse · hybride · télétravail</p>
          <h1 className={styles.title}>Construisons des logiciels dont on est fiers.</h1>
          <p className={styles.lead}>
            Développement, plateforme, data : rejoignez des équipes qui livrent souvent, testent sérieusement et prennent soin de leurs utilisateurs.
          </p>
        </div>
      </section>

      <section id="offres" className="container">
        <form className={styles.search} role="search">
          <label className="visually-hidden" htmlFor="q">Mot-clé</label>
          <input id="q" name="q" defaultValue={q} className="input" placeholder="Poste, technologie, équipe…" maxLength={100} />
          <label className="visually-hidden" htmlFor="contract">Type de contrat</label>
          <select id="contract" name="contract" defaultValue={contract} className="input">
            <option value="">Tous les contrats</option>
            {Object.entries(CONTRACT_LABEL).map(([k, l]) => (
              <option key={k} value={k}>{l}</option>
            ))}
          </select>
          <button className="btn" type="submit">Rechercher</button>
        </form>

        <p className="muted" aria-live="polite">
          {total} offre{total > 1 ? 's' : ''} {q || contract ? 'correspondant à votre recherche' : 'ouverte' + (total > 1 ? 's' : '')}
        </p>

        <ul className={styles.list}>
          {items.map((job) => (
            <li key={job.id}>
              <Link href={`/offres/${job.slug}`} className={styles.card}>
                <div>
                  <h2>{job.title}</h2>
                  <p className="muted">{job.department} · {job.location} · {MODE_LABEL[job.workMode]}</p>
                </div>
                <div className={styles.side}>
                  <span className="tag">{CONTRACT_LABEL[job.contractType]}</span>
                  <span className="muted small">{publishedSince(job.publishedAt)}</span>
                </div>
              </Link>
            </li>
          ))}
        </ul>
        {items.length === 0 && <p className={styles.empty}>Aucune offre ne correspond. Essayez un autre mot-clé.</p>}
      </section>
    </main>
  );
}
