---
name: joomla6-frontend-core
description: Architecture et bonnes pratiques Front-End pour Joomla 6 : à utiliser pour toute création ou modification d'interface (template, composant, module, plugin).
---

# Joomla 6 Front-End Core

## Principes
- JavaScript Vanilla ES6+, sans framework ni jQuery (jQuery n'est plus requis par le cœur).
- Privilégier les API natives du navigateur et celles de Joomla.
- Identifier le contexte : template, composant (site/admin), module ou plugin, puis adapter l'arborescence.
- Ressources chargées uniquement via le Web Asset Manager.
- Configuration HTML par attributs `data-*` ; données PHP→JS par `Joomla.getOptions()`.
- Pas de variable globale : tout dans un module ou une fonction.

## API JavaScript fournies par Joomla (core.js)
- `Joomla.getOptions('cle')` : options injectées côté PHP via `$doc->addScriptOptions('cle', [...])`.
- `Joomla.Text._('CLE')` : chaînes traduites, déclarées côté PHP avec `Text::script('CLE')`.
- `Joomla.renderMessages({error: ['…']})` : messages système natifs.
- `Joomla.request()` existe mais préférer `fetch()` pour les nouveaux développements.

## Sécurité
- Jamais de donnée non fiable dans `innerHTML` : `textContent` ou `createElement()`.
- Validation et ACL côté serveur ; jeton CSRF sur toute action modifiant l'état.
- Aucun secret dans le JavaScript ni dans les options injectées.

## Interdits
`document.write`, `eval`, `new Function`, styles/scripts inline non nécessaires (compatibilité CSP).

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
