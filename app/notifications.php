<?php
declare(strict_types=1);

/**
 * Enregistre une notification destinée à un utilisateur.
 */
function send_notification(
    PDO $pdo,
    int $userId,
    ?int $reportId,
    string $title,
    string $message,
    string $type
): void {
    $allowedTypes = [
        'report_submitted',
        'report_validated',
        'report_rejected',
    ];

    if (!in_array($type, $allowedTypes, true)) {
        throw new InvalidArgumentException('Type de notification non autorisé.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications
            (user_id, report_id, title, message, notification_type)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $reportId, $title, $message, $type]);
}

/**
 * Notifie les coordonnateurs actifs de la Zone concernée.
 */
function notify_zone_coordinators(
    PDO $pdo,
    int $zoneId,
    int $reportId,
    string $areaName
): void {
    $stmt = $pdo->prepare(
        "SELECT id FROM users
         WHERE zone_id = ? AND role = 'coordinator' AND active = 1"
    );
    $stmt->execute([$zoneId]);

    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $userId) {
        send_notification(
            $pdo,
            (int) $userId,
            $reportId,
            'Nouveau rapport soumis',
            'Un rapport vient d’être transmis par l’aire de santé « ' . $areaName . ' ».',
            'report_submitted'
        );
    }
}

/**
 * Notifie l'auteur du rapport après la décision du coordonnateur.
 */
function notify_report_author(
    PDO $pdo,
    int $reportId,
    int $authorId,
    string $decision,
    ?string $comment = null
): void {
    if ($decision === 'validated') {
        $title = 'Rapport validé';
        $message = 'Votre rapport sanitaire a été validé par le coordonnateur.';
        $type = 'report_validated';
    } elseif ($decision === 'rejected') {
        $title = 'Rapport rejeté';
        $message = 'Votre rapport a été rejeté. Motif : ' . ($comment ?: 'consultez le rapport pour plus de détails.');
        $type = 'report_rejected';
    } else {
        throw new InvalidArgumentException('Décision de rapport non autorisée.');
    }

    send_notification($pdo, $authorId, $reportId, $title, $message, $type);
}
