<?php
// =============================================================================
// A-SIMS: Overtime Approval Handler
// =============================================================================
// This script processes the approval or denial of overtime requests submitted
// from the HR dashboard by updating the 'overtime_requests' table.
// =============================================================================

require_once 'admin_template.php'; // Using this for session and DB connection
$pdo = a_sims_start_session_and_connect_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // If accessed directly, just redirect back to the dashboard
    header('Location: hr_dashboard.php');
    exit();
}

$request_id = $_POST['request_id'] ?? null;
$decision = $_POST['decision'] ?? null; // This will be 'approved' or 'denied'
$admin_id = $_SESSION['user_id']; // Log which admin made the decision

if (empty($request_id) || !in_array($decision, ['approved', 'denied'])) {
    // Handle invalid data
    $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Invalid request.'];
    header('Location: hr_dashboard.php');
    exit();
}

try {
    // Update the status of the request in the database
    $stmt = $pdo->prepare("UPDATE overtime_requests SET status = ?, approved_by_user_id = ? WHERE request_id = ?");
    $stmt->execute([$decision, $admin_id, $request_id]);

    // Set a success message to be displayed on the dashboard
    $_SESSION['flash_message'] = ['type' => 'success', 'body' => "Overtime request has been successfully " . $decision . "."];

} catch (PDOException $e) {
    // Set an error message if the database update fails
    $_SESSION['flash_message'] = ['type' => 'danger', 'body' => "Database error: " . $e->getMessage()];
}

// Redirect back to the live dashboard tab to see the result
header('Location: hr_dashboard.php?tab=live');
exit();
?>
