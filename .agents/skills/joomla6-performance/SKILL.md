---
name: joomla6-performance
description: Utiliser pour diagnostiquer ou optimiser une performance JavaScript mesurée (chargement, exécution, mémoire) dans Joomla 6.
---

# Performance JavaScript Joomla 6

## Chargement
Charger les ressources dans le contexte qui les utilise. Envisager le découpage
ou le chargement différé uniquement si la fréquence d'usage et la mesure le justifient.

## Exécution
Synchroniser les animations avec `requestAnimationFrame`. Appliquer `debounce` ou
`throttle` seulement si cela correspond à la sémantique attendue. Rendre un écouteur
`passive` uniquement s'il n'a pas besoin d'annuler l'événement.

## Différé
Utiliser `IntersectionObserver` ou le chargement natif différé lorsqu'ils améliorent
le cas mesuré ; ne pas différer les ressources essentielles au rendu initial.

## Mémoire
Libérer les écouteurs et références quand le composant est détruit ou remplacé ;
choisir le mécanisme de nettoyage adapté à son cycle de vie.

## Mesure
Choisir un profil adapté (Performance API, outils navigateur ou métrique terrain),
reproduire le même scénario avant/après et vérifier que l'optimisation ne dégrade pas
le comportement. Ne pas présenter une optimisation supposée comme un gain mesuré.

Préserver fonctionnalité, accessibilité et chargement des dépendances ; consulter
`joomla6-web-asset-manager` pour les règles d'assets.
