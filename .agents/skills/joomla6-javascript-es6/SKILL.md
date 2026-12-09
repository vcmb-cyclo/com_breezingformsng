---
name: joomla6-javascript-es6
description: Repères de syntaxe JavaScript ES6+ lorsque la tâche porte sur le langage lui-même. Pour DOM, modules, Fetch ou conventions Joomla, préférer les skills spécialisés.
---

# JavaScript ES6+ pour Joomla 6

## Syntaxe
`const`/`let`, fonctions fléchées, gabarits de chaînes, déstructuration, spread/rest,
`?.` et `??`, `async/await`, classes si l'état le justifie.

La syntaxe moderne ne détermine pas à elle seule le bon cycle de vie : consulter
`joomla6-dom-manipulation` pour le DOM et `joomla6-ajax-fetch` pour le réseau.

## Interdits
jQuery, `document.write`, `eval`, modification de prototypes natifs, globales inutiles.

Éviter les abstractions et les classes sans besoin d'état ou de comportement
réutilisable. Garder les fonctions petites et nommer explicitement les états.
