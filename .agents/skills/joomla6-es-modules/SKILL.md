---
name: joomla6-es-modules
description: Utiliser quand un script Joomla doit être organisé en ES modules ou quand des imports/exports et leur chargement sont en jeu.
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
- Imports relatifs explicites (souvent avec extension) dont les chemins sont valides depuis les URLs réellement servies, pas seulement depuis l'arborescence source.
- Ne pas introduire de bundler pour le seul fait de découper un fichier. Si un bundler existe déjà, suivre la stratégie de sources, artefacts et déploiement du dépôt.

## Déclaration de l'asset
```json
{
  "name": "com_example.app",
  "type": "script",
  "uri": "com_example/app.js",
  "attributes": { "type": "module" }
}
```
Les modules navigateur sont différés par défaut. Ne pas mélanger script classique et module interdépendants sans vérifier leur ordre et leurs dépendances effectifs.

## Règle commune

Après découpage, vérifier les chemins servis, l'ordre de chargement, les dépendances et la prise en charge du type d'asset par le registre Joomla du dépôt.
