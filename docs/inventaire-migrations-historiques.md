# Inventaire des migrations historiques

Cet inventaire décrit le code présent dans `script.php` et les fichiers SQL du dépôt. Il ne constitue pas une garantie que tous les chemins ont été testés sur chaque version historique. Les opérations restent dans l'installateur tant que leur transfert, leurs préconditions et leurs résultats ne sont pas démontrés sur des copies représentatives.

## Versions et sources de vérité

Le manifeste `breezingformsng.xml` présent dans l'arbre annonce **6.1.1-RC7**. La version du composant enregistrée par Joomla et la version de schéma `#__schemas.version_id` sont deux valeurs distinctes. Les noms `6.1.2`, `6.1.3` et `6.1.4` ci-dessous désignent des fichiers de schéma ; ils ne prouvent pas l'existence d'une version produit correspondante ni une cible 6.1.4 dans le manifeste actuel.

Les tags locaux comprennent notamment 6.0.0 à 6.0.4, 6.0.6, 6.0.7, 6.1.0 et des préversions jusqu'à 6.1.1-RC7. Aucun tag produit 6.0.5, 6.1.2, 6.1.3 ou 6.1.4 n'a été trouvé dans le dépôt. L'absence d'un tag ne prouve pas qu'aucune installation de cette version n'existe. Les données legacy BF Pro peuvent également subsister sans enregistrement BFNG : une installation Joomla apparemment neuve ne signifie pas nécessairement une base vide.

La présence d'un commit dans un tag donne une borne supérieure de sa présence dans l'historique, pas nécessairement sa première distribution. Les bornes ci-dessous proviennent de `git blame` et de `git tag --contains`, et ne suffisent pas à décider seules qu'une installation a déjà reçu l'opération.

## SQL natif Joomla

| Fichier | Rôle actuel |
| --- | --- |
| `sql/install.mysql.utf8.sql` | Structure initiale, avec `CREATE TABLE IF NOT EXISTS` : il préserve donc aussi les tables préexistantes au lieu de les mettre à niveau. |
| `sql/updates/mysql/6.1.0.sql` | Marqueur de base ; les changements structurels historiques sont assurés par `script.php`. |
| `sql/updates/mysql/6.1.1.sql` | Marqueur ; l'ajout conditionnel de `debug_mode` reste dans `script.php`. |
| `sql/updates/mysql/6.1.2-2026-10-23.sql` | Marqueur associé à la conversion en UTC de `records.modified` dans `convertRecordModifiedDatesToUtc()`. La version de schéma antérieure est capturée avant le SQL Joomla. |
| `sql/updates/mysql/6.1.3.sql` | Création idempotente de `facileforms_transfer_operations` ; `script.php` ajoute `created` si la table existe sans cette colonne. |
| `sql/updates/mysql/6.1.4.sql` | Deux créations idempotentes de tables techniques : `facileforms_migrations` et `facileforms_migration_context`. Ce n'est ni un schéma initial complet ni une migration des données métier. Le préflight amorce ces mêmes tables avant le passage SQL Joomla. |

La définition de ces deux tables figure également dans le SQL d'installation. Une création `IF NOT EXISTS` répétée est intentionnelle ; elle ne répare pas une table existante dont la structure serait incomplète. Les fichiers SQL publiés ne doivent pas être réécrits pour y déplacer rétroactivement les opérations de `script.php`.

## Opérations à examiner avant transfert

