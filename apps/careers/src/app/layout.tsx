import type { Metadata } from 'next';
import Link from 'next/link';
import './globals.css';
import styles from './layout.module.css';

// Every page is rendered per request so Next.js can stamp its scripts with the CSP nonce.
export const dynamic = 'force-dynamic';

export const metadata: Metadata = {
  title: { default: 'Carrières — TalentPipe', template: '%s — Carrières TalentPipe' },
  description: 'Nos offres d’emploi, de stage et d’alternance à Toulouse et en télétravail.',
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="fr">
      <body>
        <header className={styles.header}>
          <div className={`container ${styles.bar}`}>
            <Link href="/" className={styles.brand}>
              <span className={styles.mark}>T</span> TalentPipe <span className="muted">Carrières</span>
            </Link>
            <nav>
              <Link href="/#offres">Offres</Link>
              <Link href="/suivi">Suivre ma candidature</Link>
            </nav>
          </div>
        </header>
        {children}
        <footer className={styles.footer}>
          <div className="container">
            <span>© TalentPipe — projet de démonstration, offres fictives.</span>
            <Link href="/confidentialite">Protection des données</Link>
          </div>
        </footer>
      </body>
    </html>
  );
}
