# Tests, qualité et critères de livraison

## Exécution et budget (consigne Gilles, 2026-12-20)
- Exécuter tous les tests, lints, analyses, contrôles syntaxiques et validations de paquet dans GitHub Actions lors des PR/RC, jamais localement sans demande explicite du contrôle concerné.
- Une demande de correction ou de ZIP RC local n'autorise aucun test local. Livrer les modifications et le paquet demandé en indiquant que la CI reste à exécuter.
- Aucun lancement de Docker, processus en arrière-plan, navigateur, capture/PNG ou scénario mobile sans demande explicite. Le produit est utilisé sur ordinateur.
- Un seul agent par défaut. Ne pas multiplier les scénarios, recherches, relances et reconstructions. Les matrices ci-dessous concernent la couverture CI ; elles ne déclenchent pas de travail local.

## Modes Joomla 6 et compatibilité (consigne Gilles, 2026-12-24)

- Depuis BF 6.1.0, le mode de référence de tous les sites et tests ordinaires est Joomla 6 natif, sans aucun plugin de compatibilité Joomla ou BF : `behaviour/compat`, `behaviour/compat6` et `system/bfcompat` désactivés.
- Sur les sites locaux de Gilles, une activation résiduelle est un oubli historique : désactiver ces plugins, sans restaurer leur ancien état activé. Leur activation exige une demande explicite de test du mode compatibilité.
- La CI conserve six groupes E2E en mode pur et une série distincte « Compatibility plugins enabled (Joomla 6) ». Celle-ci active `compat6` et `bfcompat`, vérifie leur exécution pendant une requête publique et rejoue édition, import, rendu et soumission. Les deux modes doivent réussir avant publication.
- Installation, mise à jour, migration et réinstallation restent en mode pur. Les scripts contrôlent l'état réel après chaque installation et à la fin ; les parcours E2E le contrôlent aussi après les tests. Un cache de plugins ne doit pas masquer l'état demandé.
- Les tests unitaires et d'analyse statique n'activent aucun plugin Joomla ; les tests explicites des anciennes façades BF ne remplacent pas la suite fonctionnelle du plugin activé.
- Les scripts de création d'environnements sont réservés aux environnements jetables déclarés dans GitHub Actions. En local, ils refusent toute création sans autorisation formelle de Gilles pour cette création précise. Ne jamais positionner `BFNG_LOCAL_INSTANCE_AUTHORIZATION=GILLES_FORMALLY_AUTHORIZED_THIS_CREATION` pour contourner cette exigence. Une autorisation de test local sur une instance existante ne suffit pas.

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

- La série CI dédiée « Installation and update summary (Joomla 6) » effectue une installation ZIP vierge, une réinstallation et les mises à jour Joomla de BF seul puis groupées. Elle vérifie le bilan complet après redirection (logo/version, extensions et états, nouveautés, exemples et liens), puis sa consommation après rechargement. Elle utilise Joomla 6 natif sans plugin de compatibilité et ne doit pas être exécutée sur un site local existant.

- MUST désactiver la visite guidée Joomla avant toute navigation des tests navigateur : bloquer `**/plg_system_guidedtours/**` pour chaque nouvelle page, ou désactiver le plugin dans l'environnement de test jetable.
- `tests/E2E/security.spec.mjs` vérifie sur un Joomla jetable (`scripts/joomla-e2e.sh`) les droits, les jetons CSRF et l'import de paquets ; chaque protection doit être cassée une fois pour prouver que le test échoue pour la bonne raison.
- `tests/E2E/container-log.mjs` échoue si un parcours ajoute un avertissement ou une erreur PHP au journal du conteneur ; il est couvert par `npm run test:container-log`.
