# Tour manuel : catégories, éditeur, aide de l'éditeur, enregistrements

Tour joué le 2026-12-31 sur le Joomla local `joomla6-joomla-1` (http://localhost:9080, Joomla 6.2, BreezingForms NG 6.1.7-RC1 installé). Seul le gabarit `tmpl/help/default_editor.php` a été copié sur le site, tel qu'en tête de la PR 469 (`cd512e5bb`) ; le reste du code du dépôt y était déjà. Compte d'administration, interface en français. Volet du navigateur étroit (environ 820 px).

| Cas | Résultat |
|---|---|
| Catégories du composant, des scripts et des pièces (liste), et « Nouvelle catégorie » : titres « BreezingForms NG › … », aucune clé de traduction brute, aucune erreur PHP dans le texte de la page | OK |
| Formulaires, Enregistrements, enregistrement ouvert, éditeur du formulaire 153 : aucune clé brute ni erreur PHP | OK |
| Aide de l'éditeur : 10 onglets avec icônes (Vue d'ensemble, Arbre du formulaire, Éléments, Propriétés, Disponibilité, Avancé, Options, Aperçu, Débogage, Astuces) | OK |
| Aide ouverte depuis l'éditeur sur l'onglet « Propriétés » : elle s'ouvre sur l'onglet « Propriétés » | OK |
| Onglet « Éléments » : 27 types, une icône colorée devant chacun | OK |
| Onglets « Aperçu » et « Débogage » : textes lisibles, icône d'insecte pour le débogage | OK |
| Enregistrement ouvert sans modification : « Enregistrer » et « Enregistrer & Fermer » grisés (classe `disabled`, `aria-disabled`) | OK |
| Écran Enregistrement : champ « Rechercher » des noms de champs présent | OK |
| Liste des formulaires : dates sans l'heure | OK |
| « Nouvelle catégorie » des pièces puis « Annuler » : retour à la liste, rien de créé | OK |

Remarque : le fil d'Ariane de « Nouvelle catégorie » est tronqué (« … › Pièces (PHP) ») dans le volet étroit ; à revoir aux largeurs de référence.

Non joué : l'aide dans les 7 autres langues, le mode sombre, les largeurs de référence 1280 et 1536 px, l'enregistrement, l'export Excel, les envois réels.
