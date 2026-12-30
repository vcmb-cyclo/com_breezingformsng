# Histoire 463 : proposer une fonction comme valeur disponible

Essais joués le 2026-12-30 sur le Joomla local `joomla6-joomla-1` (http://localhost:9080, Joomla 6.2.2, BreezingForms NG 6.1.6 avec les fichiers de la branche `feature/fonction-valeur-disponible` copiés), compte d'administration avec le droit « code ».

| Cas | Résultat |
|---|---|
| Fiche de la pièce `gn_get_vcmb_prenom` (122), onglet « Propriétés » : la liste « Type » propose « Valeur disponible » | OK |
| Type « Valeur disponible » choisi puis « Enregistrer » : la pièce est enregistrée avec le type `User Value` | OK |
| Éditeur du formulaire 4, menu « Valeurs disponibles » : groupe « Fonctions » avec « VCMB -> Prénom » seul, placé avant « Champs personnalisés » | OK |
| `UserValueResolver::current("piece.gn_get_vcmb_prenom")` exécuté par le processeur du formulaire 4, utilisateur « Testérà USère » (980) : « Usère » | OK |
| Même appel, utilisateur « DANO Xavier » (977) : « Xavier » | OK |
| Même appel, visiteur : champ vide | OK |
| Pièce remise « Non typé », utilisateur 977 : champ vide (la pièce n'est plus chargée) | OK |
| `piece.gn_get_vcmb_nom` (pièce restée « Non typé » sur ce site) : champ vide | OK |
| `piece.phpinfo` (fonction PHP interne) et `piece.gn_unknown` (pièce absente) : champ vide, aucun message | OK |

Façon de faire : sonde en ligne de commande lancée en `www-data` dans le conteneur (application du site, identité chargée, `HTML_facileFormsProcessor` du formulaire 4, appel de `replaceCode` sur la valeur enregistrée), puis supprimée ; aucun formulaire modifié. État laissé : pièce 122 de type « Valeur disponible », déverrouillée.

Non joué : affichage du formulaire dans le navigateur avec un utilisateur connecté sur le site (pas de session du site), choix dans le menu suivi d'un enregistrement du formulaire, mise à jour par l'installateur (couverte par `StandardLibraryUpgradeTest` en CI), outils MCP (couverts par `McpDefaultFromUserTest` en CI), téléphone.
