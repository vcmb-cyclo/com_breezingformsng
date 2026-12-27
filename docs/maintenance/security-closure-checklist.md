# Clôture du plan de sécurité BFNG

Relevé du 2026-12-27. Responsable des décisions et du GO : Gilles ; préparation des preuves : mainteneur de la PR concernée.

Ce document est le suivi courant du plan local `BFNG_PLAN_SECURITE_CODEX.md` et des rapports historiques
de [novembre](../audit-2026/ROADMAP.md). Il ne remplace ni ces rapports ni une revue exhaustive.
Le plan local et `docs/security/` sont exclus du suivi Git local : cette checklist est placée dans un dossier suivi.
Une clôture GitHub n'est pas une preuve de correction ; un test présent n'est pas un test exécuté.

## Références et preuves d'exécution

| Référence | Résultat consulté | Portée et limite |
|---|---|---|
| `main`, `cd9b5a970bac46356dda0d5968e356c33725e27c` | [Test and Build Package, 52019066075](https://github.com/vcmb-cyclo/com_breezingformsng/actions/runs/52019066075) : échec | Groupe navigateur 4/6 : `quickmode-validity.spec.mjs`, scénario « QuickMode keeps titled validity pages and separates the administrator and site previews » ; `#bfPreviewModal` reste visible alors que le test l'attend masqué. Cause applicative ou synchronisation du test non établie. Ne pas relancer sans diagnostic. |
| Ancien `main`, `8a0744a9d6a95a4766751dcdd6fbb579aa9b41e8` | [Test and Build Package, 52013332233](https://github.com/vcmb-cyclo/com_breezingformsng/actions/runs/52013332233) : succès | Preuve historique ; ne valide ni le `main` suivant ni le correctif des courriels ci-dessous. |
| [PR 440](https://github.com/vcmb-cyclo/com_breezingformsng/pull/440), `64c694446c23f46eee744b5f9b704eae97308bfb` | Tous les checks exécutés réussis ; publication ignorée, PR encore ouverte au relevé | Unités PHP 8.4/8.5, PHPStan, scans, construction, installation/migration et tous les parcours navigateur réussis. Les deux défauts de résolution des chemins ont été relus et corrigés. La fusion et la livraison restent distinctes de la CI verte. |
| Correctif SEC-011 de ce lot | Code et tests écrits ; non exécutés | Hors des SHA CI précédents. Aucun statut vert ne lui est attribué. |
| Correctif SEC-012 de ce lot | Décision de Gilles confirmée le 2026-12-27 ; code, tests de politique et parcours import/export écrits | Exclusion des identifiants structurés, conservation du site cible. CI de ce nouveau lot à exécuter. |

Toutes les vérifications de ce lot sont des lectures de code, de tickets et de résultats GitHub.
Aucun test, lint, analyse statique, validation ZIP ou navigateur local n'a été exécuté.
Aucune instance, aucun conteneur ni fichier de capture n'a été créé.

## Conditions finales du plan

| ID | Exigence | Preuve disponible | État | Condition de clôture |
|---|---|---|---|---|
| G1.1 | Aucun Critical applicable non corrigé ; High traités ou exception signée | Scans CodeQL, Psalm, Semgrep, Trivy configurés ; audit Composer dans le workflow principal | Partiel | Examiner les rapports et exceptions du candidat exact ; ne pas déduire zéro anomalie d'un job vert. |
| G1.2 | Inventaire/SBOM et analyse du ZIP final | `scripts/validate-package.sh` contrôle présence et exclusion de fichiers, dont Piranha et XLSX | Non démontré | Archiver inventaire et scan après packaging. Le SBOM a été exclu du périmètre du ticket 248, sans preuve de dérogation au gate global G1. |
| G1.3 | Absence de secrets dans le ZIP et politique d'export | Le validateur exclut des artefacts de développement ; SEC-012 reste à qualifier | Non démontré | Distinguer secrets embarqués par erreur dans le ZIP logiciel et secrets de configuration exportés depuis un site ; vérifier les deux avec données synthétiques. |
| G1.4 | Gate vulnérabilités de release bloquant | `.github/workflows/trivy.yml` : scan du checkout, `scanners: vuln`, `exit-code: '0'` | Non réalisé par ce workflow | Ajouter un contrôle du contenu distribué avec politique d'échec et exceptions versionnées ; conserver le rapport informatif existant. |
| G2.1 | Matrice complète des scénarios P0, positifs et négatifs | Six groupes E2E natifs, suite distincte compatibilité, unités PHP 8.4/8.5 | Partiel | Associer chaque scénario à son test, son SHA et son résultat ; terminer TST-002/013 selon leur périmètre actuel. |
| G2.2 | Paiements, concurrence et intégrations réellement exécutés | Tests unitaires de callbacks et d'idempotence, E2E d'intégrations activées | Partiel | Documenter les limites des doubles ; archiver les preuves sandbox et de concurrence demandées, ou la dérogation explicite. |
| G2.3 | Deux états historiques, interruption/reprise et intégrité des migrations | Jobs smoke et migration ; migration depuis un ZIP 6.1.0 fixé par checksum | Partiel | Identifier les deux fixtures historiques exigées, les invariants avant/après et les assertions de reprise ; une migration verte seule ne démontre pas toute la matrice. |
| G3.1 | SHA Git et SHA-256 du ZIP candidat archivés | Le job de publication calcule le SHA-256 et l'ajoute aux notes | En place, preuve candidat attendue | Relier archive, SHA, résultats CI et release exacte ; ne pas réutiliser les preuves d'une autre RC. |
| G3.2 | Restauration DB + fichiers + configuration réellement démontrée | Aucun runbook ni résultat correspondant trouvé dans les chemins attendus `docs/release/` et `docs/qa/` | Non démontré | Préparer la procédure et la preuve de restauration et de reprise en CI ; pas de création d'environnement local implicite. |
| G3.3 | Revue indépendante et décision humaine GO | Revues de PR disponibles, aucun dossier de signoff complet retrouvé | À faire | Compiler les preuves, limitations et exceptions, puis décision de Gilles avant publication stable. |

La checklist n'est pas clôturée. Cela décrit des garanties manquantes, pas une preuve que chaque
point ouvert constitue une vulnérabilité exploitable.

## Constats de sécurité : suivi des correctifs

« Présent » signifie ici mécanisme ou test retrouvé dans le dépôt, pas validation complète du constat.
Les statuts historiques non revérifiés conservent explicitement cette réserve.

| Constat | Correctif ou décision retrouvé | Test / preuve à consulter | État et reste à faire |
|---|---|---|---|
| SEC-001/002 : droit Code, édition/import | `FormCodeGuard`, contrôleurs d'édition et transfert de paquets ; durcissements 6.1.5-RC12 à RC16 décrits au changelog | `tests/Administrator/Service/FormCodeGuardTest.php`, `tests/E2E/security.spec.mjs` | Présent ; archiver les scénarios refusés et autorisés du candidat. Les valeurs PHP déjà stockées sont conservées : revue des données existantes à prévoir pour les sites concernés. |
| SEC-003 et R2-007 : PayPal, marchand et rejeu | Correction déclarée dans la roadmap historique | `tests/Site/Service/Callback/PayPalCallbackTest.php`, `PayPalInvalidIpnRegressionTest.php`, E2E du paiement appliqué deux fois | Preuves sandbox et vraie concurrence non établies par cette revue. |
| SEC-004/005/010 et R2-012 : fichiers, chemins et fragments | Politiques d'extensions, chemins, tailles et assemblage présentes | `tests/Site/Service/Upload/`, `tests/E2E/security.spec.mjs`, `quickmode-upload.spec.mjs` | Tests présents ; rapprocher chaque refus et effet disque du résultat CI exact. |
| SEC-006 : captcha avant fichiers/signatures | Correctif historique ; test d'ordre du source | `tests/Site/Service/Submission/SubmissionCaptchaOrderTest.php` | Ne pas clore sur le seul test de source ; compléter la preuve d'absence d'écriture après refus. |
| SEC-007 et R2-008 : téléchargement payant | Politique de fichiers et garde Code présentes | `tests/Site/Service/Callback/PaymentDownloadFilePolicyTest.php`, `PaymentDownloadServiceTest.php` | Présent ; conserver restrictions et documenter les anciens chemins refusés. |
| SEC-008 et R2-001 : opt-in/out | Confirmation POST et politique de jeton déclarées corrigées | `tests/Site/Service/Callback/OptLinkPolicyTest.php`, `tests/E2E/security.spec.mjs` | Présent ; rattacher preuve GET sans mutation, POST valide, refus et rejeu. |
| SEC-009 : cache de paiement | JSON dans le répertoire temporaire, lecture des anciennes entrées sans instanciation d'objet | `tests/Site/Service/Notification/PaymentNotificationCacheTest.php` | Présent ; les tests couvrent ancien format, corruption, objet sérialisé et expiration. Archivage CI du candidat requis. |
| SEC-011 : valeurs dans les courriels HTML | Décision de Gilles le 2026-12-27 : échapper le HTML saisi par défaut. `MailTemplateValue` appelé dans les deux corps personnalisés | `tests/Site/Service/Notification/MailTemplateValueTest.php` ajouté dans ce lot | Correctif local, CI non exécutée sur ce changement ; [ticket 246](https://github.com/vcmb-cyclo/com_breezingformsng/issues/246) toujours ouvert. Ne clore qu'après revue et CI. |
| SEC-012 / F-14 / F-24 : secrets | [Ticket 247](https://github.com/vcmb-cyclo/com_breezingformsng/issues/247) historiquement fermé sans décision retrouvée ; décision explicite de Gilles le 2026-12-27 : exclure les secrets et préserver ceux de la cible. `PackageSecrets` appliqué à l'export, à la préparation d'import, à sa comparaison et à l'écriture | `tests/Administrator/Service/PackageSecretsTest.php` et `tests/E2E/package-secrets.spec.mjs` ajoutés : colonnes, arbre base64, zones JSON, vieux fichier contenant des secrets, nouveau formulaire et identifiants cibles | Correctif écrit, pas encore validé par CI. Pas de chiffrement au repos ni de nettoyage des anciens fichiers exportés. Aucun contenu secret réel lu. |
| SEC-013 : dossiers d'envoi existants | PR 440 : protection des chemins fixes, `{ff_uploads}` configuré et masque de nom préfixé | `tests/Administrator/Service/UploadFolderReprotectionTest.php`, CI de la PR verte | En attente de fusion et livraison ; chemin installateur sans test dédié de reprotection identifié. Chemins dépendant des soumissions volontairement différés au prochain upload. |
| SEC-014 : titre de formulaire | Déclaré corrigé dans la roadmap de novembre | Rapport historique | Non revérifié exhaustivement dans ce lot ; rattacher une preuve comportementale du candidat avant clôture globale. |
| SEC-015 : formulaire et décompte du téléchargement payant | Déclaré corrigé dans la roadmap ; tests de téléchargement présents | `tests/Site/Service/Callback/PaymentDownloadServiceTest.php` | Preuve en concurrence non établie dans ce lot. |
| SEC-016 : suffixe Mailchimp | Déclaré corrigé dans la roadmap | `tests/Site/Service/Integration/MailchimpClientTest.php` | À rattacher au rapport CI et au parcours plugin activé ; ne pas assimiler un test de politique au chemin complet. |
| SEC-017 et R2-013 : nettoyage installateur | [Ticket 245](https://github.com/vcmb-cyclo/com_breezingformsng/issues/245) : nettoyage limité aux fragments, symlinks non suivis, échecs signalés | `LegacyUploadFolderCleanup`, `tests/Administrator/Service/LegacyUploadFolderCleanupTest.php` | Périmètre du ticket fermé, critères cochés. Preuve de restauration globale G3 distincte. |
| R2-002/003/004/005 : propriété d'élément, chemins, restauration | Déclarés corrigés dans la seconde passe ; garde de code étendue à la restauration | `QuickmodeElementOwnershipTest.php`, `QuickmodeThemePathTest.php`, restauration dans `tests/E2E/security.spec.mjs` | Présents ou historiques ; documenter les cas exacts du candidat. |
| R2-006 : limitation captcha | Stockage/compteur de captcha et garde anti-spam présents | `tests/Site/Service/Security/CaptchaCodeStoreTest.php`, `AntiSpam/SessionAntiSpamGuardTest.php` | Présent ; ne pas extrapoler une limite par session à une protection globale contre le déni de service. |
| R2-009 : signatures | `UploadDirectoryProtection::ensure` dans `SubmissionEngine` | Protection Apache ; rapport historique | nginx reste sans preuve de protection/documentation retrouvée ; exiger une configuration serveur vérifiée ou un stockage hors racine web avant de généraliser la garantie. |
| R2-010/011/014 : LIKE, Dropbox, code mort | Déclarés corrigés dans la seconde passe | Rapport historique | Non revérifiés exhaustivement dans ce lot. |
| R2-015 : bibliothèques embarquées | [Ticket 248](https://github.com/vcmb-cyclo/com_breezingformsng/issues/248) fermé ; [inventaire et décisions](js-libraries-migration-plan.md), avis datés du 2026-12-03, Plupload/mOxie supprimés | `scripts/validate-package.sh` exclut les anciens fichiers | Périmètre réduit terminé selon le ticket. Le scan actuel du ZIP et le SBOM restent des exigences distinctes. |

## Décision SEC-011 et limites du correctif

- Les valeurs `{champ:value}` des corps HTML personnalisés administrateur et mailback sont échappées avec `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8 ; les retours à la ligne restent des `<br/>`.
- Le HTML du modèle écrit par l'administrateur est conservé. Un visiteur qui saisit une balise la verra affichée comme texte, ce qui change volontairement les modèles qui comptaient sur du HTML saisi.
- Aucun opt-in supplémentaire, réglage, traduction, schéma ou donnée enregistrée n'est ajouté. Les corps texte brut restent identiques. Les modèles PHP personnalisés restent sous la responsabilité de leur auteur.
- L'échappement HTML ne valide pas une URL ou un style : ne pas considérer un placeholder dans `href`, `src`, du CSS ou du JavaScript comme sécurisé pour ce contexte. Le correctif borne l'injection de balises/attributs par la saisie ; il ne constitue pas un assainisseur universel de modèles.
- Tests ajoutés : balises lien/image inertes, impossibilité de sortir d'un attribut cité, accents/retours à la ligne, entités littérales, texte brut, valeur vide et placeholders répétés. Ils ne prouvent pas à eux seuls un envoi SMTP complet.

## Ordre de clôture et preuves attendues

Décision SEC-012 du 2026-12-27 : les identifiants Mailchimp, Salesforce et Dropbox stockés dans les
colonnes de formulaire ne voyagent plus. Les réglages Stripe (clé privée, clé publique associée,
secret webhook) et PayPal (comptes associés et jetons, test compris) sont vidés dans l'arbre de l'éditeur
et les zones JSON. À l'import, même ancien, les colonnes d'identifiants sont omises de l'UPDATE et les
champs de paiement récupèrent uniquement les réglages de la cible de même nom et même type, dans
chaque représentation. Un champ nouveau, renommé ou de type différent exige une configuration.
Le stockage en base n'est pas migré et les scripts/modèles personnalisés ne sont pas analysés ni
réécrits. L'information est affichée sur l'import/export avec la clé
`COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_CREDENTIALS_NOTE`, ajoutée dans les huit langues sans placeholder.

| Ordre | Action | Responsable | Preuve de fin |
|---|---|---|---|
| 1 | Terminer PR 440 et contrôler son SHA final | Mainteneur + reviewer | Tous les checks requis verts, revue, fusion ; release séparée si demandée. |
| 2 | Faire valider SEC-011 et ses tests sur une PR dédiée | Mainteneur + reviewer | Code relu, tests CI exécutés, notes alignées ; puis seulement mise à jour/clôture du ticket 246. |
| 3 | Valider SEC-012 selon la décision maintenant écrite | Mainteneur + reviewer | Tests unitaires et parcours import/export sur secrets factices verts en CI ; références de commit et PR ajoutées au dossier de clôture. |
| 4 | Diagnostiquer l'échec navigateur de `main` | Mainteneur | Cause identifiée, correction ciblée si nécessaire, CI du commit corrigé verte. Aucun retry inchangé ne constitue une résolution. |
| 5 | Compléter les preuves comportementales prioritaires | Mainteneur | [249](https://github.com/vcmb-cyclo/com_breezingformsng/issues/249) : validation/stockage/envoi des moteurs réels ; [251](https://github.com/vcmb-cyclo/com_breezingformsng/issues/251) : ACL/CSRF des actions sensibles. [250](https://github.com/vcmb-cyclo/com_breezingformsng/issues/250) diffère la réécriture globale des tests de source : ne pas la réintroduire dans ce lot. |
| 6 | Compléter G1 sur l'archive et G3 sur la restauration | Mainteneur + Gilles | Scan/checksum/SBOM et exceptions du ZIP exact, procédures et preuve de restauration CI, puis décision GO. |

## Règles d'exécution applicables

Les anciens plans mentionnent des commandes locales, PHP 8.3, des créations d'instances et du mobile :
ces mentions ne sont pas des autorisations actuelles. Appliquer `AGENTS.md` : Joomla 6.2, PHP 8.4/8.5,
vérifications uniquement GitHub Actions, mode natif sans compatibilité pour les suites ordinaires.
La série compatibilité CI explicitement nommée est distincte et ne remplace pas le mode natif.
Aucun test local, environnement de remplacement, migration destructive, publication ou fusion n'est
autorisé implicitement par cette checklist. Aucun ticket n'a été modifié pendant ce relevé.

## Checklist finale

- [ ] G1 : archive exacte, inventaire, scans, secrets et exceptions documentés.
- [ ] G2 : scénarios P0 liés à des preuves CI du candidat, limites et skips explicités.
- [ ] G3 : migration, reprise et restauration intégrales démontrées ; checksum et signoff archivés.
- [ ] SEC-011 : correctif de ce lot relu et validé par CI.
- [x] SEC-012 : décision explicite du 2026-12-27 consignée ; ancien statut de ticket non utilisé comme preuve.
- [ ] SEC-012 : exclusion et préservation de la cible validées par CI sur le nouveau correctif.
- [ ] PR 440 fusionnée après CI verte ; protection des anciens dossiers effectivement livrée dans la version annoncée.
- [ ] CI du candidat verte, y compris les parcours navigateur ; décision GO de Gilles.
