---
name: joomla6-extension-javascript
description: >-
  Conventions propres aux composants, modules et plugins Joomla 6 : emplacement,
  contexte de chargement et cycle de vie de l'extension. Pour templates, utiliser
  joomla6-template-javascript.
---

# JavaScript des extensions Joomla 6

Identifier d'abord le type d'extension et si le code s'exécute côté site,
administrateur ou dans les deux contextes. Ne pas déplacer un asset existant sans
vérifier le manifeste, les chemins publiés et ses consommateurs.

## Emplacement
```
media/com_example/  (ou mod_example, plg_group_name)
├── joomla.asset.json
├── js/
└── css/
```
Le manifeste doit exposer les médias utilisés par l'extension. Vérifier sa
structure réelle avant de modifier `<media>` ou de supposer un chemin de copie.

## Composants
Charger les assets dans la vue concernée ou le point d'entrée qui possède le
document, pas globalement. Voir `joomla6-web-asset-manager` pour les déclarations.

## Modules
Charger l'asset du module dans son contexte de rendu et vérifier si le registre
du module doit être ajouté explicitement dans la version Joomla ciblée.
Prévoir plusieurs instances : racine `data-*` et identifiants réellement uniques
quand le HTML ou l'ARIA en exige un.

## Plugins
Ne charger que si le plugin agit réellement sur la page. Choisir un événement
approprié au type de plugin et vérifier son contrat dans le code Joomla installé.

## Règles
- Respect du MVC : pas de PHP mélangé au JS, pas de logique métier sensible côté navigateur.
- Préfixer les sélecteurs spécifiques et les noms d'événements personnalisés
  pour éviter les collisions.
- Passer les options et chaînes traduites par les mécanismes Joomla appropriés ;
  consulter les skills WAM/AJAX pour les détails et vérifier les signatures.
- Vérifier le contexte site et administrateur si l'extension couvre les deux.

## Règle commune

Vérifier les API et événements dans le code de la version Joomla installée ou
dans sa documentation versionnée ; ne pas transposer un exemple d'une autre version sans validation.
