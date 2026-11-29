# Migrations complémentaires versionnées

Joomla gère les créations et modifications de schéma dans `sql/install.mysql.utf8.sql` et `sql/updates/mysql/`. Son numéro de schéma `#__schemas.version_id` est indépendant du numéro du composant : le manifeste courant indique `6.1.1-RC7` et la prochaine version produit prévue est `6.1.1`. En particulier, Joomla 6.2 exécute les fichiers SQL supérieurs au numéro de schéma déjà enregistré, même si leur nom est supérieur à la version du manifeste. Le fichier `6.1.4.sql` est un numéro de schéma et ne signifie pas qu'une version produit 6.1.4 existe. Il crée seulement les deux tables de suivi, sans migration de données métier. Ne pas renommer ni modifier un fichier SQL déjà publié ; les futurs fichiers de schéma doivent suivre le dernier fichier livré.

Le moteur dans `src/Service/Migration/` traite les évolutions complémentaires : données, ressources, configuration ou permissions. Le registre est explicitement défini dans `MigrationRegistry::all()` et est vide lors de l'introduction du moteur. Les opérations historiques de `script.php` restent actives et ne sont pas déclarées artificiellement exécutées. Le moteur est appelé après le SQL natif dans `install()` ou `update()`, avant `postflight()` ; une migration ne doit donc pas dépendre d'une opération réalisée seulement en `postflight()`.

## État et garanties

La table `#__facileforms_migration_context` conserve le numéro source, la cible, le type d'installation et l'état de la tentative. Le préflight prend un verrou de base non bloquant avant les opérations de l'installateur et amorce les deux tables nécessaires à partir du même SQL additif et idempotent `6.1.4.sql` que Joomla exécutera ensuite. Le contexte actif survit à une interruption et à l'avancement anticipé du manifeste Joomla. Une reprise exige le même paquet cible ; le contexte est terminé seulement après un postflight réussi. Le verrou est libéré à la fin ou à la fermeture de la connexion.

La table `#__facileforms_migrations` contient l'identifiant, la version, la description, les états `pending`, `running`, `failed` et `completed`, les dates UTC et la phase et classe d'erreur. Le plan complet est enregistré avant sa première opération ; seul un résultat vérifié est marqué terminé. Un état `running` ou `failed` bloque la reprise automatique. Les logs d'installation identifient l'opération et la phase, sans conserver les messages d'exception susceptibles de contenir des données privées.

Les verrous protègent les installateurs et le moteur sur le même serveur, dans la même base et pour le même préfixe. Deux bases distinctes peuvent utiliser le même préfixe sans se bloquer. Ils ne coordonnent pas un autre outil qui modifierait directement les tables ou les fichiers. Joomla ne garantit pas de transaction globale pour les fichiers, le DDL et les métadonnées : une erreur peut laisser des effets partiels. Prévoir la reprise de chaque migration et une sauvegarde adaptée avant toute opération sensible ; le moteur ne peut pas sauvegarder automatiquement tous les types de ressources.

## Créer une migration

1. Pour le schéma, ajouter d'abord un fichier SQL Joomla versionné, additif et idempotent. Ne pas faire dépendre sa version du seul manifeste.
2. Pour une opération complémentaire, créer une classe sous `src/Service/Migration/` implémentant `Migration` ; un exemple exécutable mais non enregistré est fourni dans `docs/examples/ExampleComplementaryMigration.php`. Choisir un identifiant unique et immuable, une version SemVer et une description stable. Plusieurs migrations d'une même version sont ordonnées par identifiant.
3. Dans `preconditions()`, vérifier les dépendances. Pour une opération sensible, implémenter `SensitiveMigration` : `prepareBackup()` crée ou retrouve une sauvegarde adaptée et `verifyBackup()` vérifie qu'elle couvre les ressources et qu'elle est restaurable ; le moteur bloque `up()` si la vérification échoue. Concevoir `up()` pour une reprise sans écraser les données existantes ; `verify()` doit réellement vérifier le résultat. Ajouter `ReversibleMigration` uniquement lorsqu'un retour arrière sûr est possible ; le moteur ne lance jamais `down()` automatiquement.
4. Ajouter explicitement l'instance dans `MigrationRegistry::all(DatabaseInterface $db)` et charger sa classe depuis `bootstrap.php`, car l'autoload du composant peut ne pas être disponible pendant l'installation. Conserver les anciennes classes et leurs métadonnées aussi longtemps qu'une installation peut les nécessiter.
5. Ajouter des tests comportementaux, dont une interruption et une reprise, puis vérifier installation neuve, mise à jour depuis une version précédente et réinstallation sur copies jetables. Vérifier aussi la concurrence et la sauvegarde si l'opération en dépend.

`runOnFreshInstall()` indique si une opération est nécessaire sur une installation neuve ; elle n'est jamais déduite de l'absence de données, car une installation peut réutiliser des tables conservées. Les versions sont comparées selon SemVer, y compris les préversions et sans tenir compte des métadonnées de build. À la frontière avec le manifeste seulement, les versions historiques `1.2.0-RC07`, `1.2.0-RC7`, `1.2.0-RC10` sont normalisées en `1.2.0-rc.7`, `1.2.0-rc.7`, `1.2.0-rc.10` avant comparaison ; cela conserve leur ordre numérique. Pour les nouvelles migrations, utiliser directement la forme SemVer `rc.7`.

## Installer et reprendre

Installer ou mettre à jour normalement par le gestionnaire d'extensions Joomla ou par `php cli/joomla.php extension:install --path=/chemin/paquet.zip`. Le moteur sélectionne les migrations entre la version source conservée et la cible, et celles déjà en attente après une interruption. Les migrations terminées ne sont pas rejouées. Le contexte et l'historique ne sont pas supprimés à la désinstallation par ce moteur.

Après un échec, arrêter toute autre installation, consulter `administrator/logs/breezingforms_install.log` et les deux tables de journal, identifier l'état réel des données et restaurer ou compléter manuellement les ressources si nécessaire. Vérifier qu'une nouvelle exécution de la migration est sûre. Reprendre ensuite **le même paquet cible**, depuis le CLI Joomla, en autorisant explicitement un seul identifiant inspecté :

```sh
BFNG_MIGRATION_RESUME=identifiant.de.la.migration php cli/joomla.php extension:install --path=/chemin/paquet.zip
```

La variable n'est prise en compte qu'en CLI. Elle autorise le nouvel essai, pas le marquage manuel en succès : préconditions et vérification sont exécutées de nouveau. Répéter pour une autre migration uniquement après inspection. En cas d'échec antérieur au premier `up()`, les migrations encore `pending` sont reprises automatiquement. Ne pas effacer ni modifier les lignes du journal pour contourner un état incertain.

Le registre et le code de migration sont du code de confiance livré avec le paquet ; les identifiants ne doivent jamais provenir d'une requête web. Les changements irréversibles ou suppressions exigent un plan et une autorisation distincts. Les préconditions et sauvegardes nécessaires à chaque opération doivent être définies et testées par son auteur : elles ne sont pas générées par le moteur.
