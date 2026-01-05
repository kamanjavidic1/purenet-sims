<?php
// =============================================================================
// A-SIMS: Attendance & Work Log AJAX Handler
// =============================================================================
// This script handles all background requests from the technician dashboard for
// clocking in/out, starting/stopping work, and requesting overtime.
// It now includes a geofence check with detailed error reporting.
// =============================================================================

require_once '../db_connect.php';
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Security check: Ensure user is a logged-in technician
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'technician') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

// =============================================================================
// Geofence Configuration (SUSPENDED)
// =============================================================================
/*
define('OFFICE_LATITUDE', -0.717871); 
define('OFFICE_LONGITUDE', 36.441160);
define('ALLOWED_RADIUS_METERS', 250);

function haversineDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // meters
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}
*/
// =============================================================================

header('Content-Type: application/json');
$technician_id = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

try {
    $pdo->beginTransaction();

    if ($action == 'clock_in') {
        // --- Geofence Validation (SUSPENDED) ---
        /*
        if (!isset($_POST['latitude']) || !isset($_POST['longitude'])) {
            throw new Exception("Could not get your location. Please enable location services and try again.");
        }
        $tech_lat = (float)$_POST['latitude'];
        $tech_lon = (float)$_POST['longitude'];
        $distance = haversineDistance(OFFICE_LATITUDE, OFFICE_LONGITUDE, $tech_lat, $tech_lon);

        if ($distance > ALLOWED_RADIUS_METERS) {
            $error_message = sprintf(
                "Clock-in failed. You must be within %d meters of the office. You are currently %.0f meters away. [Office: %f, %f | Your Device: %f, %f]",
                ALLOWED_RADIUS_METERS,
                $distance,
                OFFICE_LATITUDE,
                OFFICE_LONGITUDE,
                $tech_lat,
                $tech_lon
            );
            throw new Exception($error_message);
        }
        */
        // --- End Geofence Validation ---

        $notes = $_POST['notes'] ?? null;
        $is_overtime = (strpos($notes, 'APPROVED OVERTIME') === 0);
        $overtime_status = $is_overtime ? 'approved' : null;

        $stmt_check = $pdo->prepare("SELECT attendance_id FROM attendance WHERE user_id = ? AND clock_out_time IS NULL");
        $stmt_check->execute([$technician_id]);
        if ($stmt_check->fetch()) {
            throw new Exception("You are already clocked in.");
        }

        $stmt = $pdo->prepare("INSERT INTO attendance (user_id, clock_in_time, notes, overtime_status) VALUES (?, NOW(), ?, ?)");
        $stmt->execute([$technician_id, $notes, $overtime_status]);
        $attendance_id = $pdo->lastInsertId();

        if ($is_overtime) {
            $stmt_claim = $pdo->prepare("
                UPDATE overtime_requests 
                SET attendance_id = ? 
                WHERE user_id = ? AND request_date = CURDATE() AND status = 'approved' AND attendance_id IS NULL 
                LIMIT 1
            ");
            $stmt_claim->execute([$attendance_id, $technician_id]);
        }
        
        echo json_encode(['success' => true, 'message' => 'Clocked in successfully!', 'attendance_id' => $attendance_id]);

    } elseif ($action == 'clock_out') {
        $attendance_id = $_POST['attendance_id'];
        
        $stmt_check_work = $pdo->prepare("SELECT log_id FROM work_logs WHERE attendance_id = ? AND end_time IS NULL");
        $stmt_check_work->execute([$attendance_id]);
        if ($stmt_check_work->fetch()) {
            throw new Exception("You must stop your active work log before clocking out.");
        }

        $stmt = $pdo->prepare("UPDATE attendance SET clock_out_time = NOW(), total_hours = TIMESTAMPDIFF(SECOND, clock_in_time, NOW()) / 3600 WHERE attendance_id = ? AND user_id = ?");
        $stmt->execute([$attendance_id, $technician_id]);

        echo json_encode(['success' => true, 'message' => 'Clocked out successfully!']);

    } elseif ($action == 'start_work') {
        $attendance_id = $_POST['attendance_id'];
        $ticket_id = $_POST['ticket_id'];

        $stmt_check = $pdo->prepare("SELECT log_id FROM work_logs WHERE attendance_id = ? AND end_time IS NULL");
        $stmt_check->execute([$attendance_id]);
        if ($stmt_check->fetch()) {
            throw new Exception("You are already working on a ticket. Please stop the current work log first.");
        }

        $stmt = $pdo->prepare("INSERT INTO work_logs (attendance_id, ticket_id, start_time) VALUES (?, ?, NOW())");
        $stmt->execute([$attendance_id, $ticket_id]);
        $log_id = $pdo->lastInsertId();

        $stmt_ticket = $pdo->prepare("UPDATE job_tickets SET status = 'in progress' WHERE ticket_id = ?");
        $stmt_ticket->execute([$ticket_id]);

        echo json_encode(['success' => true, 'message' => 'Work started on ticket #'.$ticket_id, 'log_id' => $log_id]);

    } elseif ($action == 'stop_work') {
        $log_id = $_POST['log_id'];

        $stmt = $pdo->prepare("UPDATE work_logs SET end_time = NOW() WHERE log_id = ?");
        $stmt->execute([$log_id]);

        echo json_encode(['success' => true, 'message' => 'Work stopped.']);

    } elseif ($action == 'request_overtime') {
        $reason = trim($_POST['reason'] ?? '');
        $ticket_id = $_POST['ticket_id'] ?? null;
        if (empty($reason) || empty($ticket_id)) {
            throw new Exception("A ticket and reason for the overtime request are required.");
        }

        $stmt_check = $pdo->prepare("SELECT request_id FROM overtime_requests WHERE user_id = ? AND request_date = CURDATE() AND status IN ('pending', 'approved')");
        $stmt_check->execute([$technician_id]);
        if ($stmt_check->fetch()) {
            throw new Exception("You already have a pending or approved overtime request for today.");
        }

        $stmt = $pdo->prepare("INSERT INTO overtime_requests (user_id, request_date, reason, ticket_id) VALUES (?, CURDATE(), ?, ?)");
        $stmt->execute([$technician_id, $reason, $ticket_id]);

        echo json_encode(['success' => true, 'message' => 'Overtime request submitted successfully.']);

    } else {
        throw new Exception("Invalid action specified.");
    }

    $pdo->commit();

} catch (Exception $e) {
    if($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>
