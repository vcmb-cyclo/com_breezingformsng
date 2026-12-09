---
name: joomla6-accessibility
description: À utiliser lorsqu'une tâche crée ou modifie une interaction et que son accessibilité clavier, focus, ARIA ou annonce dynamique doit être conçue ou vérifiée.
---

# Accessibilité Joomla 6

Cible : exigences d'accessibilité du projet ; ne pas déclarer la conformité WCAG
ou RGAA à partir de cette checklist seule.

## Principes
- HTML natif d'abord (`<button>`, `<details>`, `<dialog>`) ; n'ajouter ARIA que lorsque le HTML natif n'exprime pas déjà le rôle ou l'état.
- Tout est utilisable au clavier ; focus visible ; pas de piège clavier ; ordre logique.
- Modale : préférer un mécanisme natif adapté ; vérifier ouverture, fermeture, Échap, focus initial et restitution du focus dans le parcours réel.
- États : `aria-expanded`, `aria-controls`, `aria-current`, `aria-selected` tenus à jour par le JS.
- Mises à jour dynamiques annoncées : zone `aria-live="polite"` (`role="alert"` pour les erreurs).
- Erreurs de formulaire reliées au champ (`aria-describedby`, `aria-invalid`).
- Cibles tactiles suffisantes ; respect de `prefers-reduced-motion`.

## Vérification
Tester au clavier les parcours et états (désactivé, chargement, erreur, ouvert), le focus visible, le zoom et une technologie d'assistance lorsque disponible. Vérifier contrastes et tailles de cibles selon le référentiel visé et ses exceptions.

## Règle commune

Éviter de dupliquer les noms accessibles dans le texte visible et les attributs ARIA. Vérifier les composants Joomla déjà présents avant d'en réimplémenter le comportement.
