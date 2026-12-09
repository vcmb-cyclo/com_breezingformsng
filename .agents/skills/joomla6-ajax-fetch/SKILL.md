---
name: joomla6-ajax-fetch
description: >-
  Appels Fetch vers des endpoints Joomla 6 avec session : URL, jeton CSRF,
  erreurs et annulation. Ne pas utiliser pour des API sans session ou une
  intégration tierce sans adapter l'authentification.
---

# AJAX et Fetch dans Joomla 6

## Outils
`fetch`, `FormData`, `URLSearchParams`, `AbortController`. Pas de `jQuery.ajax`.

## URL et jeton CSRF
- Construire l'URL côté serveur avec l'API de routage appropriée et la transmettre
  au JavaScript ; ne pas fabriquer les URLs Joomla en concaténant des chaînes.
- Pour une requête avec session qui modifie l'état, transmettre le jeton généré
  côté serveur dans le champ attendu par la vérification CSRF Joomla. Vérifier le
  mode de requête et la méthode de validation sur le contrôleur concerné ; un
  jeton CSRF ne remplace ni ACL ni validation d'entrée.
- Choisir le format de réponse côté serveur et documenter son contrat ; `format=json`
  ne garantit pas à lui seul une forme particulière de JSON.

## Exemple
```js
async function post(url, data, { csrfFieldName, signal } = {}) {
    const body = data instanceof FormData ? data : new URLSearchParams(data);
    // Joomla's form token is the request-field name; its value is "1".
    if (csrfFieldName) body.append(csrfFieldName, '1');
    const response = await fetch(url, {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal,
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return response.json(); // Valider ici le contrat JSON propre à cet endpoint.
}
```

## Règles
- Une requête AJAX n'est pas une preuve d'authentification : ACL, CSRF et validation côté serveur.
- Désactiver le bouton pendant l'envoi si cela évite les doubles soumissions ;
  n'annuler une requête précédente que si la sémantique de l'action le permet.
- Erreurs affichées par `Joomla.renderMessages()` ou une zone `aria-live="polite"`.
- Aucun secret dans les options injectées.

## Règle commune

Vérifier les API et le contrat du contrôleur dans le code Joomla et le dépôt
installés. Ne pas supposer que le serveur accepte le jeton dans un en-tête.
