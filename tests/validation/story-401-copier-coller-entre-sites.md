# Histoire 401 : copier/coller d'un fragment entre deux sites

Essais joués à la main le 2026-12-19, Joomla local `joomla6-joomla-1` (http://localhost:9080), utilisateur avec le droit « code ». Le menu de l'arbre n'a qu'une entrée « Coller ».

| Cas | Résultat |
|---|---|
| Copier la section « Input » du formulaire 124 (15 éléments) : le presse-papier reçoit un texte `breezingformsng-fragment` version 1 | OK |
| Rien copié, lecture du presse-papier refusée par le navigateur : « Coller » ouvre la fenêtre avec un champ | OK |
| Fenêtre : champ vide, adresse internet, version 99, type d'élément inconnu : message clair, fenêtre ouverte, formulaire inchangé | OK |
| Fenêtre : fragment de 15 éléments collé dans le formulaire 134 (20 nœuds, 20 identifiants uniques), avertissement « 2 liens vers des scripts de bibliothèque supprimés » | OK |
| Presse-papier lisible (simulé) contenant un fragment, sans copie locale : « Coller » colle directement, sans fenêtre (4 puis 6 nœuds, identifiants uniques) | OK |
| Presse-papier lisible contenant « bonjour », sans copie locale : message d'erreur rouge, formulaire inchangé | OK |
| Copie faite sur la page, lecture refusée : « Coller » colle la copie de la page (comportement d'avant) | OK |
| Ctrl+V sur l'arbre (événement de collage simulé, visant `body`, focus dans l'arbre) : section et élément collés (4 puis 6 nœuds), aucune lecture du presse-papier par la page, aucune fenêtre | OK |
| Trois Ctrl+V de suite (événements simulés, même texte) : 4, 6, 8 puis 10 nœuds, identifiants uniques, focus rendu au nœud après chaque collage. Avant la correction, le 2e collage était ignoré (le focus passait à `body` après le rafraîchissement de l'arbre) | OK |
| Même événement avec le focus dans un champ de saisie du panneau de droite : rien n'est collé dans l'arbre (4 nœuds) | OK |
| Vraie frappe Ctrl+V par l'outil du navigateur : aucun événement de collage reçu (l'outil n'utilise pas le collage natif) | Non concluant, à essayer à la main |
| Section collée sur un élément : refusée avec message ; collée sur une section : imbriquée (règle d'avant l'histoire, laissée telle quelle) | OK |
| Formulaires 134 et 124 non enregistrés (essais abandonnés) | OK |

Non joué dans le navigateur : utilisateur sans le droit « code » (couvert par `tests/JavaScript/quickmode-fragment-transfer.test.mjs`), texte de plus de 1 Mo (même test), deux vrais sites distincts, vraie autorisation de lecture du presse-papier (le presse-papier lisible a été simulé), téléphone, cache de langue du Joomla local non vidé (nouveaux textes possiblement anciens). Spécification `tests/E2E/quickmode-copy-page-form.spec.mjs` adaptée (« Coller » toujours visible) mais pas rejouée : elle tourne en CI.