| Ensemble et localisation | Effet et précautions | Repère historique connu |
| --- | --- | --- |
| `migrateDatabase()` | Ajuste, après inspection, les tables `records`, `forms`, `scripts`, `pieces`, `packages`, `integrator_rules`, `compmenus` et `transfer_operations` : colonnes, index, types, audit et verrouillage d'édition. Les vérifications par colonne réparent aussi des installations partielles. | Consentement et anciens types : commits `573326efd`, `fbe34c770`, `9d1f7f72f`, présents au plus tard dans `v6.1.0-RC04`. Audit des packages `8f9e91f6` présent au plus tard dans `v6.1.0-RC08` ; audit des règles `426808ee` et transfert `98dc8cdb` au plus tard dans `v6.1.0-RC18`. Le commentaire d'intégrateur `e2d6b19d` est présent au plus tard dans `v6.1.1-RC6`. |
| `migrateDatabase()` : `archived` vers `state` | Copie l'état archivé puis supprime la colonne d'origine. Le DDL et la suppression ne sont pas annulables par un simple rollback ; préserver les données et prévoir une sauvegarde et une reprise explicites avant tout changement de ce comportement. | `4e8a53eab`, présent au plus tard dans `v6.1.0-RC08`. |
| `migrateDatabase()` : `packages.created` | Convertit le texte en `DATETIME`, en remplaçant les dates invalides par `NULL`. Cette opération peut perdre la valeur d'origine : ne pas supposer qu'elle est réversible sans sauvegarde vérifiée. | `8f9e91f6` et `7d181d06`, borne à vérifier selon la distribution. |
| `convertRecordModifiedDatesToUtc()` | Convertit les dates selon le fuseau du site si la version de schéma capturée est antérieure au marqueur `6.1.2-2026-10-23`. Une seconde conversion changerait les données ; une interruption doit être traitée selon les garanties propres au convertisseur. | `c05e223d`, présent au plus tard dans `v6.1.0-RC08`. |
| `migrateElementData1FunctionNames()`, `migrateQuickmodeFunctionNames()`, `migrateQuickmodeIconPaths()` | Réécrit des références dans les champs des éléments, le contenu QuickMode encodé et les zones compilées. Certaines erreurs sont actuellement consignées comme avertissements : l'absence d'exception globale ne prouve pas que toutes les lignes ont été converties. | Fonctions élément `e13775fee` et icônes `144b731e0`, présentes au plus tard dans `v6.1.0-RC04` ; fonctions QuickMode `e29558eb`, version de première livraison à établir. |
| `migrateLegacyComponentOptionReferences()` | Réécrit les références à l'ancien composant dans des liens, des arbres QuickMode et du code utilisateur stocké. L'état réel des données, les contenus personnalisés et les erreurs de décodage doivent être pris en compte. | Version d'introduction exacte à établir. |
| `migrateMissingFormNames()` | Attribue un nom déduit du titre lorsque c'est possible, en évitant les collisions dans un package. Les formulaires sans titre exploitable restent sans nom. | Version d'introduction exacte à établir. |
| `migrateLegacyConfig()`, `retireBackendOnlyForms()` | Reprend des paramètres historiques et désactive la publication des formulaires anciennement réservés à l'administration. Les paramètres et états propres au site doivent être conservés et les avertissements contrôlés. | Versions exactes à établir. |
| `migrateLegacyBreezingFormsName()` et normalisation des menus, assets et références | Renomme et réconcilie les inscriptions Joomla, références de composant et liens historiques, y compris la réparation de suffixes répétés. Une partie intervient dès le préflight, avant la copie du package. | Versions exactes à établir. |
| `migrateRenamedExtensions()` | Déplace les instances du module et conserve les paramètres, l'accès et l'état du plugin de contenu avant désinstallation des anciennes inscriptions. Dépend de l'installation préalable des nouvelles extensions en postflight. | Commits `a5c11447` et correctifs associés ; première version distribuée à établir. |
| `cleanupLegacyBreezingFormsAfterInstall()` et nettoyage associé | Répare menus et inscriptions, puis supprime certains anciens fichiers, répertoires et extensions. Plusieurs opérations sont au mieux de l'effort. Elles ont des effets sur fichiers et données Joomla, et exigent une analyse et un plan de restauration propres avant transfert ou modification. | Versions exactes et chemins déjà publiés à établir. |
| `ensureUtf8mb4Columns()` | Détecte et convertit des tables en utf8mb4, avec éventuelle adaptation d'index et reconstruction. Opération potentiellement longue et partiellement appliquée ; ses échecs sont traités par table. | Version exacte à établir. |

L'installation et la configuration des plugins et modules, l'enregistrement des types de contenu et du journal d'actions, la conservation des origines, l'import de la bibliothèque standard, les images et les caches sont actuellement exécutés en postflight. Certaines opérations dépendent des fichiers fraîchement copiés ou doivent être vérifiées à chaque installation ; elles ne peuvent pas être déplacées mécaniquement dans un registre exécuté plus tôt. Les opérations de désinstallation constituent un parcours distinct.

## Conditions avant transfert

1. Établir, à partir des manifests et paquets réellement distribués, les premières versions produit concernées et les combinaisons de version produit et de version de schéma possibles. Les tags seuls ne sont pas une preuve d'exécution sur une installation donnée.
2. Préserver le chemin des tables BF Pro conservées : `postflight()` appelle actuellement `migrateDatabase()` même pour une installation Joomla de type `install`. Un simple filtre par version BFNG omettrait ce cas et les installations partiellement réparées.
3. Définir pour chaque opération un résultat vérifiable, son ordre et ses dépendances, ainsi que le comportement après interruption et en présence d'un état partiel ou personnalisé. Ne pas considérer les avertissements absorbés comme une vérification réussie.
4. Préparer des sauvegardes et une restauration contrôlée pour les transformations avec perte possible, DDL, suppressions, conversions de données, changements d'extensions ou de fichiers. Ne pas réexécuter automatiquement une conversion UTC incertaine.
5. Comparer sur bases jetables une installation vierge, les mises à niveau depuis des paquets historiques effectivement disponibles, une installation sur tables legacy, une reprise après interruption et une réinstallation. Vérifier données, index, paramètres, ACL, liens, plugins et fonctionnement, pas seulement l'existence des colonnes. Tester aussi la concurrence et les préfixes.

Les versions supportées effectivement démontrées doivent être publiées seulement après ces essais ; l'inventaire des tags ou la présence de code de compatibilité ne suffit pas à les certifier.
