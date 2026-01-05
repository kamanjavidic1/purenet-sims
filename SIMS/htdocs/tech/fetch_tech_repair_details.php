<?php
session_start();
require_once '../db_connect.php';

// Security check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'technician') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

$ticket_id = $_GET['id'] ?? 0;
$technician_id = $_SESSION['user_id'];

if (empty($ticket_id)) {
    echo json_encode(['success' => false, 'message' => 'Ticket ID is required.']);
    exit();
}

try {
    // Extra security: ensure the requested ticket belongs to the logged-in technician
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE ticket_id = ? AND assigned_to_user_id = ?");
    $stmt_check->execute([$ticket_id, $technician_id]);
    if ($stmt_check->fetchColumn() == 0) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Access denied to this ticket record.']);
        exit();
    }

    $sql = "SELECT 
                m.name as material_name,
                rm.quantity_used,
                i.serial_number
            FROM repair_materials rm
            JOIN materials m ON rm.material_id = m.material_id
            LEFT JOIN inventory i ON rm.inventory_id = i.inventory_id
            WHERE rm.ticket_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ticket_id]);
    $materials = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'materials' => $materials]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database query failed.']);
}
?>
