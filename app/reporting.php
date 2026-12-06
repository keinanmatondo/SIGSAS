<?php
declare(strict_types=1);

/**
 * Retourne les bornes de la période civile courante pour une fréquence connue.
 * Les dates sont au format SQL YYYY-MM-DD.
 */
function reporting_period(string $frequencyCode, DateTimeImmutable $today): ?array
{
    if ($frequencyCode === 'weekly') {
        $start = $today->modify('monday this week');
        $end = $start->modify('+6 days');
    } elseif ($frequencyCode === 'monthly') {
        $start = $today->modify('first day of this month');
        $end = $today->modify('last day of this month');
    } elseif ($frequencyCode === 'quarterly') {
        $month = (int)$today->format('n');
        $firstMonth = intdiv($month - 1, 3) * 3 + 1;
        $start = $today->setDate((int)$today->format('Y'), $firstMonth, 1);
        $end = $start->modify('+3 months -1 day');
    } else {
        return null;
    }

    return [
        'start' => $start->format('Y-m-d'),
        'end' => $end->format('Y-m-d'),
    ];
}
