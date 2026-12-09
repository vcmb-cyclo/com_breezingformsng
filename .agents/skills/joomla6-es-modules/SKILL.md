---
name: joomla6-es-modules
description: Organisation du JavaScript Joomla 6 en ES Modules (import/export) et déclaration via le Web Asset Manager.
---

# ES Modules Joomla 6

## Organisation
```
media/com_example/js/
├── app.js            # point d'entrée
├── modules/          # un module = une responsabilité
└── services/api.js
```

## Règles
- `export` nommés par défaut ; `export default` seulement pour un module à usage unique.
- Dépendances explicites, aucune globale.
- Imports **relatifs avec extension** : `import { init } from './modules/menu.js';`
  (le navigateur résout depuis l'URL finale du fichier, pas depuis les sources).
- Pas de bundler requis ; si Vite/esbuild est utilisé, versionner le source ET le fichier construit,
  et ne déclarer dans `joomla.asset.json` que le fichier construit.

## Déclaration de l'asset
```json
{
  "name": "com_example.app",
  "type": "script",
  "uri": "com_example/app.js",
  "attributes": { "type": "module" }
}
```
Un module est différé par nature : inutile d'ajouter `defer`.
Ne pas mélanger un script classique et un module qui dépendent l'un de l'autre sans l'exprimer.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
