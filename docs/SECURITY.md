# Sécurité

TalentPipe traite des **données personnelles de candidats** (identité, coordonnées, CV). Le modèle de menace en découle :
- comptes du back-office volés ;
- fuite de CV ;
- fichiers piégés envoyés par le formulaire public ;
- accès d'un manager aux candidats d'une autre équipe ;
- inondation du formulaire public.

## Défense en profondeur

```
Internet ──► nginx / Next.js ──► Gateway NestJS ──► Core API Symfony ──► PostgreSQL
              (CSP, en-têtes)     (authentifie,       (vérifie à nouveau    (un rôle et une base
                                   limite le débit)    le jeton, droits     par service)
                                                       par objet)
```

Aucune couche ne fait confiance à la précédente : le cœur métier vérifie lui-même chaque jeton (signature, algorithme, émetteur, audience, expiration). Dans Docker Compose, il est sur un réseau `internal` sans accès depuis l'extérieur.

## Correspondance avec l'OWASP Top 10 (2021)

| Risque | Mesures dans TalentPipe | Preuve |
|---|---|---|
| **A01 Contrôle d'accès défaillant** | Refus par défaut (garde globale). Rôles ADMIN, RECRUITER, HIRING_MANAGER. Droits **par objet** (*voter*) : un manager ne voit que ses offres. Réponse 404 plutôt que 403, pour ne pas révéler l'existence d'une ressource. **Séparation des tâches** : seul le manager du poste fait l'offre et embauche. | `RecruitmentWorkflowTest`, `JobManagementTest`, `DomainRulesTest` |
| **A02 Défaillances cryptographiques** | Mots de passe hachés en **Argon2id** (paramètres recommandés par l'OWASP). Jetons signés en **RS256** : seule la passerelle détient la clé privée, les autres services n'ont que la clé publique (JWKS). Refresh tokens aléatoires de 256 bits, stockés **hachés** (SHA-256). | `auth.e2e-spec.ts` |
| **A03 Injection** | Uniquement des requêtes paramétrées (Doctrine, TypeORM). Jokers `%` et `_` échappés dans les recherches. Échappement HTML dans les e-mails. Sujets d'e-mail sans retour à la ligne (pas d'injection d'en-têtes). Identifiants de requête filtrés (pas d'injection dans les logs). | `PublicJobBoardTest`, `processor.spec.ts`, `proxy.e2e-spec.ts` |
| **A04 Conception non sécurisée** | Machine à états du recrutement côté serveur. Verrouillage optimiste (pas d'écrasement silencieux entre deux recruteurs). Outbox transactionnelle (aucun événement perdu). Durée de vie des jetons d'accès limitée par configuration. | `RecruitmentWorkflowTest`, `OutboxRelayTest`, `config.spec.ts` |
| **A05 Mauvaise configuration** (accessibilité vérifiée à part : WCAG 2 AA sans violation grave, testé avec axe) | En production, le démarrage échoue si un secret manque ou si le CORS est trop large. Pas d'en-tête `X-Powered-By`. CSP stricte : `default-src 'none'` sur les API, *nonce* par requête sur Next.js. Pas de cache sur les données personnelles. Conteneurs non root, `read_only`, `cap_drop: ALL`. | `config.spec.ts`, `AuthenticationTest` |
| **A06 Composants vulnérables** | `npm audit` et `composer audit` dans la CI. Trivy sur chaque image Docker (échec sur vulnérabilité CRITIQUE). Dependabot conseillé. | `Jenkinsfile` |
| **A07 Authentification défaillante** | Limitation du débit sur la connexion (5 essais par minute). **Verrouillage du compte** après des échecs répétés. Même message et même durée de réponse pour un e-mail inconnu et pour un mauvais mot de passe (pas d'énumération des comptes). Politique de mot de passe NIST (12 caractères minimum, mots de passe courants refusés). **Rotation des refresh tokens avec détection de réutilisation** : un jeton volé et rejoué révoque toute la session. Refresh token en cookie `HttpOnly`, `SameSite=Strict`, avec en-tête anti-CSRF. Jeton d'accès gardé en mémoire, jamais dans `localStorage`. | `auth.e2e-spec.ts`, `client.spec.ts` |
| **A08 Intégrité des données et du logiciel** | Jetons `alg: none` et attaques HS256/RS256 (confusion d'algorithme) refusés. Empreinte SHA-256 de chaque CV conservée. Images taguées par commit. | `AuthenticationTest` |
| **A09 Journalisation et surveillance** | Identifiant de requête propagé entre services. Journal d'audit en ajout seul pour chaque décision de recrutement (qui, quand, pourquoi). Secrets masqués dans les logs. Réutilisation d'un refresh token signalée. | `RecruitmentWorkflowTest` |
| **A10 SSRF** | La passerelle ne relaie que vers une seule adresse interne fixée par la configuration, jamais vers une URL fournie par le client. | `proxy.service.ts` |

## Comptes de service et service IA

- Le service IA s'authentifie avec le flux OAuth2 *client credentials* :
  - le secret fait au moins 32 caractères, et la passerelle n'en garde que l'empreinte SHA-256 ;
  - la comparaison se fait en temps constant ;
  - le jeton dure 5 minutes, avec le seul rôle `SERVICE_MATCHING`.
- Un jeton de service n'ouvre aucune session humaine (`/auth/me` répond 403). Un jeton humain ne donne pas accès aux routes machine `/api/internal/*`, que la passerelle ne relaie de toute façon jamais.
- Le service ne reçoit ni le nom ni les coordonnées du candidat. Son résultat est une annotation : aucune décision automatique (RGPD, art. 22).

## Export des données

L'export CSV est réservé au recrutement. Il est protégé contre l'**injection de formules** (OWASP « CSV Injection ») : une cellule qui commence par `=`, `+`, `-`, `@`, une tabulation ou un retour chariot est neutralisée. Chaque export laisse une trace (qui, combien de lignes).

## Infrastructure

- **Docker** : conteneurs non root, `read_only`, `cap_drop: ALL` et `no-new-privileges`. Le cœur métier, le service IA et les bases de données sont sur un réseau interne, injoignable depuis l'extérieur.
- **Kubernetes** : Pod Security Admission `restricted`, NetworkPolicies avec refus par défaut, secrets au moindre privilège (seule la passerelle reçoit la clé privée des jetons), pas d'accès à l'API Kubernetes depuis les pods. Détails dans [KUBERNETES.md](KUBERNETES.md).
- **Métriques** : elles sont exposées sur des ports internes, jamais par l'entrée publique. Des alertes sont prévues pour la force brute et le rejeu de jetons.

## Formulaire public et fichiers

- **Fichiers** : seuls les PDF sont acceptés, vérifiés sur leur contenu (signature `%PDF-`, type détecté, fin de fichier). Les PDF contenant du contenu actif sont **refusés** : `/JavaScript`, `/Launch`, `/OpenAction`, fichiers embarqués, y compris les noms encodés en hexadécimal (`/J#61vaScript`). La taille est limitée à 5 Mo, et la passerelle coupe les requêtes au-delà de 6 Mo avant même qu'elles atteignent le cœur métier.
- **Stockage** : les CV sont rangés **hors de la racine web**, sous un nom aléatoire, avec les droits `0600`. Ils sont téléchargés uniquement en pièce jointe (`Content-Disposition: attachment`, `nosniff`).
- **Suivi de candidature** : il faut à la fois la référence et l'e-mail. La réponse est identique si l'un des deux est faux, le nombre d'essais est limité (20 par heure et par adresse IP), et le candidat ne voit que des libellés à son intention : jamais le motif d'un refus.
- **Anti-abus** : limites de 10 candidatures par heure et par adresse IP, et de 3 par jour et par adresse e-mail. Un pot de miel (*honeypot*) piège les robots. Une seule candidature par offre et par personne.
- **Limite connue** : un marqueur caché dans un flux PDF compressé n'est pas détecté. En production, il faut ajouter un antivirus (ClamAV) en complément de ce filtre.

## RGPD

| Exigence | Mise en œuvre |
|---|---|
| Consentement (art. 6 et 7) | Case obligatoire ; la date du consentement est conservée comme preuve |
| Minimisation | Les listes n'affichent pas les coordonnées, seule la fiche détaillée les montre. L'e-mail du candidat ne part jamais dans le canal temps réel. |
| Droit d'accès et portabilité (art. 15 et 20) | `GET /api/candidates/{id}/export` (administrateur) |
| Droit à l'effacement (art. 17) | `DELETE /api/candidates/{id}` : anonymisation et suppression du CV ; les statistiques anonymes sont conservées |
| Limitation de la conservation (art. 5) | `app:gdpr:purge` (tâche quotidienne) : anonymisation 24 mois après la clôture, durée recommandée par la CNIL |

## Signaler une faille

Ce dépôt est un projet de démonstration. Pour une vraie faille, merci d'ouvrir une *security advisory* privée sur GitHub plutôt qu'une issue publique.
