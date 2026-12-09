---
name: joomla6-dom-manipulation
description: Utiliser pour initialiser des contrôles DOM Joomla, gérer les instances multiples, événements délégués ou contenu remplacé/injecté.
---

# DOM Manipulation Joomla 6

## Sélection et manipulation
`querySelector(All)`, `closest`, `matches`, `classList`, `dataset`, `textContent`,
`createElement`, `append`, `replaceChildren`, `toggleAttribute`.

## Initialisation
- Ne présumer ni de l'ordre de chargement ni de l'état du DOM : vérifier l'attribut et le point de chargement avant de décider si une attente est nécessaire.
- Rendre l'initialisation idempotente si elle peut être appelée plusieurs fois ; choisir un marqueur adapté au cycle de vie réel plutôt qu'ajouter systématiquement `data-init`.
- Gérer les instances multiples par une racine de composant et des sélecteurs limités à cette racine. N'utiliser un `id` que s'il est unique dans le document.
- Pour le contenu dynamique, déléguer depuis un ancêtre qui survit au remplacement et vérifier que la cible appartient bien au composant concerné.

## Exemple de composant à instances multiples
```js
document.querySelectorAll('[data-example-tabs]:not([data-init])').forEach((root) => {
    root.dataset.init = '1';
    root.addEventListener('click', (event) => {
        const tab = event.target instanceof Element
            ? event.target.closest('[role="tab"]')
            : null;
        if (!tab || !root.contains(tab)) return;
        root.querySelectorAll('[role="tab"]').forEach((t) =>
            t.setAttribute('aria-selected', String(t === tab)));
    });
});
```

## Sécurité
Données non fiables : `textContent` ou `createElement`, jamais `innerHTML`.

## Règle commune

Consulter `joomla6-accessibility` si la manipulation change un état, le focus ou un contrôle interactif. Les données non fiables doivent rester du texte ou des nœuds construits explicitement, jamais être interprétées comme du HTML.
