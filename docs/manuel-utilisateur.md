# Manuel d'utilisation de SIGSAS

## 1. Présentation

SIGSAS organise la collecte et le suivi des informations sanitaires agrégées produites par les aires de santé et transmises à leur Zone de Santé. L'application distingue la saisie du rapport, sa soumission et sa validation.

Ne saisissez aucune identité de patient, adresse personnelle, numéro de téléphone de patient ou donnée médicale individuelle. Les indicateurs de cette version sont des exemples et doivent être validés par les responsables sanitaires.

## 2. Rôles

- Administrateur : crée les Zones, les Aires et les comptes ; consulte l'ensemble des données.
- Coordonnateur de Zone : gère les aires de son périmètre et examine les rapports soumis à sa Zone.
- Agent d'aire : saisit et transmet les rapports de son aire.
- Lecteur : consulte les données accessibles ; ne crée ni ne valide les rapports.

Les autorisations sont vérifiées côté serveur. Le fait de connaître l'adresse d'une page ne donne pas le droit d'y accéder.

## 3. Connexion et déconnexion

1. Ouvrir l'adresse de SIGSAS fournie par l'administrateur.
2. Saisir son adresse e-mail et son mot de passe.
3. Cliquer sur Se connecter.
4. Pour quitter l'application, utiliser Déconnexion dans le menu latéral.

Ne partagez jamais votre mot de passe. En cas de départ d'un agent, l'administrateur doit désactiver son compte.

## 4. Préparation par l'administrateur

1. Créer chaque Zone de Santé avec un code unique, un nom, sa province et son territoire.
2. Choisir la fréquence de transmission.
3. Ajouter les aires de santé dans la Zone correspondante.
4. Créer les comptes des coordonnateurs, agents et lecteurs.
5. Associer chaque utilisateur à son périmètre.

## 5. Saisie d'un rapport

1. Se connecter avec un compte autorisé à saisir.
2. Ouvrir Nouveau rapport.
3. Sélectionner l'aire de santé et la période de début et de fin.
4. Saisir les totaux pour les indicateurs affichés. Utiliser zéro lorsque la valeur est réellement nulle ; ne pas inventer de chiffre pour une donnée inconnue.
5. Ajouter une observation générale si nécessaire, sans inscrire de donnée nominative.
6. Cliquer sur Enregistrer le brouillon.

Le rapport est conservé avec le statut Brouillon.

## 6. Soumettre un rapport

1. Ouvrir Rapports sanitaires.
2. Retrouver le brouillon concerné.
3. Cliquer sur Soumettre.

Le statut passe à Soumis. Le rapport apparaît dans la file de contrôle de la Zone de Santé.

## 7. Vérification par la Zone

Le coordonnateur ouvre Rapports sanitaires et examine les rapports au statut Soumis.

- Valider si les informations sont cohérentes et complètes.
- Rejeter si une correction est nécessaire. Un commentaire est obligatoire lors du rejet.

Un rapport rejeté peut être corrigé puis soumis à nouveau par un utilisateur autorisé de l'aire concernée.

## 8. Tableau de bord

Le tableau de bord présente le nombre de Zones et d'Aires accessibles à l'utilisateur, ainsi que la répartition des rapports par statut. Les dernières transmissions sont également visibles.

Les chiffres dépendent du périmètre d'autorisation du compte connecté.

## 9. Notifications

Le menu Notifications affiche les événements liés aux rapports de votre périmètre.

- Lorsqu'un rapport est soumis, les coordonnateurs actifs de la Zone concernée reçoivent une notification.
- Après validation ou rejet, l'auteur du rapport reçoit une notification.
- Une notification peut être marquée comme lue individuellement ou toutes les notifications peuvent être marquées comme lues.
- Le nombre de notifications non lues apparaît dans le menu.

## 10. Exporter les rapports

1. Ouvrir Rapports sanitaires.
2. Cliquer sur Exporter en CSV.
3. Enregistrer le fichier proposé par le navigateur.
4. Ouvrir le fichier avec un tableur compatible CSV, par exemple LibreOffice Calc ou Microsoft Excel.

L'export respecte le périmètre du compte connecté : un agent d'aire exporte les rapports de son aire, un coordonnateur ceux de sa Zone, un lecteur ceux de son périmètre et l'administrateur l'ensemble des rapports. Les données sont présentées sur une ligne par indicateur. L'export est enregistré dans le journal d'audit.

## 11. Suivi des transmissions et retards

1. Ouvrir le menu **Suivi des transmissions**.
2. Consulter la dernière période échue affichée pour chaque Aire de Santé accessible.
3. Vérifier le statut : validé, soumis, brouillon, à corriger ou en retard.
4. Cliquer sur **Voir** pour ouvrir le rapport associé lorsqu'il existe.

La période est calculée automatiquement selon la fréquence de la Zone de Santé : semaine civile (lundi à dimanche), mois civil ou trimestre civil. Un rapport est signalé comme transmis en retard lorsque sa date de soumission est postérieure à la fin de la période. Un rapport absent, encore en brouillon ou rejeté après la clôture de la période est signalé comme en retard.

Cette première version contrôle uniquement la dernière période échue. Elle n'envoie pas encore de rappel automatique et n'applique aucun délai de grâce. Les fréquences autres que hebdomadaire, mensuelle et trimestrielle nécessitent une règle de calcul complémentaire.

## 12. Bonnes pratiques

- Respecter la périodicité décidée par la Zone de Santé.
- Vérifier les totaux avant de soumettre.
- Ne jamais partager un compte entre plusieurs personnes.
- Fermer sa session après utilisation sur un poste partagé.
- Signaler rapidement toute erreur ou tout accès inhabituel à l'administrateur.
- Faire des sauvegardes régulières de la base et tester leur restauration.
