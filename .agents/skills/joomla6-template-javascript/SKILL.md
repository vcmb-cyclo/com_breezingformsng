---
name: joomla6-template-javascript
description: JavaScript Vanilla dans les templates Joomla 6 (Cassiopeia enfant ou template personnalisé) : assets, structure, accessibilité.
---

# JavaScript dans les templates Joomla 6

## Structure
```
templates/mon_template/
├── index.php
├── templateDetails.xml
├── joomla.asset.json
└── js/ (template.js, modules/)
```
(Alternative moderne : `media/templates/site/mon_template/` avec `joomla.asset.json`.)

## Chargement
Déclarer les assets dans `joomla.asset.json` du template et les charger dans `index.php` :
`$wa->useScript('template.mon_template.app');`

## Règles
- Ne jamais modifier Cassiopeia : créer un **template enfant** ou des surcharges (`html/`).
- Ne pas dépendre de classes CSS internes non garanties ; utiliser des attributs `data-*`.
- Un fichier par fonctionnalité (menu mobile, accordéon, modale…), pas de monolithe.
- Tester avec plusieurs instances de module et en responsive.
- Navigation clavier, états ARIA et focus visibles obligatoires.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
