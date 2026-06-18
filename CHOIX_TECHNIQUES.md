<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

try {
    $pdo = getDB();

    $perEventSql = 'SELECT e.id, e.title, e.capacity, e.event_date,
                           COUNT(r.id) AS registered,
                           ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct,
                           (COUNT(r.id) >= e.capacity) AS is_full
                    FROM events e
                    LEFT JOIN registrations r ON r.event_id = e.id AND r.unsubscribed_at IS NULL
                    GROUP BY e.id
                    ORDER BY e.event_date ASC';
    $perEvent = $pdo->query($perEventSql)->fetchAll();

    $totalEvents = count($perEvent);
    $totalRegistered = array_sum(array_map(fn($e) => (int)$e['registered'], $perEvent));
    $avgFill = $totalEvents ? (int)round(array_sum(array_map(fn($e) => (int)$e['fill_pct'], $perEvent)) / $totalEvents) : 0;
    $alertCount = count(array_filter($perEvent, fn($e) => (int)$e['fill_pct'] >= 80));

    $new24 = (int)$pdo->query(
        'SELECT COUNT(*) FROM registrations
         WHERE unsubscribed_at IS NULL AND registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    )->fetchColumn();

    $top3 = $perEvent;
    usort($top3, fn($a, $b) => (int)$b['fill_pct'] <=> (int)$a['fill_pct']);
    $top3 = array_slice(array_map(fn($e) => [
        'id' => (int)$e['id'],
        'title' => $e['title'],
        'fill_pct' => (int)$e['fill_pct'],
        'reg' => (int)$e['registered'],
        'capacity' => (int)$e['capacity'],
    ], $top3), 0, 3);

    $stmt = $pdo->query(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE unsubscribed_at IS NULL AND registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    );

    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'summary' => [
            'total_events' => $totalEvents,
            'total_registered' => $totalRegistered,
            'new_last_24h' => $new24,
            'avg_fill_pct' => $avgFill,
            'alert_count' => $alertCount,
        ],
        'top3' => $top3,
        'per_event' => array_map(fn($e) => [
            'id' => (int)$e['id'],
            'title' => $e['title'],
            'capacity' => (int)$e['capacity'],
            'registered' => (int)$e['registered'],
            'fill_pct' => (int)$e['fill_pct'],
            'is_full' => (bool)$e['is_full'],
        ], $perEvent),
        'registrations_by_day' => array_map(fn($row) => [
            'day' => $row['day'],
            'count' => (int)$row['count'],
        ], $stmt->fetchAll()),
    ]);
} catch (Throwable $e) {
    error_log('[EventHub] stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Impossible de charger les statistiques.']);
}
