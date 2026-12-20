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
| Gérer les pages d'un chapitre | Non | Les siens | Oui | Oui |
| Gérer auteurs, genres et tags | Non | Non | Oui | Oui |

- Un uploader publie ses chapitres directement, sans validation.
- Si un compte est supprimé, ses séries et ses chapitres restent, sans propriétaire.
