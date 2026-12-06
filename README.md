# SIGSAS

**Système informatisé de gestion et de suivi des aires de santé au niveau de la Zone de Santé**

Application web PHP/MySQL pour organiser le suivi multi-Zones de Santé, enregistrer les rapports sanitaires agrégés transmis par les aires, contrôler leur validation et suivre les indicateurs.

## Fonctionnalités de cette version initiale

- Connexion sécurisée et gestion des sessions.
- Comptes avec rôles : administrateur, coordonnateur de Zone, agent d'aire et lecteur.
- Gestion de plusieurs Zones de Santé et de leurs aires de santé.
- Saisie de rapports agrégés par aire et période.
- Soumission, validation et rejet des rapports.
- Tableau de bord et journal d'audit.
- Notifications lors de la soumission, de la validation et du rejet des rapports.
- Export CSV des rapports, limité au périmètre d'accès de l'utilisateur et tracé dans le journal d'audit.
- Suivi de la dernière période échue par Aire de Santé et détection des transmissions en retard.
- Fréquence des rapports configurable par Zone.
- Interface responsive.

> Démonstrateur académique. Ne saisissez aucune donnée nominative de patient. Les indicateurs et circuits doivent être validés par les autorités sanitaires avant usage opérationnel. Un audit de sécurité, HTTPS, sauvegardes testées et politique de gestion des comptes sont indispensables en production.

## Technologies

PHP 8.1+, PDO MySQL, MySQL 8 ou MariaDB 10.4+, Apache, HTML5, CSS3 et JavaScript. Environnement de développement recommandé : XAMPP.

## Installation sous XAMPP

1. Copier le dossier dans C:\xampp\htdocs\sigsas.
2. Démarrer Apache et MySQL.
3. Importer database/schema.sql avec phpMyAdmin.
4. Copier config/database.example.php en config/database.php et renseigner la connexion.
5. Ouvrir http://localhost/sigsas/public/install.php et créer le compte administrateur initial.
6. Supprimer impérativement public/install.php.
7. Ouvrir http://localhost/sigsas/public/.

Guide détaillé : docs/deploiement-xampp.md. Guide opérateur : docs/manuel-utilisateur.md.

## Arborescence

    app/                  Initialisation PDO, sessions et fonctions de sécurité
    config/               Configuration locale de la base
    database/             Schéma SQL et indicateurs de départ
    docs/                 Installation et manuel utilisateur
    public/               Point d'entrée web et ressources accessibles par Apache

## Principes de sécurité

- Mots de passe traités avec password_hash() / password_verify().
- Identifiant de session renouvelé à la connexion.
- Cookies de session HttpOnly et SameSite.
- Requêtes paramétrées PDO et échappement HTML.
- Jeton CSRF pour les opérations qui modifient les données.
- Vérification des rôles et du périmètre Zone/Aire côté serveur.
- Journalisation des actions administratives et de validation.
- Le fichier config/database.php est exclu du dépôt.

## État du projet

Cette version est un socle fonctionnel de démonstration. Les exports CSV de travail sont disponibles. Le suivi des retards couvre actuellement les fréquences hebdomadaire, mensuelle et trimestrielle, sans rappel automatique ni délai de grâce. Les exports officiels avec modèles institutionnels, rappels automatiques, imports Excel, synchronisation hors ligne multi-appareils et indicateurs sanitaires personnalisés nécessitent des ateliers de validation et des développements complémentaires.

## Licence

Projet académique SIGSAS. Aucune licence de réutilisation n'est accordée pour le moment.
