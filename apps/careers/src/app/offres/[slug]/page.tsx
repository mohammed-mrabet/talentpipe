import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import ApplyForm from '@/components/ApplyForm';
import { CONTRACT_LABEL, getJob, MODE_LABEL, publishedSince } from '@/lib/jobs';
import styles from './job.module.css';

type Props = { params: Promise<{ slug: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const job = await getJob((await params).slug);
  return job ? { title: job.title, description: `${job.title} — ${job.location}` } : { title: 'Offre introuvable' };
}

export default async function JobPage({ params }: Props) {
  const job = await getJob((await params).slug);
  if (!job) notFound();

  return (
    <main className="container">
      <Link href="/#offres" className={styles.back}>← Toutes les offres</Link>
      <div className={styles.grid}>
        <article>
          <p className={styles.meta}>
            <span className="tag">{CONTRACT_LABEL[job.contractType]}</span>
            <span>{job.department}</span>·<span>{job.location}</span>·<span>{MODE_LABEL[job.workMode]}</span>
          </p>
          <h1 className={styles.title}>{job.title}</h1>
          <p className="muted">{publishedSince(job.publishedAt)}</p>
          {/* Plain text rendering: offer content is never injected as HTML. */}
          <h2>Le poste</h2>
          <p className={styles.text}>{job.description}</p>
          <h2>Profil recherché</h2>
          <p className={styles.text}>{job.requirements}</p>
        </article>
        <aside className={styles.apply} id="postuler">
          <h2>Postuler</h2>
          <p className="muted">Réponse sous 10 jours ouvrés.</p>
          <ApplyForm jobId={job.id} />
        </aside>
      </div>
    </main>
  );
}
