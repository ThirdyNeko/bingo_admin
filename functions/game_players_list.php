<?php
require_once '../config/db.php';

header('Content-Type: application/json');

// ===== DataTables request params (read early so the error response can include them) =====
$draw = isset($_POST['draw']) ? (int) $_POST['draw'] : 1;

if (!isset($_POST['game_id'])) {
    echo json_encode([
        'draw'            => $draw,
        'recordsTotal'    => 0,
        'recordsFiltered' => 0,
        'data'            => [],
        'error'           => 'Missing game_id',
    ]);
    exit;
}

$gameId = (int) $_POST['game_id'];

$start  = isset($_POST['start']) ? (int) $_POST['start'] : 0;
$length = isset($_POST['length']) ? (int) $_POST['length'] : 25;
$searchValue = trim($_POST['search']['value'] ?? '');

// Department filter:
//   ''         = all departments
//   '__none__' = players with no department set
//   anything else = exact department match
$departmentFilter = trim($_POST['department'] ?? '');

if ($length <= 0) {
    $length = 25;
}

// ===== WHERE clause (always scoped to game_id, optional name search + department) =====
$where = "WHERE u.current_game = ?";
$params = [$gameId];

if ($searchValue !== '') {
    $where .= " AND u.name LIKE ?";
    $params[] = '%' . $searchValue . '%';
}

if ($departmentFilter === '__none__') {
    $where .= " AND (u.department IS NULL OR u.department = '')";
} elseif ($departmentFilter !== '') {
    $where .= " AND u.department = ?";
    $params[] = $departmentFilter;
}

// ===== Total count for this game (unfiltered) =====
$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE current_game = ?");
$totalStmt->execute([$gameId]);
$totalCount = (int) $totalStmt->fetchColumn();

// ===== Filtered count =====
$countSql = "SELECT COUNT(*) FROM users u $where";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$filteredCount = (int) $countStmt->fetchColumn();

// ===== Department list for the filter dropdown (all players in this game,
// independent of the current search/filter) =====
$deptStmt = $pdo->prepare("
    SELECT DISTINCT department
    FROM users
    WHERE current_game = ?
      AND department IS NOT NULL
      AND department <> ''
    ORDER BY department
");
$deptStmt->execute([$gameId]);
$departments = $deptStmt->fetchAll(PDO::FETCH_COLUMN);

$blankStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM users
    WHERE current_game = ?
      AND (department IS NULL OR department = '')
");
$blankStmt->execute([$gameId]);
$hasBlankDepartment = ((int) $blankStmt->fetchColumn()) > 0;

// ===== Paged data (ROW_NUMBER for SQL Server 2012 compatibility) =====
// actual_cards = how many cards actually exist in user_cards for this game right now
// (only meaningful once the game has started; will be 0 for everyone before that).
// wins = restriction flag (wins > 0 means restricted).
$sql = "
    SELECT id, name, department, auto_mode, card_count, wins, actual_cards
    FROM (
        SELECT
            u.id, u.name, u.department, u.auto_mode, u.card_count, u.wins,
            (SELECT COUNT(*) FROM user_cards uc WHERE uc.user_id = u.id AND uc.game_id = ?) AS actual_cards,
            ROW_NUMBER() OVER (ORDER BY u.id ASC) AS rn
        FROM users u
        $where
    ) AS paged
    WHERE rn BETWEEN ? AND ?
";

$rowStart = $start + 1;
$rowEnd   = $start + $length;

$dataParams = array_merge([$gameId], $params, [$rowStart, $rowEnd]);

$stmt = $pdo->prepare($sql);
$stmt->execute($dataParams);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Build response rows =====
$data = [];
$rowNum = $start + 1;

foreach ($rows as $p) {
    $modeBadge = $p['auto_mode']
        ? '<span class="badge bg-primary">Auto</span>'
        : '<span class="badge bg-secondary">Manual</span>';

    $data[] = [
        'row_num'      => $rowNum++,
        'id'           => (int) $p['id'],
        'name'         => htmlspecialchars($p['name']),
        'department'   => htmlspecialchars($p['department'] ?? ''),
        'mode'         => $modeBadge,
        'card_count'   => (int) ($p['card_count'] ?? 1),
        'actual_cards' => (int) ($p['actual_cards'] ?? 0),
        'wins'         => (int) ($p['wins'] ?? 0),
    ];
}

echo json_encode([
    'draw'               => $draw,
    'recordsTotal'       => $totalCount,
    'recordsFiltered'    => $filteredCount,
    'data'               => $data,
    // Raw (unescaped) values; the JS inserts them with textContent.
    'departments'        => $departments,
    'hasBlankDepartment' => $hasBlankDepartment,
]);