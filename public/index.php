<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/notifications.php';

$page = (string)($_GET['page'] ?? (current_user() ? 'dashboard' : 'login'));
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    try {
        verify_csrf();

        if ($action === 'login') {
            $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
            $password = (string)($_POST['password'] ?? '');
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email=? AND active=1 LIMIT 1');
            $stmt->execute([$email ?: '']);
            $account = $stmt->fetch();
            if (!$account || !password_verify($password, $account['password_hash'])) {
                flash('Identifiants incorrects ou compte désactivé.', 'error');
                redirect('index.php?page=login');
            }
            session_regenerate_id(true);
            unset($account['password_hash']);
            $_SESSION['user'] = $account;
            $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$account['id']]);
            audit($pdo,(int)$account['id'],'login','user',(int)$account['id']);
            redirect('index.php?page=dashboard');
        }

        $user = require_login();

        if ($action === 'logout') {
            audit($pdo,(int)$user['id'],'logout','user',(int)$user['id']);
            $_SESSION = [];
            session_regenerate_id(true);
            flash('Vous êtes déconnecté.');
            redirect('index.php?page=login');
        }

        if ($action === 'mark_notification_read') {
            $notificationId = (int)($_POST['notification_id'] ?? 0);
            $stmt = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?');
            $stmt->execute([$notificationId, $user['id']]);
            flash('Notification marquée comme lue.');
            redirect('index.php?page=notifications');
        }

        if ($action === 'mark_all_notifications_read') {
            $stmt = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0');
            $stmt->execute([$user['id']]);
            flash('Toutes les notifications ont été marquées comme lues.');
            redirect('index.php?page=notifications');
        }

        if ($action === 'create_zone') {
            require_role(['admin']);
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            $province = trim((string)($_POST['province'] ?? ''));
            $territory = trim((string)($_POST['territory'] ?? ''));
            $frequencyId = (int)($_POST['frequency_id'] ?? 0);
            if ($code === '' || $name === '' || $frequencyId < 1) {
                throw new RuntimeException('Code, nom et fréquence sont obligatoires.');
            }
            $stmt = $pdo->prepare('INSERT INTO health_zones(code,name,province,territory,frequency_id) VALUES(?,?,?,?,?)');
            $stmt->execute([$code,$name,$province ?: null,$territory ?: null,$frequencyId]);
            audit($pdo,(int)$user['id'],'zone_created','health_zone',(int)$pdo->lastInsertId(),$code);
            flash('Zone de Santé enregistrée.');
            redirect('index.php?page=zones');
        }

        if ($action === 'create_area') {
            require_role(['admin','coordinator']);
            $zoneId = (int)($_POST['zone_id'] ?? 0);
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            if (!can_access_zone($user,$zoneId) || $code === '' || $name === '') {
                throw new RuntimeException('Données invalides ou Zone non autorisée.');
            }
            $stmt = $pdo->prepare('INSERT INTO health_areas(zone_id,code,name,address,contact_person,phone) VALUES(?,?,?,?,?,?)');
            $stmt->execute([$zoneId,$code,$name,trim((string)($_POST['address'] ?? '')) ?: null,
                trim((string)($_POST['contact_person'] ?? '')) ?: null,trim((string)($_POST['phone'] ?? '')) ?: null]);
            audit($pdo,(int)$user['id'],'area_created','health_area',(int)$pdo->lastInsertId(),$code);
            flash('Aire de Santé enregistrée.');
            redirect('index.php?page=areas');
        }

        if ($action === 'create_user') {
            require_role(['admin']);
            $name = trim((string)($_POST['full_name'] ?? ''));
            $email = filter_var(trim((string)($_POST['email'] ?? '')),FILTER_VALIDATE_EMAIL);
            $password = (string)($_POST['password'] ?? '');
            $role = (string)($_POST['role'] ?? '');
            $zoneId = (int)($_POST['zone_id'] ?? 0) ?: null;
            $areaId = (int)($_POST['area_id'] ?? 0) ?: null;
            if ($name === '' || !$email || strlen($password) < 12 || !in_array($role,['admin','coordinator','area_agent','reader'],true)) {
                throw new RuntimeException('Vérifiez les champs et utilisez un mot de passe de 12 caractères minimum.');
            }
            if ($role === 'coordinator' && !$zoneId) throw new RuntimeException('Un coordonnateur doit être rattaché à une Zone.');
            if ($role === 'area_agent' && !$areaId) throw new RuntimeException('Un agent doit être rattaché à une Aire.');
            if ($areaId) {
                $a = $pdo->prepare('SELECT zone_id FROM health_areas WHERE id=?');
                $a->execute([$areaId]);
                $areaZone = $a->fetchColumn();
                if ($areaZone === false || ($zoneId && (int)$areaZone !== $zoneId)) throw new RuntimeException('Aire et Zone incompatibles.');
                $zoneId = (int)$areaZone;
            }
            $stmt = $pdo->prepare('INSERT INTO users(zone_id,area_id,full_name,email,password_hash,role) VALUES(?,?,?,?,?,?)');
            $stmt->execute([$zoneId,$areaId,$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);
            audit($pdo,(int)$user['id'],'user_created','user',(int)$pdo->lastInsertId(),$email);
            flash('Compte utilisateur créé.');
            redirect('index.php?page=users');
        }

        if ($action === 'save_report') {
            require_role(['admin','coordinator','area_agent']);
            $areaId = (int)($_POST['area_id'] ?? 0);
            if (!$areaId || !can_access_area($user,$areaId,$pdo)) throw new RuntimeException('Aire non autorisée.');
            $start = (string)($_POST['period_start'] ?? '');
            $end = (string)($_POST['period_end'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$end) || $end < $start) {
                throw new RuntimeException('Période invalide.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT id,status,created_by FROM reports WHERE area_id=? AND period_start=? AND period_end=?");
            $stmt->execute([$areaId,$start,$end]);
            $existing = $stmt->fetch();
            if ($existing && !in_array($existing['status'],['draft','rejected'],true)) {
                throw new RuntimeException('Un rapport soumis ou validé existe déjà pour cette période.');
            }
            if ($existing) {
                $reportId = (int)$existing['id'];
                $pdo->prepare("UPDATE reports SET status='draft',summary_note=?,created_by=?,reviewed_by=NULL,reviewed_at=NULL,review_comment=NULL WHERE id=?")
                    ->execute([trim((string)($_POST['summary_note'] ?? '')) ?: null,$user['id'],$reportId]);
                $pdo->prepare('DELETE FROM report_values WHERE report_id=?')->execute([$reportId]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO reports(area_id,period_start,period_end,status,summary_note,created_by) VALUES(?,?,?,'draft',?,?)");
                $stmt->execute([$areaId,$start,$end,trim((string)($_POST['summary_note'] ?? '')) ?: null,$user['id']]);
                $reportId = (int)$pdo->lastInsertId();
            }
            $valueStmt = $pdo->prepare('INSERT INTO report_values(report_id,indicator_id,numeric_value,note) VALUES(?,?,?,?)');
            $indicatorCheck = $pdo->prepare('SELECT COUNT(*) FROM indicators WHERE id=? AND active=1');
            foreach (($_POST['values'] ?? []) as $indicatorId => $rawValue) {
                $indicatorId = (int)$indicatorId;
                $value = filter_var($rawValue,FILTER_VALIDATE_FLOAT);
                if ($value === false || $value < 0) throw new RuntimeException('Valeur d’indicateur invalide.');
                $indicatorCheck->execute([$indicatorId]);
                if ((int)$indicatorCheck->fetchColumn() !== 1) throw new RuntimeException('Indicateur non autorisé.');
                $valueStmt->execute([$reportId,$indicatorId,$value,null]);
            }
            $pdo->commit();
            audit($pdo,(int)$user['id'],'report_saved','report',$reportId);
            flash('Rapport enregistré en brouillon. Vous pouvez ensuite le soumettre.');
            redirect('index.php?page=reports');
        }

        if ($action === 'submit_report') {
            require_role(['admin','coordinator','area_agent']);
            $reportId = (int)($_POST['report_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT r.*,a.id AS aid,a.zone_id,a.name AS area_name FROM reports r JOIN health_areas a ON a.id=r.area_id WHERE r.id=?');
            $stmt->execute([$reportId]);
            $report = $stmt->fetch();
            if (!$report || !can_access_area($user,(int)$report['area_id'],$pdo) ||
                !in_array($report['status'],['draft','rejected'],true)) throw new RuntimeException('Rapport non disponible pour soumission.');
            $pdo->prepare("UPDATE reports SET status='submitted',submitted_at=NOW(),review_comment=NULL WHERE id=?")->execute([$reportId]);
            notify_zone_coordinators($pdo,(int)$report['zone_id'],$reportId,(string)$report['area_name']);
            audit($pdo,(int)$user['id'],'report_submitted','report',$reportId);
            flash('Rapport transmis à la Zone de Santé.');
            redirect('index.php?page=reports');
        }

        if ($action === 'review_report') {
            require_role(['admin','coordinator']);
            $reportId = (int)($_POST['report_id'] ?? 0);
            $decision = (string)($_POST['decision'] ?? '');
            $comment = trim((string)($_POST['review_comment'] ?? ''));
            if (!in_array($decision,['validated','rejected'],true) || ($decision === 'rejected' && $comment === '')) {
                throw new RuntimeException('Ajoutez un commentaire obligatoire en cas de rejet.');
            }
            $stmt = $pdo->prepare('SELECT r.area_id,r.created_by,a.zone_id FROM reports r JOIN health_areas a ON a.id=r.area_id WHERE r.id=?');
            $stmt->execute([$reportId]);
            $record = $stmt->fetch();
            if (!$record || !can_access_zone($user,(int)$record['zone_id'])) throw new RuntimeException('Rapport hors de votre périmètre.');
            $update = $pdo->prepare('UPDATE reports SET status=?,reviewed_by=?,reviewed_at=NOW(),review_comment=? WHERE id=? AND status=?');
            $update->execute([$decision,$user['id'],$comment ?: null,$reportId,'submitted']);
            if ($update->rowCount() !== 1) throw new RuntimeException('Ce rapport a déjà été traité ou n’est plus en attente.');
            notify_report_author($pdo,$reportId,(int)$record['created_by'],$decision,$comment ?: null);
            audit($pdo,(int)$user['id'],'report_'.$decision,'report',$reportId,$comment);
            flash($decision === 'validated' ? 'Rapport validé.' : 'Rapport rejeté.');
            redirect('index.php?page=reports');
        }

        throw new RuntimeException('Action non reconnue.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('SIGSAS action error: '.$exception->getMessage());
        flash($exception instanceof PDOException ? 'Opération impossible. Vérifiez les données saisies et les contraintes.' : $exception->getMessage(),'error');
        redirect('index.php?page=' . ($page === 'login' ? 'login' : 'dashboard'));
    }
}

function page_header(string $title, ?array $user): void {
    global $pdo;
    $flash = take_flash();
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>'.e($title).' — SIGSAS</title><link rel="stylesheet" href="assets/style.css"></head><body>';
    if ($user) {
        echo '<aside class="sidebar"><a class="logo" href="index.php">SIGSAS</a><p class="side-caption">Suivi sanitaire</p><nav>';
        $unreadStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
        $unreadStmt->execute([(int)$user['id']]);
        $unreadCount = (int)$unreadStmt->fetchColumn();
        echo '<a href="index.php?page=dashboard">Tableau de bord</a><a href="index.php?page=reports">Rapports</a><a href="index.php?page=monitoring">Suivi des transmissions</a>';
        echo '<a href="index.php?page=notifications">Notifications'.($unreadCount > 0 ? ' ('.$unreadCount.')' : '').'</a>';
        if (in_array($user['role'],['admin','coordinator'],true)) echo '<a href="index.php?page=areas">Aires de Santé</a>';
        if ($user['role']==='admin') echo '<a href="index.php?page=zones">Zones de Santé</a><a href="index.php?page=users">Utilisateurs</a><a href="index.php?page=audit">Journal d’audit</a>';
        echo '</nav><div class="side-user"><strong>'.e($user['full_name']).'</strong><span>'.e(role_label($user['role'])).'</span>';
        echo '<form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="logout"><button class="link-button" type="submit">Déconnexion</button></form></div></aside>';
        echo '<main class="main"><header class="topbar"><span>Plateforme de gestion des aires de santé</span><span class="role-chip">'.e(role_label($user['role'])).'</span></header>';
    }
    if ($flash) echo '<div class="flash '.e($flash['type']).'">'.e($flash['message']).'</div>';
}
function page_footer(?array $user): void {
    if ($user) echo '<footer class="footer">SIGSAS · Démonstrateur académique · Ne pas saisir de données nominatives de patients</footer></main>';
    echo '</body></html>';
}

if (!$user && $page !== 'login') redirect('index.php?page=login');

if ($page === 'login') {
    page_header('Connexion',null);
    echo '<main class="auth-page"><section class="auth-card"><div class="brand-mark">S</div><p class="eyebrow">Plateforme sanitaire</p><h1>Connexion à SIGSAS</h1><p class="muted">Système de gestion et de suivi des aires de santé</p>';
    echo '<form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="login">';
    echo '<label>Adresse e-mail<input type="email" name="email" autocomplete="username" required></label><label>Mot de passe<input type="password" name="password" autocomplete="current-password" required></label>';
    echo '<button class="button full" type="submit">Se connecter</button></form><p class="small muted">Accès réservé aux utilisateurs autorisés.</p></section></main>';
    page_footer(null); exit;
}

$user = require_login();
$title = 'Tableau de bord';
if ($page === 'zones') $title = 'Zones de Santé';
if ($page === 'areas') $title = 'Aires de Santé';
if ($page === 'users') $title = 'Utilisateurs';
if ($page === 'reports' || $page === 'report-new' || $page === 'report-view') $title = 'Rapports sanitaires';
if ($page === 'audit') $title = 'Journal d’audit';
if ($page === 'notifications') $title = 'Notifications';
if ($page === 'monitoring') $title = 'Suivi des transmissions';
page_header($title,$user);

if ($page === 'dashboard') {
    $where = ''; $params = [];
    if ($user['role'] === 'coordinator') { $where = ' WHERE z.id=?'; $params[] = $user['zone_id']; }
    elseif ($user['role'] === 'area_agent') { $where = ' WHERE a.id=?'; $params[] = $user['area_id']; }
    $zoneCount = ($user['role']==='admin' || ($user['role']==='reader' && empty($user['zone_id']))) ? (int)$pdo->query('SELECT COUNT(*) FROM health_zones WHERE active=1')->fetchColumn() : 1;
    $areaSql = 'SELECT COUNT(*) FROM health_areas a JOIN health_zones z ON z.id=a.zone_id';
    if ($user['role']==='coordinator' || ($user['role']==='reader' && !empty($user['zone_id']))) $areaSql .= ' WHERE z.id='.(int)$user['zone_id'];
    if ($user['role']==='area_agent') $areaSql .= ' WHERE a.id='.(int)$user['area_id'];
    $areaCount = (int)$pdo->query($areaSql)->fetchColumn();
    $reportSql = 'SELECT r.status,COUNT(*) AS total FROM reports r JOIN health_areas a ON a.id=r.area_id JOIN health_zones z ON z.id=a.zone_id';
    if ($user['role']==='coordinator' || ($user['role']==='reader' && !empty($user['zone_id']))) $reportSql .= ' WHERE z.id='.(int)$user['zone_id'];
    if ($user['role']==='area_agent') $reportSql .= ' WHERE a.id='.(int)$user['area_id'];
    $reportSql .= ' GROUP BY r.status';
    $statuses = ['draft'=>0,'submitted'=>0,'validated'=>0,'rejected'=>0];
    foreach ($pdo->query($reportSql)->fetchAll() as $row) $statuses[$row['status']] = (int)$row['total'];
    echo '<section class="page-heading"><div><p class="eyebrow">Vue générale</p><h1>Tableau de bord</h1><p class="muted">Suivi des transmissions et validation des rapports agrégés.</p></div><a class="button" href="index.php?page=report-new">Nouveau rapport</a></section>';
    echo '<section class="stats"><article class="stat"><span>Zones de Santé</span><strong>'.$zoneCount.'</strong></article><article class="stat"><span>Aires de Santé</span><strong>'.$areaCount.'</strong></article><article class="stat"><span>En attente</span><strong>'.$statuses['submitted'].'</strong></article><article class="stat"><span>Validés</span><strong>'.$statuses['validated'].'</strong></article></section>';
    echo '<section class="panel"><div class="panel-head"><h2>État des rapports</h2><a href="index.php?page=reports">Consulter les rapports →</a></div><div class="status-grid">';
    foreach (['draft'=>'Brouillons','submitted'=>'Soumis','validated'=>'Validés','rejected'=>'Rejetés'] as $key=>$label) echo '<div><span>'.e($label).'</span><strong>'.$statuses[$key].'</strong></div>';
    echo '</div></section>';
    $latestSql = 'SELECT r.id,r.period_start,r.period_end,r.status,a.name AS area_name,z.name AS zone_name FROM reports r JOIN health_areas a ON a.id=r.area_id JOIN health_zones z ON z.id=a.zone_id';
    if ($user['role']==='coordinator' || ($user['role']==='reader' && !empty($user['zone_id']))) $latestSql .= ' WHERE z.id='.(int)$user['zone_id'];
    if ($user['role']==='area_agent') $latestSql .= ' WHERE a.id='.(int)$user['area_id'];
    $latestSql .= ' ORDER BY r.updated_at DESC LIMIT 8';
    echo '<section class="panel"><div class="panel-head"><h2>Dernières transmissions</h2><a href="index.php?page=reports">Tout voir</a></div><div class="table-wrap"><table><thead><tr><th>Aire</th><th>Zone</th><th>Période</th><th>Statut</th></tr></thead><tbody>';
    foreach ($pdo->query($latestSql)->fetchAll() as $r) echo '<tr><td>'.e($r['area_name']).'</td><td>'.e($r['zone_name']).'</td><td>'.e($r['period_start']).' au '.e($r['period_end']).'</td><td><span class="status '.e($r['status']).'">'.e($r['status']).'</span></td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'zones') {
    require_role(['admin']);
    echo '<section class="page-heading"><div><p class="eyebrow">Administration</p><h1>Zones de Santé</h1><p class="muted">Créer et organiser les Zones suivies par SIGSAS.</p></div></section>';
    echo '<section class="panel"><h2>Ajouter une Zone</h2><form class="form-grid" method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="create_zone">';
    echo '<label>Code<input name="code" required></label><label>Nom de la Zone<input name="name" required></label><label>Province<input name="province"></label><label>Territoire / Ville<input name="territory"></label><label>Fréquence<select name="frequency_id" required>';
    foreach ($pdo->query('SELECT id,label FROM report_frequencies WHERE active=1')->fetchAll() as $f) echo '<option value="'.$f['id'].'">'.e($f['label']).'</option>';
    echo '</select></label><div class="form-action"><button class="button" type="submit">Enregistrer la Zone</button></div></form></section>';
    echo '<section class="panel"><h2>Zones enregistrées</h2><div class="table-wrap"><table><thead><tr><th>Code</th><th>Zone de Santé</th><th>Province</th><th>Territoire / Ville</th><th>Fréquence</th></tr></thead><tbody>';
    $rows=$pdo->query('SELECT z.*,f.label AS frequency FROM health_zones z JOIN report_frequencies f ON f.id=z.frequency_id ORDER BY z.name')->fetchAll();
    foreach($rows as $r) echo '<tr><td>'.e($r['code']).'</td><td>'.e($r['name']).'</td><td>'.e($r['province']).'</td><td>'.e($r['territory']).'</td><td>'.e($r['frequency']).'</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'areas') {
    require_role(['admin','coordinator']);
    $zones = $user['role']==='admin' ? $pdo->query('SELECT id,name FROM health_zones WHERE active=1 ORDER BY name')->fetchAll() : $pdo->prepare('SELECT id,name FROM health_zones WHERE id=? AND active=1');
    if ($user['role']==='coordinator') { $zones->execute([$user['zone_id']]); $zones=$zones->fetchAll(); }
    echo '<section class="page-heading"><div><p class="eyebrow">Organisation sanitaire</p><h1>Aires de Santé</h1><p class="muted">Rattachement des aires à leur Zone de Santé.</p></div></section>';
    echo '<section class="panel"><h2>Ajouter une Aire</h2><form class="form-grid" method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="create_area"><label>Zone de Santé<select name="zone_id" required>';
    foreach($zones as $z) echo '<option value="'.$z['id'].'">'.e($z['name']).'</option>';
    echo '</select></label><label>Code de l’aire<input name="code" required></label><label>Nom de l’aire<input name="name" required></label><label>Adresse / Localité<input name="address"></label><label>Infirmier titulaire / Contact<input name="contact_person"></label><label>Téléphone<input name="phone"></label><div class="form-action"><button class="button" type="submit">Enregistrer l’aire</button></div></form></section>';
    $sql='SELECT a.*,z.name AS zone_name FROM health_areas a JOIN health_zones z ON z.id=a.zone_id';
    if($user['role']==='coordinator') $sql.=' WHERE z.id='.(int)$user['zone_id'];
    $sql.=' ORDER BY z.name,a.name';
    echo '<section class="panel"><h2>Liste des aires</h2><div class="table-wrap"><table><thead><tr><th>Code</th><th>Aire</th><th>Zone</th><th>Contact</th><th>Téléphone</th></tr></thead><tbody>';
    foreach($pdo->query($sql)->fetchAll() as $r) echo '<tr><td>'.e($r['code']).'</td><td>'.e($r['name']).'</td><td>'.e($r['zone_name']).'</td><td>'.e($r['contact_person']).'</td><td>'.e($r['phone']).'</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'users') {
    require_role(['admin']);
    echo '<section class="page-heading"><div><p class="eyebrow">Administration</p><h1>Utilisateurs</h1><p class="muted">Créer les comptes et attribuer les rôles d’accès.</p></div></section>';
    echo '<section class="panel"><h2>Créer un compte</h2><form class="form-grid" method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="create_user">';
    echo '<label>Nom complet<input name="full_name" required></label><label>E-mail<input type="email" name="email" required></label><label>Mot de passe initial (12 caractères min.)<input type="password" name="password" minlength="12" required></label><label>Rôle<select name="role"><option value="coordinator">Coordonnateur de Zone</option><option value="area_agent">Agent d’aire</option><option value="reader">Lecteur</option><option value="admin">Administrateur</option></select></label>';
    echo '<label>Zone de Santé<select name="zone_id"><option value="">-- sélectionner --</option>';
    foreach($pdo->query('SELECT id,name FROM health_zones ORDER BY name')->fetchAll() as $z) echo '<option value="'.$z['id'].'">'.e($z['name']).'</option>';
    echo '</select></label><label>Aire de Santé<select name="area_id"><option value="">-- aucune --</option>';
    foreach($pdo->query('SELECT a.id,a.name,z.name AS zone_name FROM health_areas a JOIN health_zones z ON z.id=a.zone_id ORDER BY z.name,a.name')->fetchAll() as $a) echo '<option value="'.$a['id'].'">'.e($a['zone_name'].' — '.$a['name']).'</option>';
    echo '</select></label><div class="form-action"><button class="button" type="submit">Créer le compte</button></div></form></section>';
    echo '<section class="panel"><h2>Comptes existants</h2><div class="table-wrap"><table><thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>Zone</th><th>Statut</th></tr></thead><tbody>';
    $sql='SELECT u.*,z.name AS zone_name FROM users u LEFT JOIN health_zones z ON z.id=u.zone_id ORDER BY u.full_name';
    foreach($pdo->query($sql)->fetchAll() as $r) echo '<tr><td>'.e($r['full_name']).'</td><td>'.e($r['email']).'</td><td>'.e(role_label($r['role'])).'</td><td>'.e($r['zone_name']).'</td><td>'.($r['active']?'Actif':'Désactivé').'</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'report-new') {
    require_role(['admin','coordinator','area_agent']);
    if ($user['role']==='area_agent') {
        $stmt=$pdo->prepare('SELECT id,name FROM health_areas WHERE id=? AND active=1'); $stmt->execute([$user['area_id']]); $areas=$stmt->fetchAll();
    } elseif ($user['role']==='coordinator') {
        $stmt=$pdo->prepare('SELECT id,name FROM health_areas WHERE zone_id=? AND active=1 ORDER BY name'); $stmt->execute([$user['zone_id']]); $areas=$stmt->fetchAll();
    } else $areas=$pdo->query('SELECT id,name FROM health_areas WHERE active=1 ORDER BY name')->fetchAll();
    $indicators=$pdo->query('SELECT id,label,unit,category FROM indicators WHERE active=1 ORDER BY sort_order')->fetchAll();
    echo '<section class="page-heading"><div><p class="eyebrow">Transmission</p><h1>Nouveau rapport</h1><p class="muted">Saisir uniquement des totaux agrégés pour la période.</p></div><a class="button secondary" href="index.php?page=reports">Retour</a></section>';
    echo '<section class="panel"><form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="save_report"><div class="form-grid">';
    echo '<label>Aire de Santé<select name="area_id" required>';
    foreach($areas as $a) echo '<option value="'.$a['id'].'">'.e($a['name']).'</option>';
    echo '</select></label><label>Début de période<input type="date" name="period_start" required></label><label>Fin de période<input type="date" name="period_end" required></label></div><h2>Indicateurs</h2><div class="indicator-grid">';
    foreach($indicators as $i) echo '<label>'.e($i['label']).' <span class="muted">('.e($i['category']).' · '.e($i['unit']).')</span><input type="number" min="0" step="0.01" name="values['.$i['id'].']" value="0" required></label>';
    echo '</div><label>Observations générales<textarea name="summary_note" rows="3" maxlength="2000"></textarea></label><button class="button" type="submit">Enregistrer le brouillon</button></form></section>';
} elseif ($page === 'report-view') {
    $reportId = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT r.*,a.name AS area_name,a.id AS aid,z.name AS zone_name,z.id AS zid,u.full_name AS author FROM reports r JOIN health_areas a ON a.id=r.area_id JOIN health_zones z ON z.id=a.zone_id JOIN users u ON u.id=r.created_by WHERE r.id=?');
    $stmt->execute([$reportId]);
    $report = $stmt->fetch();
    if (!$report || !can_access_area($user,(int)$report['area_id'],$pdo) && !can_access_zone($user,(int)$report['zid'])) {
        http_response_code(404);
        echo '<section class="panel"><h1>Rapport introuvable</h1><p>Ce rapport n’existe pas ou ne relève pas de votre périmètre.</p></section>';
    } else {
        echo '<section class="page-heading"><div><p class="eyebrow">Détail et contrôle</p><h1>Rapport de '.e($report['area_name']).'</h1><p class="muted">'.e($report['zone_name']).' · '.e($report['period_start']).' au '.e($report['period_end']).'</p></div><a class="button secondary" href="index.php?page=reports">Retour aux rapports</a></section>';
        echo '<section class="panel"><div class="status-grid"><div><span>Statut</span><strong>'.e($report['status']).'</strong></div><div><span>Créé par</span><strong class="small">'.e($report['author']).'</strong></div><div><span>Soumis le</span><strong class="small">'.e($report['submitted_at']).'</strong></div><div><span>Revu le</span><strong class="small">'.e($report['reviewed_at']).'</strong></div></div>';
        if ($report['summary_note']) echo '<p><strong>Observation :</strong> '.nl2br(e($report['summary_note'])).'</p>';
        if ($report['review_comment']) echo '<p><strong>Commentaire de contrôle :</strong> '.e($report['review_comment']).'</p>';
        echo '</section><section class="panel"><h2>Valeurs des indicateurs</h2><div class="table-wrap"><table><thead><tr><th>Catégorie</th><th>Indicateur</th><th>Valeur</th><th>Unité</th></tr></thead><tbody>';
        $values = $pdo->prepare('SELECT i.category,i.label,i.unit,v.numeric_value FROM report_values v JOIN indicators i ON i.id=v.indicator_id WHERE v.report_id=? ORDER BY i.sort_order');
        $values->execute([$reportId]);
        foreach ($values->fetchAll() as $v) echo '<tr><td>'.e($v['category']).'</td><td>'.e($v['label']).'</td><td>'.e((string)$v['numeric_value']).'</td><td>'.e($v['unit']).'</td></tr>';
        echo '</tbody></table></div></section>';
        if (in_array($report['status'],['draft','rejected'],true) && can_access_area($user,(int)$report['area_id'],$pdo) && in_array($user['role'],['admin','coordinator','area_agent'],true)) {
            echo '<section class="panel"><h2>Transmission</h2><form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="submit_report"><input type="hidden" name="report_id" value="'.$reportId.'"><button class="button" type="submit">Soumettre ce rapport</button></form></section>';
        }
        if ($report['status']==='submitted' && in_array($user['role'],['admin','coordinator'],true) && can_access_zone($user,(int)$report['zid'])) {
            echo '<section class="panel"><h2>Contrôle du rapport</h2><form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="review_report"><input type="hidden" name="report_id" value="'.$reportId.'"><label>Commentaire de contrôle (obligatoire en cas de rejet)<input name="review_comment" maxlength="500" placeholder="Observation ou motif de rejet"></label><div style="display:flex;gap:8px;margin-top:14px"><button class="button" name="decision" value="validated">Valider</button><button class="button danger" name="decision" value="rejected">Rejeter</button></div></form></section>';
        }
    }
} elseif ($page === 'reports') {
    $sql='SELECT r.*,a.name AS area_name,z.name AS zone_name,u.full_name AS author FROM reports r JOIN health_areas a ON a.id=r.area_id JOIN health_zones z ON z.id=a.zone_id JOIN users u ON u.id=r.created_by';
    if ($user['role']==='coordinator' || ($user['role']==='reader' && !empty($user['zone_id']))) $sql.=' WHERE z.id='.(int)$user['zone_id'];
    if ($user['role']==='area_agent') $sql.=' WHERE a.id='.(int)$user['area_id'];
    $sql.=' ORDER BY r.period_start DESC,r.created_at DESC';
    $reports=$pdo->query($sql)->fetchAll();
    echo '<section class="page-heading"><div><p class="eyebrow">Collecte des données</p><h1>Rapports sanitaires</h1><p class="muted">Suivre les rapports créés, soumis et validés.</p></div><div style="display:flex;gap:8px;flex-wrap:wrap">';
    echo '<a class="button secondary" href="export.php">Exporter en CSV</a>';
    if(in_array($user['role'],['admin','coordinator','area_agent'],true)) echo '<a class="button" href="index.php?page=report-new">Nouveau rapport</a>';
    echo '</div></section><section class="panel"><div class="table-wrap"><table><thead><tr><th>Aire</th><th>Zone</th><th>Période</th><th>Créé par</th><th>Statut</th><th>Actions</th></tr></thead><tbody>';
    foreach($reports as $r) {
        echo '<tr><td>'.e($r['area_name']).'</td><td>'.e($r['zone_name']).'</td><td>'.e($r['period_start']).' au '.e($r['period_end']).'</td><td>'.e($r['author']).'</td><td><span class="status '.e($r['status']).'">'.e($r['status']).'</span></td><td><a class="button small-button" href="index.php?page=report-view&id='.(int)$r['id'].'">Voir le rapport</a></td></tr>';
    }
    if(!$reports) echo '<tr><td colspan="6" class="empty">Aucun rapport enregistré pour le moment.</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'monitoring') {
    require_once dirname(__DIR__) . '/app/reporting.php';
    $today = new DateTimeImmutable('today');
    $areaSql = 'SELECT a.id,a.code,a.name AS area_name,z.id AS zone_id,z.name AS zone_name,z.created_at AS zone_created_at,f.code AS frequency_code,f.label AS frequency_label,f.days_per_period FROM health_areas a JOIN health_zones z ON z.id=a.zone_id JOIN report_frequencies f ON f.id=z.frequency_id WHERE a.active=1 AND z.active=1';
    $areaParams = [];
    if ($user['role'] === 'coordinator' || ($user['role'] === 'reader' && !empty($user['zone_id']))) {
        $areaSql .= ' AND z.id=?';
        $areaParams[] = (int)$user['zone_id'];
    } elseif ($user['role'] === 'area_agent') {
        $areaSql .= ' AND a.id=?';
        $areaParams[] = (int)$user['area_id'];
    }
    $areaSql .= ' ORDER BY z.name,a.name';
    $areaStmt = $pdo->prepare($areaSql);
    $areaStmt->execute($areaParams);
    $areasToMonitor = $areaStmt->fetchAll();
    $reportStmt = $pdo->prepare('SELECT id,status,submitted_at,reviewed_at FROM reports WHERE area_id=? AND period_start=? AND period_end=? LIMIT 1');
    $monitorRows = [];
    $monitorCounts = ['validated'=>0,'submitted'=>0,'draft'=>0,'late'=>0,'ongoing'=>0,'unsupported'=>0];
    foreach ($areasToMonitor as $area) {
        $period = reporting_period((string)$area['frequency_code'],$today);
        if ($period === null) {
            $monitorCounts['unsupported']++;
            $monitorRows[] = ['area'=>$area,'period'=>null,'report'=>null,'label'=>'Périodicité non prise en charge','class'=>'draft'];
            continue;
        }
        $reportStmt->execute([(int)$area['id'],$period['start'],$period['end']]);
        $report = $reportStmt->fetch() ?: null;
        if ($report && $report['status'] === 'validated') {
            $submittedDate = $report['submitted_at'] ? substr((string)$report['submitted_at'],0,10) : null;
            if ($submittedDate && $submittedDate > $period['end']) {
                $label = 'Validé (soumis en retard)'; $class = 'validated'; $monitorCounts['late']++;
            } else {
                $label = 'Validé'; $class = 'validated'; $monitorCounts['validated']++;
            }
        } elseif ($report && $report['status'] === 'submitted') {
            $submittedDate = $report['submitted_at'] ? substr((string)$report['submitted_at'],0,10) : null;
            if ($submittedDate && $submittedDate > $period['end']) {
                $label = 'Soumis en retard'; $class = 'submitted'; $monitorCounts['late']++;
            } else {
                $label = 'Soumis'; $class = 'submitted'; $monitorCounts['submitted']++;
            }
        } elseif ($report && $report['status'] === 'draft') {
            if ($period['end'] < $today->format('Y-m-d')) {
                $label = 'En retard (brouillon)'; $class = 'rejected'; $monitorCounts['late']++;
            } else {
                $label = 'Brouillon'; $class = 'draft'; $monitorCounts['draft']++;
            }
        } elseif ($report && $report['status'] === 'rejected') {
            if ($period['end'] < $today->format('Y-m-d')) {
                $label = 'En retard (rejeté)'; $class = 'rejected'; $monitorCounts['late']++;
            } else {
                $label = 'À corriger'; $class = 'rejected'; $monitorCounts['draft']++;
            }
        } elseif ($period['end'] < $today->format('Y-m-d')) {
            $label = 'En retard'; $class = 'rejected'; $monitorCounts['late']++;
        } else {
            $label = 'Période en cours'; $class = 'draft'; $monitorCounts['ongoing']++;
        }
        $monitorRows[] = ['area'=>$area,'period'=>$period,'report'=>$report,'label'=>$label,'class'=>$class];
    }
    echo '<section class="page-heading"><div><p class="eyebrow">Contrôle périodique</p><h1>Suivi des transmissions</h1><p class="muted">Contrôle de la dernière période échue pour chaque Aire de Santé.</p></div></section>';
    echo '<section class="stats"><article class="stat"><span>Rapports validés</span><strong>'.$monitorCounts['validated'].'</strong></article><article class="stat"><span>Soumis en attente</span><strong>'.$monitorCounts['submitted'].'</strong></article><article class="stat"><span>En retard</span><strong>'.$monitorCounts['late'].'</strong></article><article class="stat"><span>Périodes en cours</span><strong>'.$monitorCounts['ongoing'].'</strong></article></section>';
    echo '<section class="panel"><p class="muted small">La période contrôlée est la dernière période échue, calculée selon la fréquence de chaque Zone : semaine, mois ou trimestre civil. Un rapport soumis après la fin de sa période est signalé comme transmis en retard. Aucun délai de grâce n’est appliqué dans cette version.</p><div class="table-wrap"><table><thead><tr><th>Zone</th><th>Aire de Santé</th><th>Fréquence</th><th>Période attendue</th><th>État</th><th>Rapport</th></tr></thead><tbody>';
    foreach ($monitorRows as $row) {
        $area = $row['area']; $period = $row['period']; $report = $row['report'];
        echo '<tr><td>'.e($area['zone_name']).'</td><td>'.e($area['area_name']).'</td><td>'.e($area['frequency_label']).'</td>';
        echo '<td>'.($period ? e($period['start']).' au '.e($period['end']) : '—').'</td>';
        echo '<td><span class="status '.e($row['class']).'">'.e($row['label']).'</span></td><td>';
        if ($report) echo '<a class="button small-button secondary" href="index.php?page=report-view&id='.(int)$report['id'].'">Voir</a>';
        else echo '—';
        echo '</td></tr>';
    }
    if (!$monitorRows) echo '<tr><td colspan="6" class="empty">Aucune Aire de Santé active dans votre périmètre.</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'notifications') {
    echo '<section class="page-heading"><div><p class="eyebrow">Centre de notifications</p><h1>Mes notifications</h1><p class="muted">Informations concernant la transmission et le contrôle de vos rapports.</p></div>';
    echo '<form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mark_all_notifications_read"><button class="button secondary" type="submit">Tout marquer comme lu</button></form></section>';
    $stmt = $pdo->prepare('SELECT n.*,r.id AS linked_report_id FROM notifications n LEFT JOIN reports r ON r.id=n.report_id WHERE n.user_id=? ORDER BY n.created_at DESC LIMIT 100');
    $stmt->execute([(int)$user['id']]);
    $notifications = $stmt->fetchAll();
    echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>Notification</th><th>Date</th><th>État</th><th>Action</th></tr></thead><tbody>';
    foreach ($notifications as $notification) {
        echo '<tr><td><strong>'.e($notification['title']).'</strong><br>'.e($notification['message']).'</td><td>'.e($notification['created_at']).'</td><td>'.($notification['is_read'] ? 'Lue' : '<span class="status submitted">Non lue</span>').'</td><td>';
        if (!$notification['is_read']) {
            echo '<form method="post"><input type="hidden" name="csrf_token" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="mark_notification_read"><input type="hidden" name="notification_id" value="'.(int)$notification['id'].'"><button class="button small-button" type="submit">Marquer comme lue</button></form>';
        }
        if ($notification['linked_report_id']) echo ' <a class="button small-button secondary" href="index.php?page=report-view&id='.(int)$notification['linked_report_id'].'">Voir le rapport</a>';
        echo '</td></tr>';
    }
    if (!$notifications) echo '<tr><td colspan="4" class="empty">Aucune notification pour le moment.</td></tr>';
    echo '</tbody></table></div></section>';
} elseif ($page === 'audit') {
    require_role(['admin']);
    echo '<section class="page-heading"><div><p class="eyebrow">Traçabilité</p><h1>Journal d’audit</h1><p class="muted">Historique des connexions et opérations sensibles.</p></div></section>';
    echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Objet</th><th>Détail</th><th>Adresse IP</th></tr></thead><tbody>';
    $logs=$pdo->query('SELECT l.*,u.full_name FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.created_at DESC LIMIT 200')->fetchAll();
    foreach($logs as $log) echo '<tr><td>'.e($log['created_at']).'</td><td>'.e($log['full_name']).'</td><td>'.e($log['action']).'</td><td>'.e($log['entity_type']).' #'.e((string)$log['entity_id']).'</td><td>'.e($log['details']).'</td><td>'.e($log['ip_address']).'</td></tr>';
    if (!$logs) echo '<tr><td colspan="6" class="empty">Aucune opération enregistrée.</td></tr>';
    echo '</tbody></table></div></section>';
} else {
    echo '<section class="panel"><h1>Page introuvable</h1><p>La page demandée n’existe pas.</p><a href="index.php">Retour au tableau de bord</a></section>';
}
page_footer($user);
