# TalentPipe — plateforme de recrutement en microservices

![CI](https://github.com/mohammed-mrabet/talentpipe/actions/workflows/ci.yml/badge.svg)

TalentPipe gère tout le parcours d'un recrutement, de l'offre publiée jusqu'à l'embauche :
- le **site carrières**, où les candidats postulent puis suivent leur candidature ;
- le **back-office**, où recruteurs et managers font avancer les candidatures dans un pipeline ;
- une **aide au tri des CV** par IA, explicable ;
- des **notifications** en temps réel et par e-mail.

| Couche | Technologies |
|---|---|
| Cœur métier | **PHP 8.3, Symfony 7.4**, Doctrine ORM, Workflow, PostgreSQL 16 |
| Passerelle d'API et notifications | **NestJS 11** (TypeScript), TypeORM, Socket.IO, RabbitMQ |
| Tri des CV (IA) | **Python 3.13, FastAPI**, pypdf, aio-pika |
| Back-office | **Vue 3**, Pinia, Vue Router, Vite |
| Site carrières | **Next.js 15** (rendu serveur), React 19 |
| Livraison et exploitation | Docker Compose, **Kubernetes** (Kustomize), **Jenkins**, GitHub Actions, **Prometheus, Grafana**, Trivy, gitleaks, SonarQube |
| Tests | PHPUnit, Jest, pytest, Vitest, **Playwright** (navigateur), axe (accessibilité) |

> Projet personnel de démonstration, réalisé en décembre 2026. Les offres et candidats sont fictifs. J'ai conçu et développé ce projet avec l'aide d'un assistant IA. J'ai relu, exécuté et testé chaque partie, et je peux en expliquer les choix (voir `docs/`).

| Pipeline trié par pertinence | Fiche candidature et score expliqué |
|---|---|
| ![Pipeline](docs/screenshots/pipeline.png) | ![Candidature](docs/screenshots/candidature.png) |
| **Calendrier des entretiens** | **Site carrières** |
| ![Entretiens](docs/screenshots/entretiens.png) | ![Carrières](docs/screenshots/carrieres.png) |

## Ce que le projet montre

**Pour les équipes RH et les managers**
- **Pipeline en glisser-déposer** : nouvelles, présélection, entretien, offre, embauché ou refusé. La décision d'offre et d'embauche revient au **manager du poste**.
- **Aide au tri des CV** : chaque candidature reçoit un score de pertinence, avec les compétences trouvées et celles qui manquent. On peut trier le pipeline par pertinence. Le score reste une aide : il ne décide jamais à la place du recruteur (RGPD art. 22).
- **Calendrier des entretiens** à la semaine. La planification refuse automatiquement un intervieweur déjà occupé, et le candidat reçoit son invitation par e-mail.
- **Suivi de candidature** pour le candidat, avec sa référence et son e-mail.
- **Tableau de bord** : entonnoir, taux d'embauche, délai moyen d'embauche.
- **Export Excel** des candidatures.
- **Historique complet** de chaque décision (qui, quand, pourquoi).
- **RGPD** : consentement, export et effacement des données d'un candidat, anonymisation automatique après 24 mois.

**Pour les équipes techniques**
- **5 microservices** dans 3 langages. Chacun a sa base ; ils communiquent par **événements** RabbitMQ, avec une **outbox transactionnelle** (aucun événement perdu).
- **Sécurité en profondeur**. Détail et correspondance OWASP Top 10 dans [docs/SECURITY.md](docs/SECURITY.md).
  - Jetons : **RS256** avec clé publique en **JWKS**, **rotation des refresh tokens avec détection de vol**, **comptes de service OAuth2**.
  - Mots de passe : **Argon2id**, verrouillage de compte.
  - Navigateur : **CSP stricte avec nonce**.
  - Fichiers : analyse des PDF entrants, export protégé contre l'injection de formules.
  - Réseau : segmenté par NetworkPolicies.
- **Kubernetes** : Kustomize, Pod Security `restricted`, NetworkPolicies, HPA, CronJob RGPD, secrets au moindre privilège. Le déploiement est **testé sur un vrai cluster kind dans la CI** ([docs/KUBERNETES.md](docs/KUBERNETES.md)).
- **Observabilité** : métriques Prometheus de chaque service, tableau de bord Grafana provisionné, alertes (outbox bloquée, force brute, vol de session).
- **Qualité** :
  - plus de 180 tests automatisés, plus des tests **Playwright** dans un vrai navigateur et un audit d'accessibilité **WCAG AA** ;
  - **PHPStan niveau 8**, TypeScript strict.
- **CI/CD** : pipeline **Jenkins** et GitHub Actions. Ils comprennent :
  - la recherche de secrets ;
  - les audits de dépendances ;
  - SonarQube ;
  - le scan des images ;
  - les tests de bout en bout sur Docker **et** sur Kubernetes ;
  - la publication des images.

## Démarrer

Prérequis : Docker et Docker Compose.

```bash
./scripts/generate-secrets.sh      # secrets aléatoires + paire de clés RS256 dans .env
docker compose up -d --build
docker compose exec core-api php bin/console app:demo:seed   # données de démonstration (fictives)
docker compose --profile observability up -d                 # facultatif : Prometheus + Grafana
```

| Adresse | Contenu |
|---|---|
| http://localhost:3001 | Site carrières |
| http://localhost:8080 | Back-office (compte : `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD` dans `.env`) |
| http://localhost:8025 | E-mails envoyés (Mailpit) |
| http://localhost:15672 | Console RabbitMQ |
| http://localhost:3003 | Grafana (profil `observability`) |

Pour Kubernetes, voir [docs/KUBERNETES.md](docs/KUBERNETES.md).

## Tests

| Partie | Commande | Contenu |
|---|---|---|
| Cœur Symfony | `cd services/core-api && php bin/phpunit` | 82 tests, exécutés sur SQLite **et** PostgreSQL 16 |
| Passerelle | `cd services/gateway && npm test` | 39 tests (auth, comptes de service, relais, en-têtes, métriques) |
| Notifications | `cd services/notifications && npm test` | 30 tests (contrat des événements, réessais, WebSocket réel) |
| Tri des CV | `cd services/matching && pytest` | 23 tests + évaluation de la qualité du tri (`python -m matching.benchmark`) |
| Back-office | `cd apps/backoffice && npm test` | 10 tests (client d'API, pipeline, calendrier) |
| Site carrières | `cd apps/careers && npm test` | 5 tests (validation du formulaire) |
| Pile complète | `cd e2e && npm ci && npm run smoke` | 22 contrôles d'un parcours réel, IA comprise |
| Navigateur | `cd e2e && npx playwright test` | 10 scénarios Playwright, dont un audit d'accessibilité |

## Organisation du dépôt

```
services/
  gateway/         NestJS — authentification, jetons, comptes de service, limitation du débit
  notifications/   NestJS — consommateur RabbitMQ, WebSocket, e-mails
  core-api/        Symfony — domaine du recrutement, workflow, RGPD, outbox
  matching/        Python — aide au tri des CV, explicable
apps/
  backoffice/      Vue 3 — outil des recruteurs et managers
  careers/         Next.js — site carrières public
deploy/k8s/        Kubernetes (Kustomize) : base + overlays ci / production
infra/             init PostgreSQL, Prometheus, Grafana
e2e/               scénario de bout en bout + tests navigateur Playwright
jenkins/           Jenkins (et SonarQube) configurés par du code
docs/              architecture, sécurité, IA, Kubernetes, événements
```

Pour aller plus loin : [Architecture](docs/ARCHITECTURE.md) · [Sécurité](docs/SECURITY.md) · [Tri des CV](docs/MATCHING.md) · [Kubernetes et observabilité](docs/KUBERNETES.md) · [Événements](docs/EVENTS.md) · [Jenkins](jenkins/README.md)
