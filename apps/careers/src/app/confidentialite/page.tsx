import type { Metadata } from 'next';

export const metadata: Metadata = { title: 'Protection des données' };

export default function Privacy() {
  return (
    <main className="container" style={{ maxWidth: 760, paddingTop: 40 }}>
      <h1 style={{ fontFamily: 'var(--serif)', fontWeight: 500, fontSize: 40 }}>Protection de vos données</h1>
      <p>Les informations de votre candidature (identité, coordonnées, CV, message) servent uniquement à étudier votre candidature et à vous répondre. Base légale : votre consentement (RGPD, art. 6-1-a).</p>
      <h2>Qui y a accès ?</h2>
      <p>Les personnes de l’équipe recrutement et le manager du poste concerné, et seulement elles.</p>
      <h2>Aide au tri des candidatures</h2>
      <p>Un outil compare les compétences citées dans votre CV à celles demandées dans l’offre et propose un indice de pertinence à l’équipe recrutement. Il n’utilise ni votre nom, ni vos coordonnées. Cet indice est une aide à la lecture : aucune candidature n’est retenue ou refusée automatiquement, chaque décision est prise par une personne (RGPD, art. 22).</p>
      <h2>Combien de temps ?</h2>
      <p>Si votre candidature n’est pas retenue, vos données sont anonymisées automatiquement au plus tard 2 ans après la fin du processus, conformément aux recommandations de la CNIL. Votre CV est alors supprimé.</p>
      <h2>Vos droits</h2>
      <p>Vous pouvez demander l’accès à vos données, leur export, leur rectification ou leur suppression à tout moment (RGPD, art. 15 à 20) en écrivant au délégué à la protection des données.</p>
      <p className="muted">Projet de démonstration : cette page illustre les informations à fournir aux candidats.</p>
    </main>
  );
}
