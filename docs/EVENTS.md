# Contrat des événements

Le cœur métier (Symfony) publie ses événements sur l'échange RabbitMQ `talentpipe.events` (type *topic*, durable). La clé de routage est le type de l'événement.

Les événements passent par une **outbox transactionnelle** :
- ils sont écrits dans la table `outbox_message` dans la même transaction que la modification qui les cause ;
- le processus `app:outbox:relay` les publie ensuite, avec confirmation du broker (*publisher confirms*).

La livraison est **au moins une fois** (*at-least-once*). Les consommateurs dédupliquent donc sur `eventId`.

## Enveloppe

```json
{
  "eventId": "0193b6c2-6a1e-7c4e-9a51-3f0d0e8a5b21",
  "type": "application.stage_changed",
  "version": 1,
  "occurredAt": "2027-02-01T10:00:00+00:00",
  "payload": { "...": "..." }
}
```

## Champs communs du `payload`

| Champ | Type | Note |
|---|---|---|
| `applicationId` | UUID | |
| `jobId` | UUID | |
| `jobTitle` | string (≤ 200) | |
| `candidateName` | string (≤ 120) | |
| `candidateEmail` | e-mail | sert uniquement à l'envoi des e-mails : jamais transmis au navigateur |
| `hiringManagerId` | string ou `null` | cible la notification temps réel du manager |

## Types

| Type | Champs en plus | Effet côté notifications |
|---|---|---|
| `application.submitted` | — | notification temps réel aux recruteurs et au manager + accusé de réception au candidat ; **service IA** : calcul du score de pertinence (file `matching.events`) |
| `application.stage_changed` | `from`, `to` (étapes), `changedBy` | notification temps réel ; e-mail au candidat si `to = rejected` |
| `interview.scheduled` | `interviewId`, `scheduledAt` (ISO 8601), `durationMinutes` (1–480), `location` | notification + invitation au candidat (heure de Paris) |

Étapes : `applied`, `screening`, `interview`, `offer`, `hired`, `rejected`.

## Règles du consommateur (`services/notifications`)

- Un message invalide (JSON cassé, type inconnu, champ manquant ou hors bornes) part **directement** en file morte `notifications.events.dlq`. Le réessayer ne servirait à rien.
- Un échec temporaire (SMTP indisponible…) est réessayé jusqu'à 5 fois, avec un délai croissant entre deux essais. Il part ensuite en file morte.
- Un événement déjà traité est ignoré. Un événement en échec n'est pas marqué comme traité, il sera donc bien retenté.
- `prefetch` de 10 : au plus 10 messages en cours de traitement à la fois (contre-pression).

Une modification du contrat est couverte des deux côtés :
- `tests/Functional/OutboxRelayTest.php` vérifie la liste exacte des champs émis ;
- `test/events.spec.ts` vérifie ce que le consommateur accepte.
