---
name: joomla6-extension-javascript
description: JavaScript Vanilla pour composants, modules et plugins Joomla 6 : emplacement des assets, MVC, instances multiples.
---

# JavaScript des extensions Joomla 6

## Emplacement
```
media/com_example/  (ou mod_example, plg_group_name)
├── joomla.asset.json
├── js/
└── css/
```
Déclarer `<media destination="com_example" folder="media">` dans le manifeste.

## Composants
Charger les assets dans la vue concernée (`HtmlView::display()` ou le layout), pas globalement.

## Modules
`$wa->getRegistry()->addExtensionRegistryFile('mod_example');` puis `useScript()`.
Prévoir plusieurs instances : racine `[data-mod-example]`, id unique par instance (`$module->id`).

## Plugins
Ne charger que si le plugin agit réellement sur la page (événement `onBeforeCompileHead`
ou `onContentPrepare` avec condition).

## Règles
- Respect du MVC : pas de PHP mélangé au JS, pas de logique métier sensible côté navigateur.
- Sélecteurs et événements personnalisés préfixés (`com-example:`).
- Chaînes traduites par `Text::script()` ; données par `addScriptOptions()`.
- Vérifier le contexte site ET administrateur si l'extension couvre les deux.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
