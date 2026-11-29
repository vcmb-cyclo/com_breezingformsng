# Moteur d'integrations BFNG — proposition d'architecture (phase 1)

## Decision

BFNG doit introduire un moteur d'integrations asynchrone, persistant et
independant des plugins historiques `breezingforms_addons`. Il reutilisera le
cycle de soumission existant. L'Integrator SQL historique reste distinct; les
plugins Dropbox, Mailchimp et Salesforce migreront progressivement vers le
nouveau moteur.

La premiere livraison comportera le moteur, le connecteur Webhook et une tache
Joomla Scheduler. Les traitements externes ne seront jamais executes dans la
requete HTTP de soumission. Une soumission valide et effectivement enregistree
reste donc un succes meme si une destination externe est indisponible.

## Etat actuel constate

- Le point d'entree de soumission est
  `Site\\Service\\Submission\\SubmissionEngine::submit()`.
- Une soumission est enregistree dans `#__facileforms_records`, avec ses
  valeurs dans `#__facileforms_subrecords`; l'ecriture est deleguee a
  `ExportEngine::logToDatabase()`.
- `onBreezingformsngAfterSubmit` est deja diffuse apres l'enregistrement,
  notifications comprises. Les plugins Mailchimp et Salesforce y sont abonnes;
  `onBreezingformsngSubmissionArtifacts` est utilise par Dropbox.
- Ces evenements sont des contrats legacy utiles aux extensions existantes,
  mais ils sont trop tardifs pour garantir une outbox atomique. Ils resteront
  inchanges.
- Le composant fournit deja DI Joomla dans `services/provider.php`, des
  controleurs MVC admin avec ACL/CSRF, et des migrations SQL Joomla versionnees
  completees par `Administrator\\Service\\Migration`.

## Composants proposes

```text
SubmissionEngine
  | (meme transaction que le record)
  v
IntegrationEventFactory -> OutboxRepository -> #__facileforms_integration_events
                                           |
Joomla Scheduler task ---------------------+
                                           v
                                     OutboxWorker
                              +------------+-------------+
                              v                          v
                       ActionRepository          ConnectorRegistry
                              |                          |
                              +--> ActionExecutor <------+--> WebhookConnector
                                        |                        |
                                        v                        v
                             ExecutionRepository       HTTP client protege
                                        |
                                        v
                          #__facileforms_integration_executions
```

### Domaine

Les nouvelles classes residront sous
`components/com_breezingformsng/src/Service/Integration/` (services de domaine
et connecteurs livrables) et `.../Event/` (evenements normalises immuables).
Les repositories et services admin residront dans la zone `Administrator`.
Elles seront enregistrees dans le provider existant, sans acces global au CMS
hors adaptateurs explicites.

- `IntegrationEvent` : valeur immuable normalisee (`id`, `name`, `occurredAt`,
  `schemaVersion`, `form`, `submission`, `metadata`, `sensitiveFields`).
- `IntegrationEventFactory` : traduit les structures historiques de la
  soumission en donnees independantes de leurs index internes.
- `OutboxRepository` : cree et verrouille les evenements, planifie les reprises
  et applique l'idempotence.
- `ActionRepository` : selectionne les actions actives du formulaire pour le
  type d'evenement et leur ordre; les conditions sont volontairement limitees
  a une expression declarative allowlistee, jamais a du PHP stocke.
- `ActionExecutor` : execute chaque action dans son propre essai et continue
  apres un echec independant.
- `ConnectorRegistry` : decouvre les connecteurs via le groupe de plugins
  Joomla `breezingforms_integrations`; le coeur ne contient pas de liste de
  connecteurs.
- `ConnectorInterface` : contrat minimal de metadonnees, schema de
  configuration, capacites et `execute(IntegrationExecutionContext):
  ConnectorResult`.
- `ExecutionLogger` : persiste les resultats techniques limites et purges de
  secrets/donnees de formulaire.

Les events publics v1 sont `form.submitted`, `form.validated`, `form.updated`
et `form.deleted`. Seul `form.submitted` est branche dans la premiere livraison.
Les trois autres sont declares par le contrat, mais ne seront emis qu'au terme
de la validation de leurs points d'ecriture respectifs, afin d'eviter tout
evenement mensonger.

## Outbox et reprise

L'insertion de `form.submitted` se fera dans la transaction qui ecrit le record
et ses sous-records. Si cette transaction ne peut pas etre etendue de facon
sure dans le code existant, la livraison s'arrete avant d'activer le webhook :
un listener `AfterSubmit` ne serait pas une implementation fiable de l'outbox.

Chaque evenement a un UUID v4 et une cle d'idempotence unique
`(event_name, form_id, submission_id, schema_version)`. Le worker reclame les
lignes `pending`/`retry` avec une mise a jour conditionnelle atomique et un
lease `locked_until`; il remet les leases expires en attente. Les statuts sont
`pending`, `processing`, `success`, `failed` et `discarded`. Les erreurs
transitoires suivent un backoff exponentiel borne; les erreurs de configuration
et reponses HTTP 4xx hors 408/429 sont permanentes. Une relance manuelle cree
une nouvelle execution pour le meme evenement et la meme action, jamais une
nouvelle soumission.

