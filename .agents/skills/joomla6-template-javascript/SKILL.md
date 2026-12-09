---
name: joomla6-template-javascript
description: Utiliser uniquement pour du JavaScript dont le propriétaire est un template Joomla 6 (template enfant ou personnalisé), pas pour les assets d'un composant.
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
(Le chemin média et le manifeste dépendent de la structure réellement déclarée par le template et de la version Joomla ciblée.)

## Chargement
Déclarer les assets et les charger depuis le point d'entrée du template qui possède le document. Voir `joomla6-web-asset-manager` et vérifier les chemins du manifeste.

## Règles
- Ne pas modifier directement les fichiers d'un template du cœur ou d'un tiers si une surcharge ou un template enfant est la voie de maintenance du projet.
- Ne pas dépendre de classes CSS internes non garanties ; utiliser des attributs `data-*`.
- Séparer les responsabilités quand cela améliore la compréhension ou le test ; ne pas imposer un fichier par contrôle indépendamment du besoin.
- Tester avec plusieurs instances de module et en responsive.
- Navigation clavier, états ARIA et focus visibles obligatoires.

## Règle commune

Vérifier le template actif, ses surcharges, les assets existants et le comportement sur site avant toute modification.
