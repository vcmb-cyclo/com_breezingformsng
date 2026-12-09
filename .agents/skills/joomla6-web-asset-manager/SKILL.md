---
name: joomla6-web-asset-manager
description: Déclaration et chargement des scripts et styles avec le Web Asset Manager de Joomla 6 (joomla.asset.json, dépendances, versions).
---

# Web Asset Manager Joomla 6

## Règle
Enregistrer et charger toutes les ressources par le Web Asset Manager ; ne pas utiliser
`addScript()` / `addStyleSheet()` dépréciés ni balises `<script>` écrites à la main.

## Déclaration : `media/com_example/joomla.asset.json`
```json
{
  "$schema": "https://developer.joomla.org/schemas/json-schema/web_assets.json",
  "name": "com_example",
  "version": "1.0.0",
  "assets": [
    {
      "name": "com_example.app",
      "type": "script",
      "uri": "com_example/app.js",
      "dependencies": ["core"],
      "attributes": { "type": "module" }
    },
    { "name": "com_example.app", "type": "style", "uri": "com_example/app.css" }
  ]
}
```
Le `uri` est relatif à `media/` ; Joomla ajoute la version et le cache-busting.

## Chargement PHP
```php
$wa = $this->getDocument()->getWebAssetManager(); // dans une vue
$wa->useScript('com_example.app')->useStyle('com_example.app');
```
Hors vue : `Factory::getApplication()->getDocument()->getWebAssetManager()`.

## Options et chaînes pour le JS
```php
$this->getDocument()->addScriptOptions('com_example', ['url' => Route::_('index.php?option=com_example&task=x.y&format=json', false)]);
Text::script('COM_EXAMPLE_ERROR_GENERIC');
```

## Modules, plugins, templates
- Composant actif et template actif : fichier `joomla.asset.json` pris en compte automatiquement.
- Module ou plugin : enregistrer explicitement le registre avant `useScript()` :
  `$wa->getRegistry()->addExtensionRegistryFile('mod_example');`
- Vérifier que `joomla.asset.json` est bien listé dans `<media>` du manifeste d'installation.

## Règles
Noms d'assets uniques et préfixés ; dépendances déclarées ; aucun script inline
(si inévitable : `addInlineScript` avec nonce CSP géré par Joomla) ; ne charger que dans les vues concernées.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
