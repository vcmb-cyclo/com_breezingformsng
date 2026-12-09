---
name: joomla6-javascript-es6
description: JavaScript Vanilla ES6+ pour templates et extensions Joomla 6 : syntaxe moderne, DOM, asynchronisme.
---

# JavaScript ES6+ pour Joomla 6

## Syntaxe
`const`/`let`, fonctions fléchées, gabarits de chaînes, déstructuration, spread/rest,
`?.` et `??`, `async/await`, classes si l'état le justifie.

## DOM
`querySelector(All)`, `closest`, `matches`, `classList`, `dataset`, `createElement`,
`append`, `remove`, `replaceChildren`, `toggleAttribute`.

## Événements
`addEventListener` ; délégation pour les éléments dynamiques ; `{ once: true }` ou
`AbortController` pour retirer proprement les écouteurs.

## Asynchrone
Toujours `try/catch`, contrôle de `response.ok`, réponse JSON invalide gérée, délai maximal
si pertinent (`AbortSignal.timeout(ms)`).

## Interdits
jQuery, `document.write`, `eval`, modification de prototypes natifs, globales inutiles.

## Exemple
```js
const toggle = (button) => {
    const target = document.getElementById(button.dataset.target);
    if (!target) return;
    const expanded = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(!expanded));
    target.hidden = expanded;
};

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-action="toggle"]');
    if (button) toggle(button);
});
```

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
