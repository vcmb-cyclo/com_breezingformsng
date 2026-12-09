---
name: joomla6-performance
description: Performance JavaScript des templates et extensions Joomla 6 : chargement, exécution, mémoire, mesure.
---

# Performance JavaScript Joomla 6

## Chargement
Assets via Web Asset Manager, uniquement dans les vues qui en ont besoin ; modules ES (différés) ;
`import()` dynamique pour le code rarement utilisé ; pas de dépendance superflue.

## Exécution
Délégation d'événements ; lectures DOM groupées avant écritures ; `requestAnimationFrame`
pour l'animation ; `debounce`/`throttle` pour `scroll`/`resize`/saisie ; écouteurs `passive`.

## Différé
`IntersectionObserver`, `loading="lazy"` sur images et iframes.

## Mémoire
Retirer les écouteurs (`AbortController`), ne pas garder de références à des nœuds supprimés.

## Mesure
Lighthouse, Core Web Vitals, Performance API, onglet Performance.
Mesurer avant et après chaque optimisation ; ne pas optimiser sans mesure.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
