<?php
// =============================================================================
// A-SIMS: Overtime Approval Handler (Corrected)
// =============================================================================
// This script processes the approval or denial of overtime requests by updating
// the 'overtime_requests' table.
// =============================================================================

require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: hr_dashboard.php');
    exit();
}

$request_id = $_POST['request_id'] ?? null;
$decision = $_POST['decision'] ?? null; // 'approved' or 'denied'
$admin_id = $_SESSION['user_id']; // Log which admin made the decision

if (empty($request_id) || !in_array($decision, ['approved', 'denied'])) {
    $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Invalid request.'];
    header('Location: hr_dashboard.php');
    exit();
}

try {
    $stmt = $pdo->prepare("UPDATE overtime_requests SET status = ?, approved_by_user_id = ? WHERE request_id = ?");
    $stmt->execute([$decision, $admin_id, $request_id]);

    $_SESSION['flash_message'] = ['type' => 'success', 'body' => "Overtime request has been successfully " . $decision . "."];

} catch (PDOException $e) {
    $_SESSION['flash_message'] = ['type' => 'danger', 'body' => "Database error: " . $e->getMessage()];
}

header('Location: hr_dashboard.php?tab=live');
exit();
?>
