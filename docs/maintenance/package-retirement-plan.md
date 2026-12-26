# Plan : retirer le concept de package

Statut : proposition, rien n'est modifié. Aucune étape destructrice sans l'accord de Gilles (AGENTS.md).

## Constat

Le package vient de FacileForms : une étiquette (30 caractères) portée par les formulaires, scripts, pièces et menus, plus une fiche (`#__facileforms_packages` : titre, auteur, version…). Il servait à ranger et à échanger des lots.

Depuis la 6.1.6, les catégories Joomla rangent formulaires, scripts et pièces ; `CategoryFiler` a transformé chaque package en catégorie. Il reste :

| Où | Usage actuel |
|---|---|
| Base | table `#__facileforms_packages`, colonne `package` de 4 tables (forms, scripts, pieces, compmenus) |
| Outils > Packages | export/import JSON : `PackageTransferModel` (environ 2 800 lignes, 179 occurrences), vues `tmpl/packages/` (export, import, update, samples) |
| Édition | champ texte « Package » des scripts, pièces et menus ; option « package » de l'éditeur de formulaire |
| Listes | tri par package ; filtre `PackageFilter` des scripts, pièces et menus |
| Site | quasi rien (`Table\*::$package`, réglages « dernier package choisi » dans `FormConfiguration`) |
| Tests | environ 980 lignes y font référence |

L'export choisit déjà ses éléments par cases, avec raccourci par catégorie (`getExportCategories`). Le package n'est plus que l'enveloppe du fichier (identifiant, métadonnées) et la clé de sélection historique.

## Risques à régler avant tout retrait

1. **Fichiers d'export existants** : leur format contient le package ; l'import doit continuer à les lire (ancien format accepté, ignoré).
2. **Menus** : ils n'ont pas de catégorie. Ils se rangent par package ; il faut leur donner un autre regroupement ou les exporter avec leur formulaire.
3. **Noms uniques** : vérifier si l'unicité d'un nom de script ou de pièce dépend du package (aucune clé unique en base, mais `ItemName` et les imports peuvent s'y appuyer).
4. **Référence `package::nom`** dans les listes de choix de scripts et pièces : l'affichage change.
5. **MCP et mises à jour** : `McpFormWriter`, `script.php` (62 occurrences) et les migrations historiques lisent la colonne.

## Étapes (une PR chacune, dans cet ordre)

1. **Décider du comportement cible** (Gilles) : export par sélection et par catégorie seulement, menus rattachés à leurs formulaires. Aucun code.
2. **Masquer l'interface** (faite pour les scripts et les pièces ; les menus gardent leur champ « Package » pour l'instant) : retirer le champ « Package » des fiches script, pièce, menu, le tri et les filtres par package, l'option de l'éditeur. Les données et la base restent. Retour arrière : annuler la PR.
3. **Export et import sans package** : l'export n'exige plus de package (nom de fichier libre, métadonnées facultatives) ; l'import lit les anciens fichiers et ignore leur package. Tests de compatibilité des anciens fichiers en CI.
4. **Écran Packages** : renommer en « Export / Import », supprimer la gestion des fiches de package (création, mise à jour, suppression).
5. **Code mort** : retirer `PackageFilter`, `PackagefilterField`, `getPackages`, les réglages `*pkg` de `FormConfiguration`, les tests devenus sans objet.
6. **Base (étape distincte, avec accord explicite)** : migration idempotente qui laisse la colonne `package` en place pendant une version, puis la supprime dans une version suivante, avec sauvegarde et retour arrière. La table `#__facileforms_packages` suit le même chemin.

## Vérifications (GitHub CI uniquement)

Installation neuve, mise à jour d'un site existant et réinstallation ; import d'un export ancien format (avec package) ; export/import aller-retour sans package ; ACL et jeton CSRF inchangés ; les huit langues pour tout texte modifié ; entrée dans `CHANGELOG.md` et `com_breezingformsng_changelog.xml`.

## Estimation

Étapes 2 à 5 : quatre PR moyennes, la 3 est la plus risquée. L'étape 6 ne se lance qu'après une version publiée sans régression.
