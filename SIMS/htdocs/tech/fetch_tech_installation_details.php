<?php
session_start();
require_once '../db_connect.php';

// Security check: ensure user is a technician
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'technician') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

$installation_id = $_GET['id'] ?? 0;
$technician_id = $_SESSION['user_id'];
$technician_name = $_SESSION['username'];

if (empty($installation_id)) {
    echo json_encode(['success' => false, 'message' => 'Installation ID is required.']);
    exit();
}

try {
    // Updated, more flexible security check
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM installations WHERE installation_id = ? AND (technician_id = ? OR technician_name = ?)");
    $stmt_check->execute([$installation_id, $technician_id, $technician_name]);
    if ($stmt_check->fetchColumn() == 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied to this installation record.']);
        exit();
    }

    $sql = "SELECT 
                m.name as material_name,
                im.quantity_used,
                i.serial_number
            FROM installation_materials im
            JOIN materials m ON im.material_id = m.material_id
            LEFT JOIN inventory i ON im.inventory_id = i.inventory_id
            WHERE im.installation_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$installation_id]);
    $materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'materials' => $materials]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database query failed.']);
}
?>
