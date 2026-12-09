---
name: joomla6-accessibility
description: Accessibilité (WCAG 2.2 AA) des interactions JavaScript Joomla 6 : clavier, focus, ARIA, annonces dynamiques.
---

# Accessibilité Joomla 6

Cible : WCAG 2.2 AA (et RGAA si le projet l'exige).

## Principes
- HTML natif d'abord (`<button>`, `<details>`, `<dialog>`) ; ARIA seulement en complément.
- Tout est utilisable au clavier ; focus visible ; pas de piège clavier ; ordre logique.
- Modale : `<dialog>` + `showModal()` (focus piégé et Échap natifs) ; rendre le focus à l'élément déclencheur.
- États : `aria-expanded`, `aria-controls`, `aria-current`, `aria-selected` tenus à jour par le JS.
- Mises à jour dynamiques annoncées : zone `aria-live="polite"` (`role="alert"` pour les erreurs).
- Erreurs de formulaire reliées au champ (`aria-describedby`, `aria-invalid`).
- Cibles tactiles suffisantes ; respect de `prefers-reduced-motion`.

## Tests
Clavier seul, lecteur d'écran, contrastes, zoom 200 %, responsive, états désactivé/chargement.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
