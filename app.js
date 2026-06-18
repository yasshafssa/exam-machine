<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';

$params = $_GET;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $json = json_decode(file_get_contents('php://input'), true);
    if (is_array($json)) {
        $params = $json;
    }
}

try {
    $result = searchEvents(
        getDB(),
        trim((string)($params['keyword'] ?? $params['kw'] ?? '')),
        trim((string)($params['category'] ?? $params['cat'] ?? '')),
        trim((string)($params['date_from'] ?? '')),
        trim((string)($params['date_to'] ?? '')),
        filter_var($params['has_places'] ?? $params['pl'] ?? false, FILTER_VALIDATE_BOOLEAN),
        trim((string)($params['tab'] ?? 'all')),
        max(1, (int)($params['page'] ?? 1)),
        min(24, max(1, (int)($params['per_page'] ?? 6)))
    );

    echo json_encode([
        'success' => true,
        'data' => $result['events'],
        'meta' => [
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
            'pages' => (int)ceil($result['total'] / $result['per_page']),
        ],
    ]);
} catch (Throwable $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}

function searchEvents(
    PDO $pdo,
    string $keyword = '',
    string $category = '',
    string $dateFrom = '',
    string $dateTo = '',
    bool $hasPlaces = false,
    string $tab = 'all',
    int $page = 1,
    int $perPage = 6
): array {
    $conditions = [];
    $having = [];
    $bindings = [];

    // Strategie: deux tableaux separes, WHERE pour les colonnes simples et HAVING
    // pour les valeurs agregees comme registered_count. Chaque valeur reste bindee.
    if ($keyword !== '') {
        $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword OR e.location LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }
    if ($category !== '') {
        $conditions[] = 'e.category = :category';
        $bindings[':category'] = $category;
    }
    if ($dateFrom !== '' && strtotime($dateFrom) !== false) {
        $conditions[] = 'e.event_date >= :date_from';
        $bindings[':date_from'] = date('Y-m-d 00:00:00', strtotime($dateFrom));
    }
    if ($dateTo !== '' && strtotime($dateTo) !== false) {
        $conditions[] = 'e.event_date <= :date_to';
        $bindings[':date_to'] = date('Y-m-d 23:59:59', strtotime($dateTo));
    }
    if ($tab === 'upcoming') {
        $conditions[] = 'e.event_date >= NOW()';
    }
    if ($hasPlaces || $tab === 'upcoming') {
        $having[] = 'available_places > 0';
    }
    if ($tab === 'full') {
        $having[] = 'available_places <= 0';
    }

    $select = 'SELECT e.id, e.title, e.description, e.event_date, e.location,
                      e.capacity, e.category, e.organizer_email, e.price,
                      c.color_primary,
                      COUNT(r.id) AS registered_count,
                      (e.capacity - COUNT(r.id)) AS available_places,
                      ROUND(COUNT(r.id) / e.capacity * 100) AS fill_percentage
               FROM events e
               LEFT JOIN registrations r ON r.event_id = e.id AND r.unsubscribed_at IS NULL
               LEFT JOIN categories c ON c.slug = e.category';

    $sql = $select;
    if ($conditions) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' GROUP BY e.id';
    if ($having) {
        $sql .= ' HAVING ' . implode(' AND ', $having);
    }
    $sql .= ' ORDER BY e.event_date ASC LIMIT :limit OFFSET :offset';

    $countSql = 'SELECT COUNT(*) FROM (' . $select;
    if ($conditions) {
        $countSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $countSql .= ' GROUP BY e.id';
    if ($having) {
        $countSql .= ' HAVING ' . implode(' AND ', $having);
    }
    $countSql .= ') filtered_events';

    $countStmt = $pdo->prepare($countSql);
    foreach ($bindings as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare($sql);
    foreach ($bindings as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'events' => $stmt->fetchAll(),
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
    ];
}
