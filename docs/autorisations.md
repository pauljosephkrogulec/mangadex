# Autorisations

Matrice des droits sur le catalogue (issue #38).

Valeurs possibles : **oui**, **non**, ou **les siens** (uniquement les objets créés par l'utilisateur).

| Action | USER | UPLOADER | MODERATOR | ADMIN |
|---|---|---|---|---|
| Créer une série | Non | Oui | Oui | Oui |
| Modifier une série | Non | Les siens | Oui | Oui |
| Supprimer une série | Non | Non | Oui | Oui |
| Créer un chapitre | Non | Oui | Oui | Oui |
| Modifier un chapitre | Non | Les siens | Oui | Oui |
| Supprimer un chapitre | Non | Les siens | Oui | Oui |
| Voir un brouillon | Non | Les siens | Oui | Oui |
| Voir le propriétaire (`owner`) d'une série ou d'un chapitre | Les siens | Les siens | Oui | Oui |
| Gérer les pages d'un chapitre (dont l'envoi de fichiers et son suivi) | Non | Les siens | Oui | Oui |
| Gérer auteurs, genres et tags | Non | Non | Oui | Oui |

- Un uploader publie ses chapitres directement, sans validation, et peut les repasser en brouillon.
- La série d'un chapitre est fixée à sa création. Personne ne peut la changer : un `PATCH` qui contient `series` (ou tout autre champ non modifiable) est refusé avec une erreur 400.
- Si un compte est supprimé, ses séries et ses chapitres restent, sans propriétaire.
