<?php
declare(strict_types=1);

/**
 * Retourne les bornes de la dernière période échue pour une fréquence connue.
 * Les dates sont au format SQL YYYY-MM-DD.
 */
function reporting_period(string $frequencyCode, DateTimeImmutable $today): ?array
{
    if ($frequencyCode === 'weekly') {
        $currentStart = $today->modify('monday this week');
        $start = $currentStart->modify('-7 days');
        $end = $start->modify('+6 days');
    } elseif ($frequencyCode === 'monthly') {
        $currentStart = $today->modify('first day of this month');
        $start = $currentStart->modify('-1 month');
        $end = $start->modify('last day of this month');
    } elseif ($frequencyCode === 'quarterly') {
        $month = (int)$today->format('n');
        $firstMonth = intdiv($month - 1, 3) * 3 + 1;
        $currentStart = $today->setDate((int)$today->format('Y'), $firstMonth, 1);
        $start = $currentStart->modify('-3 months');
        $end = $currentStart->modify('-1 day');
    } else {
        return null;
    }

    return [
        'start' => $start->format('Y-m-d'),
        'end' => $end->format('Y-m-d'),
    ];
}
