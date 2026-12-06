<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$usersCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $usersCount === 0) {
    verify_csrf();
    $name = trim((string)($_POST['full_name'] ?? ''));
    $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');
    if ($name === '' || !$email || strlen($password) < 12) {
        $message = 'Nom, e-mail valide et mot de passe d’au moins 12 caractères requis.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO users(full_name,email,password_hash,role) VALUES(?,?,?,?)');
        $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),'admin']);
        $newId = (int)$pdo->lastInsertId();
        audit($pdo,$newId,'initial_admin_created','user',$newId);
        $usersCount = 1;
        $message = 'Compte administrateur créé. Supprimez public/install.php avant de continuer.';
    }
}
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation SIGSAS</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth-page"><main class="auth-card">
<div class="brand-mark">S</div><p class="eyebrow">Configuration initiale</p><h1>Créer l’administrateur</h1>
<?php if ($message): ?><div class="notice"><?= e($message) ?></div><?php endif; ?>
<?php if ($usersCount > 0): ?>
<p>Un compte existe déjà. L'installation initiale est désactivée.</p><a class="button" href="index.php?page=login">Connexion</a>
<?php else: ?>
<form method="post">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<label>Nom complet<input name="full_name" maxlength="150" required></label>
<label>Adresse e-mail<input type="email" name="email" maxlength="190" required></label>
<label>Mot de passe (12 caractères minimum)<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
<button class="button" type="submit">Créer le compte administrateur</button>
</form>
<?php endif; ?>
</main></body></html>