Le Scheduler est le transport officiel. Un traitement CLI ponctuel est prevu
pour les installations qui ne peuvent pas programmer Joomla; aucune execution
synchrone par defaut n'est retenue.

## Tables nouvelles

Les tables seront ajoutees par un fichier SQL additif dans
`administrator/components/com_breezingformsng/sql/updates/mysql/`, puis, si
necessaire, une migration complementaire enregistree. Aucune table existante
ne sera modifiee.

- `#__facileforms_integration_actions` : action, `form_id`, `connector_id`,
  `event_name`, `published`, `ordering`, `conditions_json`,
  `configuration_json`, dates/auteurs. Index `(form_id,event_name,published,ordering)`.
- `#__facileforms_integration_events` : UUID, event, version du schema,
  formulaire/soumission, payload JSON filtre, etat, tentatives, prochaine date,
  lease, derniere erreur codee. Index de worker et cle unique d'idempotence.
- `#__facileforms_integration_executions` : event/action, tentative, statut,
  debut/fin, code HTTP, categorie d'erreur et message nettoye. Index
  `(event_id, action_id, attempt)` unique.

Les secrets de connecteur sont chiffres avec le service de cryptographie Joomla
avant stockage. Ils ne figurent ni dans les payloads, ni dans les logs, ni dans
les exports admin. La configuration affiche un marqueur « conserve » lors d'une
modification sans nouveau secret.

## Webhook v1

`WebhookConnector` n'accepte que HTTPS, POST et JSON. Son schema de
configuration contient URL, en-tetes allowlistes, selection explicite de
champs, champs sensibles exclus, timeout borne et secret HMAC optionnel.

Avant chaque connexion, `WebhookUrlPolicy` valide URL et port, resout le nom,
et refuse les adresses boucle locale, privees, link-local, multicast, reservees
et toute resolution contenant une adresse interdite. Le client desactive les
redirections automatiques; chaque redirection HTTPS autorisee est revalidee et
leur nombre est borne. TLS est toujours verifie. La taille JSON est plafonnee;
les en-tetes sont des noms token RFC et valeurs sans CR/LF. Les reponses 2xx
sont des succes; le reste est classe pour la politique de retry.

Le corps v1, apres filtrage, est :

```json
{
  "schema_version": "1.0",
  "event_id": "uuid",
  "event": "form.submitted",
  "timestamp": "2026-11-29T10:30:00Z",
  "source": "BreezingForms NG",
  "form": {"id": 12, "name": "Contact"},
  "submission": {"id": 1542, "fields": {"name": "Jean"}},
  "metadata": {}
}
```

La signature est `X-BFNG-Signature: sha256=<hex HMAC-SHA-256 du corps exact>`;
`X-BFNG-Event-Id` porte la cle d'idempotence de destination. Les champs non
selectionnes, marques sensibles, fichiers et donnees personnelles marquees
confidentielles sont exclus par defaut.

## Administration et ACL

Un sous-menu « Integrations » regroupera les actions, les connecteurs
decouverts et les executions. Les droits existants sont reutilises :
`core.manage` pour consulter, `core.create`/`core.edit` pour configurer,
`core.edit.state` pour activer, `core.delete` pour supprimer et relancer. Tous
les endpoints de test, activation et relance exigent ACL et CSRF. Le test de
connexion passe par la meme politique SSRF et le meme connecteur que le worker;
il ne persiste pas une soumission reelle.

## Compatibilite et migration des connecteurs existants

Dropbox, Mailchimp et Salesforce deviendront des implementations de
`ConnectorInterface`. Chaque migration conservera les champs de configuration
existants et leur semantique; une migration de donnees additive creera une
action equivalente pour chaque formulaire configure. L'ancien plugin reste
actif tant que la migration n'est pas verifiee, puis est desactive sans
supprimer ses donnees. Une cle d'idempotence partagee evite le double envoi
pendant ce basculement.

L'ordre de livraison est : contrats/test unitaire, schema/outbox, point
transactionnel `form.submitted`, registry/plugin Webhook et worker Scheduler,
migration un connecteur a la fois (Dropbox, Mailchimp, Salesforce), admin,
puis tests d'integration et documentation. Les connecteurs ne seront pas
reconstruits simultanement : chacun doit avoir une matrice de non-regression et
une reprise documentee avant de passer au suivant.

Les tests couvriront notamment transaction/outbox, filtrage normalise,
multi-actions et isolation, discovery/activation, HMAC, SSRF y compris
re-resolution DNS, erreurs HTTP et timeout, retries/lease/idempotence, ACL/CSRF
et migrations fresh-install/update/reinstall. Un serveur HTTP local sera
utilise; aucun compte tiers n'est requis.
