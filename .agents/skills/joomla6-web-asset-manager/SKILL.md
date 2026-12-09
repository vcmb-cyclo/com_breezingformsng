---
name: joomla6-web-asset-manager
description: Utiliser pour déclarer, dépendancer ou charger des scripts/styles avec le Web Asset Manager Joomla 6 et pour diagnostiquer leur ordre ou leur disponibilité.
---

# Web Asset Manager Joomla 6

## Règle
Privilégier le Web Asset Manager pour enregistrer et charger les ressources, conformément aux conventions du dépôt. Ne pas qualifier une API de dépréciée sans vérifier sa version ; éviter les balises script/style construites ad hoc.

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
    { "name": "com_example.app-style", "type": "style", "uri": "com_example/app.css" }
  ]
}
```
Valider la structure, les URI, versions et attributs contre le schéma et le registre correspondant à la version installée ; ne pas supposer que le cache-busting ou les chemins sont identiques dans tous les contextes.

## Chargement PHP
```php
$wa = $this->getDocument()->getWebAssetManager(); // dans une vue
$wa->useScript('com_example.app')->useStyle('com_example.app-style');
```
Hors vue : `Factory::getApplication()->getDocument()->getWebAssetManager()`.

## Options et chaînes pour le JS
```php
$this->getDocument()->addScriptOptions('com_example', ['url' => Route::_('index.php?option=com_example&task=x.y&format=json', false)]);
Text::script('COM_EXAMPLE_ERROR_GENERIC');
```

## Contexte d'enregistrement
Le mécanisme de découverte varie selon le type d'extension et son emplacement. Vérifier le manifeste et les usages voisins du dépôt ; n'ajouter explicitement un registre qu'après avoir confirmé que ce contexte ne l'enregistre pas déjà.

## Règles
Utiliser des noms préfixés et des dépendances explicites. Charger uniquement dans les vues concernées. Pour le code inline, suivre la politique CSP et les API de la version Joomla installée ; ne pas inventer ni transmettre soi-même un nonce.

## Règle commune

Tester le manifeste avec les outils disponibles et vérifier que l'asset est bien résolu et chargé dans le contexte qui l'utilise.
