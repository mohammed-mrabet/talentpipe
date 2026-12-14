# Architecture

```mermaid
flowchart LR
  subgraph Public["Réseau public"]
    C["Site carrières<br/>Next.js 15"]
    B["Back-office<br/>Vue 3 + nginx"]
  end
  subgraph Edge["Services exposés"]
    G["API Gateway<br/>NestJS 11"]
    N["Notifications<br/>NestJS 11 + Socket.IO"]
  end
  subgraph Obs["Observabilité"]
    P["Prometheus + Grafana"]
  end
  subgraph Internal["Réseau interne (sans accès extérieur)"]
    S["Cœur métier<br/>Symfony 7.4"]
    R["Relais outbox<br/>Symfony console"]
    MQ[("RabbitMQ")]
    PG1[("PostgreSQL<br/>base gateway")]
    PG2[("PostgreSQL<br/>base core")]
    M["SMTP<br/>(Mailpit en local)"]
    AI["Tri des CV<br/>Python / FastAPI"]
  end

  C -- "SSR + /api/public" --> G
  B -- "/auth, /api" --> G
  B -- "WebSocket /ws" --> N
  G -- "JWT RS256 relayé" --> S
  G --- PG1
  S --- PG2
  R -- "lit l'outbox" --> PG2
  R -- "publie (confirmé)" --> MQ
  MQ -- "application.*, interview.*" --> N
  N --> M
  MQ -- "application.submitted" --> AI
  AI -- "jeton de service, lit offre + CV, écrit le score" --> S
  AI -. "client credentials" .-> G
  P -. "métriques (ports internes)" .-> G & S & N & AI
  S -. "clé publique (JWKS)" .-> G
  N -. "clé publique (JWKS)" .-> G
```

## Rôle de chaque service

| Service | Responsabilité | Données |
|---|---|---|
| **Gateway** (NestJS) | Point d'entrée unique : authentification, émission des jetons, limitation du débit, en-têtes de sécurité, relais des requêtes vers le cœur métier | comptes et refresh tokens |
| **Cœur métier** (Symfony) | Règles du recrutement : offres, candidatures, machine à états, droits par objet, entretiens, audit, RGPD, outbox | offres, candidats, candidatures, CV |
| **Notifications** (NestJS) | Consomme les événements, pousse le temps réel (WebSocket), envoie les e-mails | aucune (sans état) |
| **Back-office** (Vue 3) | Outil des recruteurs et managers : tableau de bord, pipeline en glisser-déposer, fiches candidats | — |
| **Site carrières** (Next.js) | Offres publiques en rendu serveur (référencement), formulaire de candidature, suivi de candidature | — |
| **Tri des CV** (Python / FastAPI) | Score de pertinence expliqué : compétences trouvées et manquantes. Aide à la décision, jamais une décision ([MATCHING.md](MATCHING.md)). | aucune (sans état) |

## Décisions et leurs raisons

**1. Une passerelle, mais pas de confiance aveugle.**
La passerelle authentifie et limite le débit. Le cœur métier **vérifie quand même** chaque jeton avec la clé publique, puis applique les droits par objet. Une faille ou un contournement de la passerelle ne donne donc pas accès aux données.

**2. RS256 + JWKS plutôt qu'un secret partagé.**
Avec HS256, chaque service qui vérifie un jeton pourrait aussi en fabriquer. Ici, seule la passerelle détient la clé privée. Les autres récupèrent la clé publique sur `/.well-known/jwks.json` : changer de clé ne demande aucun redéploiement.

**3. Une base de données par service.**
La passerelle et le cœur métier ont chacun leur base et leur rôle PostgreSQL. Aucun service ne lit les tables d'un autre ; ils échangent par API ou par événements.

**4. Outbox transactionnelle plutôt que « publier puis espérer ».**
Publier sur RabbitMQ juste après le `COMMIT` perd l'événement si le broker est indisponible à ce moment-là. Ici, l'événement est écrit dans la même transaction que la modification, puis relayé avec confirmation du broker. En PostgreSQL, la lecture utilise `FOR UPDATE SKIP LOCKED` : plusieurs relais peuvent tourner sans publier deux fois le même message.

**5. Machine à états côté serveur (Symfony Workflow).**
Le glisser-déposer du back-office n'est qu'une interface. Le serveur décide si la transition existe et si l'utilisateur a le droit de la faire. Chaque transition écrit une ligne d'audit et un événement.

**6. Verrouillage optimiste.**
Chaque candidature porte une version. Si deux recruteurs déplacent la même carte, le second reçoit `409 Conflict` au lieu d'écraser la décision du premier.

**7. Rendu serveur pour le site public, SPA pour le back-office.**
Le site carrières doit être référencé et rapide au premier affichage : Next.js avec un cache de 60 s. Le back-office est une application authentifiée, très interactive, que les moteurs de recherche n'ont pas à voir : Vue 3 et Vite.

**8. Les erreurs au format RFC 9457.**
Tous les services renvoient `application/problem+json`, avec les erreurs de chaque champ. Les interfaces affichent les messages sans les interpréter.

**9. Un service IA séparé, en Python.**
L'écosystème de traitement du texte et de l'IA est en Python. Isoler ce service permet de le faire évoluer (vers des *embeddings* ou un modèle plus fin) sans toucher au cœur métier, avec ses propres ressources et ses propres droits.

## Ce qui viendrait ensuite en production

- **Déploiement** : Kubernetes est déjà en place ([KUBERNETES.md](KUBERNETES.md)). Il resterait un stockage objet pour les CV et Redis pour les compteurs partagés, afin de passer le cœur métier à plusieurs réplicas.
- **Observabilité** : Prometheus et Grafana sont en place. Il resterait le traçage distribué avec OpenTelemetry.
- **Antivirus** : un service ClamAV appelé avant le stockage des CV.
- **Gestion des secrets** : un coffre (Vault ou le gestionnaire du cloud) à la place du fichier `.env`.
