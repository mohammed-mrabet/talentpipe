# Jenkins local pour TalentPipe

Jenkins tourne dans Docker. Il est entièrement configuré par du code (*Configuration as Code*) : aucun clic dans l'assistant d'installation.

```bash
export JENKINS_ADMIN_PASSWORD='un-mot-de-passe-solide'
export DOCKER_GID=$(getent group docker | cut -d: -f3)   # Linux ; sur macOS laisser vide
docker compose -f jenkins/docker-compose.yml up -d --build
```

Ouvrir ensuite http://localhost:8081 et se connecter avec l'utilisateur `admin`. Le job **talentpipe** existe déjà : cliquer sur *Build Now*.

## Ce que fait le pipeline (`Jenkinsfile`)

| Étape | Contenu | Échoue si… |
|---|---|---|
| Secrets scan | gitleaks sur tout le dépôt | une clé, un mot de passe ou un jeton a été commité |
| Build & test (en parallèle) | NestJS ×2 : compilation stricte, Jest + couverture, `npm audit` · Symfony : PHPUnit, PHPStan niveau 8, `composer audit` · Vue.js / Next.js : tests + build | un test, l'analyse statique ou une dépendance vulnérable (gravité haute) |
| Docker images | `docker compose build` | une image ne se construit pas |
| Image scan | Trivy sur chaque image | une vulnérabilité CRITIQUE corrigeable |
| End-to-end | toute la pile démarre (PostgreSQL, RabbitMQ, services) puis le scénario `e2e/smoke.mjs` | un seul des contrôles du parcours de recrutement échoue |
| Publish (branche `main`) | push des images taguées avec le commit | — |

Les rapports JUnit des tests apparaissent dans l'onglet *Tests* de chaque build. Les logs de la pile sont archivés avec le build (`compose.log`).

## Pour un registre d'images

Créer dans Jenkins un identifiant de type *Username with password* nommé `docker-registry`. Définir aussi la variable d'environnement `DOCKER_REGISTRY` (par exemple `ghcr.io/mohammed-mrabet`).
