# TalentPipe — plateforme de recrutement en microservices

![CI](https://github.com/mohammed-mrabet/talentpipe/actions/workflows/ci.yml/badge.svg)

TalentPipe gère tout le parcours d'un recrutement, de la publication de l'offre jusqu'à l'embauche :
- le **site carrières** où les candidats postulent avec leur CV ;
- le **back-office** où recruteurs et managers font avancer les candidatures dans un pipeline ;
- des **notifications** en temps réel et par e-mail.

| Couche | Technologies |
|---|---|
| Cœur métier | **PHP 8.3, Symfony 7.4**, Doctrine ORM, Workflow, PostgreSQL 16 |
| Passerelle d'API et notifications | **NestJS 11** (TypeScript), TypeORM, Socket.IO, RabbitMQ |
| Back-office | **Vue 3**, Pinia, Vue Router, Vite |
| Site carrières | **Next.js 15** (App Router, rendu serveur), React 19 |
| Livraison | Docker, Docker Compose, **Jenkins** (pipeline as code), GitHub Actions, Trivy, gitleaks |

> Projet personnel de démonstration, réalisé en décembre 2026. Les offres et candidats sont fictifs. J'ai conçu et développé ce projet avec l'aide d'un assistant IA. J'ai relu, exécuté et testé chaque partie, et je peux en expliquer les choix (voir `docs/`).

| Back-office (Vue 3) | Site carrières (Next.js) |
|---|---|
| ![Pipeline](docs/screenshots/pipeline.png) | ![Carrières](docs/screenshots/carrieres.png) |
| ![Fiche candidature](docs/screenshots/candidature.png) | ![Offre et formulaire](docs/screenshots/offre.png) |

## Ce que le projet montre

**Pour les équipes RH et les managers**
- **Pipeline en glisser-déposer** : nouvelles, présélection, entretien, offre, embauché ou refusé.
- **Rôles distincts** : le recrutement mène le processus ; la décision d'offre et d'embauche appartient au **manager du poste**.
- **Planification d'entretiens** : refus automatique si l'intervieweur est déjà occupé, invitation envoyée par e-mail au candidat.
- **Tableau de bord** : entonnoir, taux d'embauche, délai moyen d'embauche, offres les plus demandées.
- **Historique complet** de chaque décision (qui, quand, pourquoi). Un motif est obligatoire pour refuser.
- **RGPD** : consentement, export et effacement des données d'un candidat, anonymisation automatique après 24 mois.

**Pour les équipes techniques**
- **Microservices** : chaque service a sa propre base, et ils communiquent par **événements** (RabbitMQ). Une **outbox transactionnelle** garantit qu'aucun événement n'est perdu.
- **Sécurité en profondeur** :
  - jetons **RS256** et clé publique partagée par **JWKS** ;
  - **rotation des refresh tokens avec détection de vol** ;
  - **Argon2id**, verrouillage de compte, limitation du débit ;
  - **CSP stricte avec nonce** ;
  - analyse des PDF entrants (contenu actif refusé) ;
  - réseau interne isolé.
  
  Le détail et la correspondance avec l'**OWASP Top 10** sont dans [docs/SECURITY.md](docs/SECURITY.md).
- **Qualité** : plus de 140 tests automatisés, **PHPStan niveau 8** sur le code applicatif, TypeScript strict. Un **scénario de bout en bout** tourne sur la pile complète.
- **CI/CD Jenkins** : stages en parallèle, recherche de secrets, audit des dépendances, scan des images, tests de bout en bout, publication.

## Démarrer

Prérequis : Docker et Docker Compose.

```bash
./scripts/generate-secrets.sh      # secrets aléatoires + paire de clés RS256 dans .env
docker compose up -d --build
docker compose exec core-api php bin/console app:demo:seed   # données de démonstration (fictives)
```

| Adresse | Contenu |
|---|---|
| http://localhost:3001 | Site carrières |
| http://localhost:8080 | Back-office (compte : `SEED_ADMIN_EMAIL` / `SEED_ADMIN_PASSWORD` dans `.env`) |
| http://localhost:8025 | E-mails envoyés (Mailpit) |
| http://localhost:15672 | Console RabbitMQ |

## Tests

| Partie | Commande | Contenu |
|---|---|---|
| Cœur Symfony | `cd services/core-api && php bin/phpunit` | 69 tests fonctionnels et unitaires, exécutés sur SQLite **et** PostgreSQL 16 |
| Passerelle | `cd services/gateway && npm test` | 31 tests de bout en bout du service (auth, jetons, relais, en-têtes) |
| Notifications | `cd services/notifications && npm test` | 30 tests (contrat des événements, politique de réessai, WebSocket réel) |
| Back-office | `cd apps/backoffice && npm test` | 8 tests (client d'API, règles du pipeline) |
| Site carrières | `cd apps/careers && npm test` | 5 tests (validation du formulaire) |
| Pile complète | `cd e2e && npm ci && npm run smoke` | 21 contrôles d'un parcours réel de recrutement |

## Organisation du dépôt

```
services/
  gateway/         NestJS — authentification, jetons, limitation du débit, relais
  notifications/   NestJS — consommateur RabbitMQ, WebSocket, e-mails
  core-api/        Symfony — domaine du recrutement, workflow, RGPD, outbox
apps/
  backoffice/      Vue 3 — outil des recruteurs et managers
  careers/         Next.js — site carrières public
e2e/               scénario de bout en bout sur la pile démarrée
jenkins/           Jenkins local configuré par du code
docs/              architecture, sécurité, contrat des événements
```

Pour aller plus loin : [Architecture et décisions](docs/ARCHITECTURE.md) · [Sécurité](docs/SECURITY.md) · [Événements](docs/EVENTS.md) · [Jenkins](jenkins/README.md)
