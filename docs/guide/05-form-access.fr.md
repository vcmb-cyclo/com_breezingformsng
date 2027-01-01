# Accès aux formulaires et protection anti-spam

[English](05-form-access.md)

## Réserver un formulaire aux utilisateurs connectés

Dans **Général**, choisis le niveau d’accès **Enregistré** pour ce formulaire, enregistre puis vérifie le lien en navigation privée. Les autres formulaires de la catégorie publique gardent leurs réglages. Le visiteur doit satisfaire les niveaux d’accès du formulaire et de toutes ses catégories. Dépublie le formulaire pour le fermer à tous sur le site.

## Choisir les points d’entrée

Règle **Accès direct au formulaire** dans les options de la catégorie ou dans **Général** sur le formulaire.

| Choix | Effet |
| --- | --- |
| Hérité | Reprend le premier mode explicite en remontant les catégories. À défaut, l’accès direct est autorisé. |
| Menu uniquement | Exige un lien de menu BreezingForms accessible et associé à ce formulaire. |
| Intégration uniquement | Accepte aussi une intégration dans un module, un article ou une vue ContentBuilder. |
| Accès direct autorisé | Accepte une URL autonome si la publication et les niveaux d’accès le permettent. |

Un mode explicite sur le formulaire remplace celui de la catégorie. Masquer un lien laisse son URL utilisable. **Menu uniquement** accepte encore l’URL copiée d’un lien de menu autorisé. Pour exclure les visiteurs anonymes, restreins le niveau d’accès.

## Vérifier les droits

Un administrateur du composant peut déplier **Permissions**, rechercher un groupe et lire les droits calculés. Le dépôt de fichiers et le paiement concernent la saisie. La consultation, l’export et la suppression concernent les réponses enregistrées. Leur export et leur suppression exigent aussi le droit de consultation. Vérifie séparément les droits des vues ContentBuilder.

Lors d’un transfert, vérifie les groupes, les niveaux d’accès et les catégories protégées sur le site cible. Corrige les correspondances manquantes signalées à l’import avant de recommencer.

## Limiter les envois automatisés

Dans les réglages avancés, active le honeypot. Le formulaire contient alors un champ invisible. Si un robot le remplit, BF refuse l’envoi. Un robot qui laisse ce champ vide peut encore envoyer le formulaire.

Ajuste le temps minimal de remplissage et le plafond horaire. Zéro désactive la limite correspondante. Le plafond s’applique par formulaire et par session, et aussi par adresse IP pour les visiteurs anonymes. Plusieurs personnes sur le même réseau peuvent donc partager ce quota.

Le champ **Honeypot - Réponse personnalisée** est facultatif. Laisse-le vide pour conserver l’avertissement ou indique un texte court comme « Message envoyé. ». Ce texte remplace l’avertissement uniquement si le champ piège est rempli. Aucun enregistrement ni courriel n’est créé. En cas de remplissage automatique indésirable, une personne peut donc croire que son message a été transmis.

Pour un formulaire peu utilisé qui reçoit un envoi automatisé par minute, essaie 10 envois par heure en préproduction. Vérifie les envois légitimes répétés. Dans **Maintenance**, à droite d’**Audit**, la tuile **Anti-spam** indique les tentatives bloquées sur les dernières 24 h, les 7 et les 30 derniers jours. Ces périodes se chevauchent et incluent les tentatives répétées. Après une mise à jour, les totaux se limitent à l’historique disponible.
