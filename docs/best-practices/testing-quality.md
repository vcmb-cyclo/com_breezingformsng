# Tests, qualité et critères de livraison

## Exécution et budget (consigne Gilles, 2026-12-20)
- Exécuter tous les tests, lints, analyses, contrôles syntaxiques et validations de paquet dans GitHub Actions lors des PR/RC, jamais localement sans demande explicite du contrôle concerné.
- Une demande de correction ou de ZIP RC local n'autorise aucun test local. Livrer les modifications et le paquet demandé en indiquant que la CI reste à exécuter.
- Aucun lancement de Docker, processus en arrière-plan, navigateur, capture/PNG ou scénario mobile sans demande explicite. Le produit est utilisé sur ordinateur.
- Un seul agent par défaut. Ne pas multiplier les scénarios, recherches, relances et reconstructions. Les matrices ci-dessous concernent la couverture CI ; elles ne déclenchent pas de travail local.

## Avant modification
- MUST inventorier scénario existant, risques de régression et tests disponibles.
- SHOULD identifier une reproduction du bogue avant correction.

## Commandes de CI (local uniquement sur demande explicite)
- `php -l chemin/vers/fichier.php` sur fichiers PHP modifiés.
- `vendor/bin/phpcs` et `vendor/bin/phpstan analyse` si configurés.
- `vendor/bin/phpunit` si configuré.
- Tests fonctionnels via navigateur/Playwright si infrastructure présente.

Ne jamais prétendre avoir exécuté une commande non exécutée. Ne pas introduire de dépendances pour faire passer un contrôle sans accord.

## Matrice minimale
- Admin/site; anonyme, autorisé, refusé.
- Installation vierge / mise à jour ancienne version / installation rejouée.
- CRUD et exports; CSRF absent; ressources d'un autre utilisateur.
- Routes SEF et non SEF, multilingue, responsive selon périmètre.
- Cas extrêmes : dates invalides, valeurs nulles, enregistrements volumineux, doublons.

## Livraison
- MUST lister fichiers changés, comportement, effet DB, tests passés/échoués/non lancés, risques ouverts.

## Tests de bout en bout et sécurité

- MUST désactiver la visite guidée Joomla avant toute navigation des tests navigateur : bloquer `**/plg_system_guidedtours/**` pour chaque nouvelle page, ou désactiver le plugin dans l'environnement de test jetable.
- `tests/E2E/security.spec.mjs` vérifie sur un Joomla jetable (`scripts/joomla-e2e.sh`) les droits, les jetons CSRF et l'import de paquets ; chaque protection doit être cassée une fois pour prouver que le test échoue pour la bonne raison.
- `tests/E2E/container-log.mjs` échoue si un parcours ajoute un avertissement ou une erreur PHP au journal du conteneur ; il est couvert par `npm run test:container-log`.
