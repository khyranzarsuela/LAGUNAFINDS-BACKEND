<?php
// ===== Public Laguna Heritage History & Landmarks API =====
// GET /src/api/history.php             -> active history timeline events + featured landmarks
// GET /src/api/history.php?era=spanish -> filter timeline events by era
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

$pdo = db();
$era = strtolower(trim((string)($_GET['era'] ?? 'all')));
$validEras = ['spanish', 'rizal', 'revolution', 'crafts'];

$eSql = 'SELECT e.id, e.era, e.year_label, e.title, e.description,
                e.municipality_id, m.name AS municipality_name,
                e.sort_order, e.is_active, e.created_at
         FROM laguna_history_events e
         LEFT JOIN municipalities m ON m.id = e.municipality_id
         WHERE e.is_active = 1';
$eParams = [];
if (in_array($era, $validEras, true)) {
    $eSql .= ' AND e.era = ?';
    $eParams[] = $era;
}
$eSql .= ' ORDER BY e.sort_order ASC, e.id ASC';

$eStmt = $pdo->prepare($eSql);
$eStmt->execute($eParams);
$events = array_map(fn($r) => [
    'id'                => (int)$r['id'],
    'era'               => $r['era'],
    'year_label'        => $r['year_label'],
    'title'             => $r['title'],
    'description'       => $r['description'],
    'municipality_id'   => $r['municipality_id'] !== null ? (int)$r['municipality_id'] : null,
    'municipality_name' => $r['municipality_name'],
    'sort_order'        => (int)$r['sort_order'],
], $eStmt->fetchAll());

$lStmt = $pdo->query(
    'SELECT l.id, l.municipality_id, m.name AS municipality_name,
            l.name, l.subtitle, l.description, l.image_url,
            l.is_featured, l.sort_order
     FROM heritage_landmarks l
     INNER JOIN municipalities m ON m.id = l.municipality_id
     WHERE l.is_featured = 1
     ORDER BY l.sort_order ASC, l.id ASC'
);
$landmarks = array_map(fn($r) => [
    'id'                => (int)$r['id'],
    'municipality_id'   => (int)$r['municipality_id'],
    'municipality_name' => $r['municipality_name'],
    'name'              => $r['name'],
    'subtitle'          => $r['subtitle'],
    'description'       => $r['description'],
    'image_url'         => $r['image_url'],
    'is_featured'       => (bool)$r['is_featured'],
    'sort_order'        => (int)$r['sort_order'],
], $lStmt->fetchAll());

json_out([
    'ok'        => true,
    'events'    => $events,
    'landmarks' => $landmarks,
]);
