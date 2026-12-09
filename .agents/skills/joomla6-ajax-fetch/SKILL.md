---
name: joomla6-ajax-fetch
description: Requêtes AJAX avec Fetch API vers Joomla 6 : URL, jeton CSRF, réponses JSON, erreurs et annulation.
---

# AJAX et Fetch dans Joomla 6

## Outils
`fetch`, `FormData`, `URLSearchParams`, `AbortController`. Pas de `jQuery.ajax`.

## URL et jeton CSRF
- URL générée côté PHP (`Route::_(…, false)`), transmise par `Joomla.getOptions()` ; ne pas la construire en JS.
- Jeton CSRF : `Session::getFormToken()` côté PHP, envoyé en JS dans le corps ou l'en-tête ;
  côté serveur `$this->checkToken()` (ou `Session::checkToken()`).
- Pour du JSON : `format=json` dans l'URL ; réponse via `JsonResponse` (`success`, `message`, `data`).

## Exemple
```js
async function post(url, data, { signal } = {}) {
    const response = await fetch(url, {
        method: 'POST',
        body: data instanceof FormData ? data : new URLSearchParams(data),
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal,
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const json = await response.json();
    if (!json.success) throw new Error(json.message || Joomla.Text._('COM_EXAMPLE_ERROR_GENERIC'));
    return json.data;
}
```

## Règles
- Une requête AJAX n'est pas une preuve d'authentification : ACL, CSRF et validation côté serveur.
- Désactiver le bouton pendant l'envoi ; annuler la requête précédente (`AbortController`).
- Erreurs affichées par `Joomla.renderMessages()` ou une zone `aria-live="polite"`.
- Aucun secret dans les options injectées.

## Règle commune

Avant de proposer du code, vérifier la documentation et les API de la version
Joomla réellement installée (source du CMS ou documentation versionnée).
Ne pas reprendre d'exemples Joomla 3/4/5 sans les valider sur cette version.
