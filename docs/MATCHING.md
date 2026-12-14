# Aide au tri des CV (service `matching`)

## Ce que fait le service

À chaque nouvelle candidature, le service :
1. reçoit l'événement `application.submitted` (RabbitMQ) ;
2. lit **l'offre et le CV**, et seulement eux. Il ne reçoit ni le nom, ni l'e-mail, ni le téléphone. Il s'authentifie avec un compte de service (OAuth2 *client credentials*, jeton de 5 minutes, rôle `SERVICE_MATCHING`) ;
3. calcule un **indice de pertinence de 0 à 100**, avec son explication : compétences trouvées, compétences manquantes, résumé ;
4. enregistre le résultat dans le cœur métier. Le recruteur le voit sur la carte du pipeline et peut trier les cartes par pertinence.

## Méthode (volontairement explicable)

```
indice = 75 % × couverture des compétences + 25 % × similarité du vocabulaire
```

- **Couverture des compétences** : une taxonomie lisible d'environ 65 compétences, avec leurs synonymes (`k8s` → Kubernetes, `intégration continue` → CI/CD…). La recherche se fait sur des mots entiers : « Java » n'est pas trouvé dans « JavaScript ». Une compétence exigée dans le profil recherché compte double par rapport à une compétence seulement citée dans la description.
- **Similarité du vocabulaire** : similarité cosinus entre les fréquences de termes de l'offre et du CV, mots vides retirés. Elle récompense un CV qui parle la langue de l'offre au-delà de la taxonomie.

J'ai préféré cette méthode à un modèle de langage ou à des *embeddings*. Chaque point de l'indice s'explique au recruteur, le résultat est reproductible, et aucun CV ne quitte l'infrastructure.

## Évaluation

`python -m matching.benchmark` lance l'évaluation sur un jeu **fictif et étiqueté** de 4 offres et 12 CV. Le tableau donne, pour chaque offre :
- l'**AUC** : la part des paires (CV pertinent, CV non pertinent) où le CV pertinent obtient le meilleur indice ;
- la **précision@k**.

| Offre | AUC | Précision@k | Pire pertinent | Meilleur non pertinent |
|---|---|---|---|---|
| Symfony | 1,00 | 1,00 | 59 | 18 |
| Front-end Vue.js | 1,00 | 1,00 | 60 | 11 |
| DevOps | 1,00 | 1,00 | 50 | 30 |
| Data / IA | 1,00 | 1,00 | 56 | 19 |

**À lire avec prudence** : 12 CV courts, que j'ai écrits moi-même en connaissant la taxonomie. Ce résultat montre que la méthode fonctionne sur des cas nets, pas qu'elle est fiable en conditions réelles. Il faudrait un jeu de CV réels, anonymisés et étiquetés par des recruteurs.

**Équité** : un test vérifie que changer le nom du candidat (Camille Martin, Mohamed Benali, Nguyen Thi Lan, Jean-Pierre Dupont) ne change pas l'indice. Une limite reste : les mots du nom entrent dans le calcul de la similarité du vocabulaire. Leur effet est assez faible pour disparaître une fois l'indice arrondi.

## Garde-fous

- **Pas de décision automatique (RGPD, art. 22)** : l'indice annote la candidature sans jamais la déplacer. Il ne modifie pas non plus la version de la candidature : un recruteur qui a la fiche ouverte ne reçoit pas de faux conflit. Le back-office le présente comme une aide à la lecture, et la page de confidentialité informe le candidat.
- **Moindre accès** : le compte de service ne peut ni parcourir les candidatures ni voir les coordonnées. Les routes `/api/internal/*` sont réservées au réseau interne : la passerelle refuse de les relayer.
- **Robustesse** : un CV scanné, chiffré ou illisible n'empêche pas le traitement, il n'obtient simplement pas d'indice. Un message invalide part en file morte. Une erreur réseau est réessayée jusqu'à 5 fois, avec un délai croissant entre deux essais. Un événement déjà traité est ignoré.
- **Effacement** : une candidature anonymisée perd son analyse et n'est plus accessible au service.

## Métriques

`GET /metrics` (format Prometheus) expose :
- `matching_events_total{outcome}` (outcome : `scored`, `unreadable`, `gone`, `duplicate`, `malformed`, `error`) ;
- `matching_score` : la distribution des indices ;
- `matching_duration_seconds` : la durée de traitement d'une candidature.
