# Authentification et sécurité des accès

## Composants

- public/index.php : reçoit les requêtes de connexion, de déconnexion et les actions métier.
- public/install.php : crée le premier compte administrateur si aucun utilisateur n'existe.
- app/bootstrap.php : ouvre PDO, configure la session, expose les contrôles CSRF, les contrôles de rôle et les fonctions d'audit.
- config/database.php : paramètres locaux de connexion SQL. Ce fichier n'est pas versionné.
- database/schema.sql : table users et tables métiers associées.

## Flux de connexion

1. Le navigateur demande public/index.php?page=login.
2. Le serveur génère un jeton CSRF conservé dans la session et l'inclut dans le formulaire.
3. Le navigateur transmet l'e-mail, le mot de passe et le jeton CSRF en POST.
4. Le serveur vérifie le jeton, recherche un compte actif par e-mail avec une requête PDO paramétrée.
5. password_verify compare le mot de passe soumis au hash enregistré en base.
6. En cas de succès, PHP régénère l'identifiant de session, enregistre les informations non sensibles du compte dans $_SESSION, met à jour last_login_at et journalise la connexion.
7. Le navigateur conserve uniquement le cookie de session ; les pages suivantes utilisent cette session.

## Traitement des identifiants

Le mot de passe en clair n'est ni conservé en base ni placé dans la session. L'installateur et la création de comptes utilisent password_hash avec PASSWORD_DEFAULT. La connexion utilise password_verify. Le champ password_hash est retiré des données de compte avant leur stockage dans la session.

Le fichier de configuration SQL contient des secrets locaux : ne pas le commiter, ne pas l'envoyer dans une capture d'écran et ne pas le placer dans un dossier public.

## Jetons et sessions

Cette version n'utilise pas de JWT ni de jeton d'accès bearer. Elle utilise une session PHP côté serveur et un cookie de session contenant un identifiant opaque. Le cookie est configuré avec HttpOnly et SameSite=Lax ; l'attribut Secure est activé lorsque la requête est servie en HTTPS.

Le jeton CSRF est un nonce aléatoire conservé dans la session et ajouté aux formulaires POST. Le serveur le compare avec hash_equals. Ce jeton protège les formulaires contre les soumissions intersites ; il ne remplace pas l'identifiant de session et n'est pas un jeton d'authentification.

À la déconnexion, la session côté serveur est vidée et son identifiant est renouvelé.

## Autorisation

Après authentification, chaque action protégée vérifie le rôle requis. Les coordonnateurs sont limités à leur Zone ; les agents sont limités à leur aire. Les contrôles sont effectués côté serveur avant les requêtes de lecture ou de modification.

## Limites et recommandations avant production

- Ajouter une limitation de tentatives de connexion et une politique de verrouillage progressive.
- Ajouter une procédure de réinitialisation des mots de passe sécurisée.
- Imposer HTTPS en production et vérifier que Secure est actif.
- Configurer les paramètres de session PHP pour réduire sa durée d'inactivité et sa durée de vie absolue.
- Auditer les contrôles de périmètre et les règles métiers avec des tests automatisés.
- Envisager une authentification multifacteur pour les comptes privilégiés.
- Protéger, sauvegarder et faire tourner les secrets de base de données.
- Ajouter une politique de conservation et de purge des journaux.
