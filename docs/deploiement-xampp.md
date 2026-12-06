# Déploiement local de SIGSAS avec XAMPP

## 1. Prérequis

- Windows 10 ou 11.
- XAMPP avec Apache, PHP 8.1+ et MySQL/MariaDB.
- Extension PHP PDO MySQL activée.
- Navigateur récent.

## 2. Déposer le projet

Télécharger le dépôt SIGSAS depuis GitHub ou le cloner :

    git clone https://github.com/keinanmatondo/SIGSAS.git

Placer le dossier dans :

    C:\xampp\htdocs\sigsas

Dans le panneau XAMPP, démarrer Apache et MySQL.

## 3. Créer la base de données

1. Ouvrir http://localhost/phpmyadmin.
2. Choisir l'onglet Importer.
3. Sélectionner le fichier database/schema.sql du projet.
4. Lancer l'importation.
5. Vérifier que la base sigsas contient les tables users, health_zones, health_areas, indicators, reports, report_values et audit_logs.

Le script crée la base si elle n'existe pas.

## 4. Configurer la connexion

1. Copier config/database.example.php.
2. Renommer la copie database.php et la placer dans le même dossier config.
3. Adapter host, port, database, username et password en fonction de XAMPP.

Configuration locale habituelle : hôte 127.0.0.1, port 3306, base sigsas, utilisateur root. Sur une installation réelle, définir un mot de passe MySQL dédié et ne pas utiliser le compte root.

Le fichier config/database.php est ignoré par Git.

## 5. Initialiser l'administrateur

1. Accéder à http://localhost/sigsas/public/install.php.
2. Saisir le nom, l'adresse e-mail et un mot de passe de 12 caractères minimum.
3. Valider la création.
4. Supprimer physiquement le fichier public/install.php du serveur.
5. Se connecter sur http://localhost/sigsas/public/.

L'installateur refuse de créer un second administrateur dès qu'un compte existe, mais il doit tout de même être supprimé après usage.

## 6. Paramétrage initial dans l'application

1. Connecté en administrateur, ouvrir Zones de Santé et créer les Zones suivies.
2. Ouvrir Aires de Santé et rattacher chaque aire à sa Zone.
3. Ouvrir Utilisateurs et créer les comptes coordonnateurs, agents d'aire et lecteurs.
4. Affecter chaque utilisateur au périmètre correspondant.
5. Définir avec les responsables sanitaires la liste des indicateurs et la fréquence de rapport réellement applicable. Les indicateurs inclus dans le SQL sont des exemples de démonstration.

## 7. Vérifications

- Tester une connexion avec l'administrateur.
- Créer une Zone puis une Aire.
- Créer un compte agent d'aire et un compte coordonnateur.
- Se connecter avec l'agent, saisir et soumettre un rapport.
- Se connecter comme coordonnateur, contrôler et valider ou rejeter le rapport.
- Vérifier que l'agent ne voit que les données de son aire.
- Vérifier que le coordonnateur ne voit que les données de sa Zone.

## 8. Déploiement sur un serveur

Ne pas exposer directement XAMPP à Internet. Pour un déploiement réel : utiliser un serveur maintenu, HTTPS obligatoire, compte SQL à privilèges minimaux, pare-feu, sauvegardes chiffrées testées, mises à jour PHP/MySQL, journalisation protégée, politique de conservation des données et audit de sécurité. Configurer le serveur web pour ne servir que le dossier public.

## Dépannage

- Erreur PDO : vérifier que MySQL démarre, que pdo_mysql est activé et que les paramètres config/database.php sont corrects.
- Page blanche : consulter les journaux Apache/PHP et activer temporairement l'affichage des erreurs uniquement en local.
- Erreur 419 : recharger la page pour obtenir un nouveau jeton CSRF.
- Compte installateur déjà créé : supprimer install.php et utiliser la page de connexion.
