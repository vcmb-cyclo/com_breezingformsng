---
name: joomla6-frontend-core
description: Point d'entrée pour choisir les pratiques Front-End Joomla 6 pertinentes selon le contexte. Utiliser pour cadrer une tâche UI, puis consulter uniquement les skills spécialisés nécessaires.
---

# Joomla 6 Front-End Core

## Choisir les pratiques utiles
- Asset, dépendances et chargement : `joomla6-web-asset-manager`.
- Import/export de modules : `joomla6-es-modules`.
- DOM, événements et initialisation : `joomla6-dom-manipulation`.
- Requêtes réseau : `joomla6-ajax-fetch`.
- Accessibilité ou performance : `joomla6-accessibility` ou `joomla6-performance`.
- Code spécifique à un composant/module/plugin : `joomla6-extension-javascript` ; template : `joomla6-template-javascript`.

## Principes communs
- Déterminer le contexte (site/administrateur, composant/module/plugin/template) avant de choisir l'emplacement et le cycle de vie.
- Préférer les API natives du navigateur et les API Joomla documentées pour la version installée ; éviter d'ajouter une dépendance sans besoin établi.
- Ne pas placer de logique métier sensible ni de contrôle d'autorisation uniquement dans le navigateur.
- Traiter toute donnée comme non fiable : éviter `innerHTML` pour les données dynamiques et ne jamais exposer de secret au JavaScript.
- Ne pas appliquer mécaniquement une règle d'un skill spécialisé si elle contredit l'architecture ou les conventions établies du dépôt.

## Règle commune

Avant de proposer du code, vérifier les signatures et le comportement dans le
code de la version Joomla réellement installée ou dans sa documentation versionnée.
