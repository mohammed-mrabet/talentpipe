# Kubernetes et observabilité

## Déployer

Les manifests sont écrits avec **Kustomize** et n'ont besoin d'aucun outil en plus de `kubectl`.

```bash
./scripts/generate-secrets.sh                 # secrets aléatoires + clé RS256 dans .env
docker compose build                          # images talentpipe-*:latest
kind create cluster --name talentpipe         # ou tout autre cluster
for i in gateway core-api matching notifications backoffice careers; do kind load docker-image talentpipe-$i:latest --name talentpipe; done
./deploy/k8s/make-secrets.sh                  # .env -> Secret Kubernetes (fichier ignoré par Git)
kubectl apply -k deploy/k8s/overlays/ci
kubectl -n talentpipe port-forward svc/backoffice 8080:8080
```

La CI GitHub (job `kubernetes`) exécute exactement ces étapes à chaque push. Elle lance ensuite le scénario de bout en bout sur le cluster et vérifie que les NetworkPolicies bloquent bien les accès interdits.

## Organisation

```
deploy/k8s/
  base/                  tout ce qui est commun
  overlays/ci/           cluster local ou CI : images chargées dans le cluster, Secret généré depuis .env
  overlays/production/   images d'un registre, versions figées, Ingress TLS, sans PostgreSQL/RabbitMQ internes
```

## Ce que montrent les manifests

| Pratique | Où |
|---|---|
| **Pod Security Admission `restricted`** sur tout le namespace : non-root, `seccomp`, aucune capacité Linux, pas d'élévation de privilèges | `namespace.yaml`, `securityContext` de chaque pod |
| **Système de fichiers en lecture seule** pour la passerelle, les notifications, le service IA et le back-office (`/tmp` en `emptyDir`) | `gateway.yaml`… |
| **Secrets au moindre privilège** : chaque pod ne reçoit que les clés dont il a besoin. Seule la passerelle voit la clé privée des jetons. | `env` de chaque Deployment |
| **NetworkPolicies** : tout est refusé par défaut, puis chaque flux est autorisé un par un. Le site public ne peut pas joindre PostgreSQL ; seuls trois services peuvent joindre RabbitMQ. | `network-policies.yaml` |
| **Sondes** de disponibilité (*readiness*) et de vie (*liveness*), **requêtes et limites** de CPU et de mémoire | chaque Deployment |
| **Mise à l'échelle automatique** de la passerelle sur le CPU (2 à 6 réplicas) et **PodDisruptionBudget** | `gateway.yaml` |
| **CronJob RGPD** : anonymisation quotidienne après 24 mois | `gdpr-purge.yaml` |
| **Pas d'accès à l'API Kubernetes** pour les pods (`automountServiceAccountToken: false`) | chaque pod |

## Limites assumées (et ce qu'il faudrait en production)

- **Cœur métier à 1 réplica** : les CV sont sur un volume `ReadWriteOnce`. Pour passer à plusieurs réplicas, il faut un stockage objet compatible S3 et un cache partagé (Redis) pour les limites de débit de Symfony, aujourd'hui stockées dans le système de fichiers.
- **Notifications à 1 réplica** : les « salles » WebSocket vivent en mémoire. Pour plusieurs réplicas, il faut l'adaptateur Redis de Socket.IO.
- **Limites de débit de la passerelle** : elles sont comptées par pod. Avec 2 réplicas ou plus, la limite réelle est multipliée par le nombre de pods. En production, il faudrait un stockage partagé pour ces compteurs (Redis).
- **Politiques réseau sur le trafic entrant seulement** : un filtrage du trafic sortant compléterait la défense.
- **PostgreSQL et RabbitMQ intégrés** : ils servent au développement et à la CI. En production, on utiliserait des services managés, et l'overlay `production` supprime ces StatefulSets.

## Observabilité

```bash
docker compose --profile observability up -d
# Prometheus : http://localhost:9090   Grafana : http://localhost:3003 (admin / GRAFANA_PASSWORD dans .env)
```

Chaque service expose ses métriques sur un **port interne** que ni nginx ni l'Ingress ne relaient : 9464 pour les services NestJS, `/metrics` pour Symfony et pour le service IA.

| Métrique | Ce qu'elle dit |
|---|---|
| `http_requests_total`, `http_request_duration_seconds` | trafic, erreurs et latence de la passerelle. Les étiquettes de route sont bornées : jamais d'identifiant dans un label. |
| `auth_logins_total{outcome}`, `auth_refresh_token_reuse_total` | tentatives de force brute, vols de session détectés |
| `talentpipe_outbox_pending`, `talentpipe_outbox_lag_seconds` | les événements atteignent-ils RabbitMQ ? |
| `talentpipe_applications{stage}` | l'entonnoir de recrutement, en continu |
| `notifications_events_total`, `notifications_emails_total`, `notifications_websocket_connections` | la chaîne de notification |
| `matching_events_total`, `matching_score`, `matching_duration_seconds` | le service de tri des CV |

Le tableau de bord Grafana **« TalentPipe — vue d'ensemble »** est provisionné automatiquement, avec 11 panneaux. Des **alertes** Prometheus sont fournies dans `infra/observability/alerts.yml` :
- outbox bloquée ;
- taux d'erreurs 5xx ;
- rejeu de refresh token ;
- force brute sur la connexion ;
- échecs du service IA.

Pour suivre une requête d'un service à l'autre, on utilise l'identifiant `X-Request-Id`, propagé par tous les services. L'étape suivante serait le traçage distribué avec OpenTelemetry.
