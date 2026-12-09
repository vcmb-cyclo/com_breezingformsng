---
name: joomla6-dom-manipulation
description: Manipulation du DOM, délégation d'événements et cycle de vie des composants JavaScript dans Joomla 6.
---

# DOM Manipulation Joomla 6

## Sélection et manipulation
`querySelector(All)`, `closest`, `matches`, `classList`, `dataset`, `textContent`,
`createElement`, `append`, `replaceChildren`, `toggleAttribute`.

## Initialisation
- Joomla charge les scripts en différé : le DOM est prêt, `DOMContentLoaded` souvent inutile
  pour un module ; le garder pour du code qui peut s'exécuter plus tôt.
- Marquer les éléments initialisés (`element.dataset.init = '1'`) pour éviter les doublons.
- Gérer les instances multiples : cibler par `data-*` et `closest()`, jamais par `id` unique en dur.
- Contenu injecté plus tard (AJAX, Joomla) : délégation d'événements sur un ancêtre stable.

## Exemple de composant à instances multiples
```js
document.querySelectorAll('[data-example-tabs]:not([data-init])').forEach((root) => {
    root.dataset.init = '1';
    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[role="tab"]');
        if (!tab || !root.contains(tab)) return;
        root.querySelectorAll('[role="tab"]').forEach((t) =>
            t.setAttribute('aria-selected', String(t === tab)));
    });
});
```

## Sécurité
Données non fiables : `textContent` ou `createElement`, jamais `innerHTML`.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
