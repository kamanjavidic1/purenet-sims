<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403); // Forbidden
    echo "Access denied.";
    exit();
}

if (isset($_GET['ticket_id'])) {
    $ticket_id = intval($_GET['ticket_id']);

    try {
        $stmt = $pdo->prepare("
            SELECT
                jt.ticket_id,
                jt.job_type,
                jt.description,
                jt.scheduled_date,
                jt.status,
                jt.admin_notes,
                jt.technician_notes,
                jt.created_at,
                jt.updated_at,
                c.name AS client_name,
                c.contact_person,
                c.phone,
                c.email,
                c.address,
                c.location_coordinates,
                u.username AS technician_username,
                i.installation_id,
                i.installation_date AS actual_installation_date
            FROM
                job_tickets jt
            JOIN
                clients c ON jt.client_id = c.client_id
            LEFT JOIN
                users u ON jt.assigned_to_user_id = u.user_id
            LEFT JOIN
                installations i ON jt.installation_id = i.installation_id
            WHERE
                jt.ticket_id = ?
        ");
        $stmt->execute([$ticket_id]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($ticket) {
            echo '<p><strong>Ticket ID:</strong> ' . htmlspecialchars($ticket['ticket_id']) . '</p>';
            echo '<p><strong>Job Type:</strong> ' . htmlspecialchars(ucfirst($ticket['job_type'])) . '</p>';
            echo '<p><strong>Status:</strong> <span class="badge badge-' . str_replace(' ', '-', $ticket['status']) . '">' . htmlspecialchars(ucfirst($ticket['status'])) . '</span></p>';
            echo '<p><strong>Scheduled Date:</strong> ' . htmlspecialchars($ticket['scheduled_date']) . '</p>';
            echo '<p><strong>Assigned To:</strong> ' . htmlspecialchars($ticket['technician_username'] ?? 'N/A') . '</p>';
            echo '<p><strong>Description:</strong> ' . (empty($ticket['description']) ? 'N/A' : nl2br(htmlspecialchars($ticket['description']))) . '</p>';
            echo '<p><strong>Admin Notes:</strong> ' . (empty($ticket['admin_notes']) ? 'N/A' : nl2br(htmlspecialchars($ticket['admin_notes']))) . '</p>';
            echo '<p><strong>Technician Notes:</strong> ' . (empty($ticket['technician_notes']) ? 'N/A' : nl2br(htmlspecialchars($ticket['technician_notes']))) . '</p>';

            echo '<hr>';
            echo '<h5>Client Information:</h5>';
            echo '<p><strong>Client Name:</strong> ' . htmlspecialchars($ticket['client_name']) . '</p>';
            echo '<p><strong>Contact Person:</strong> ' . (empty($ticket['contact_person']) ? 'N/A' : htmlspecialchars($ticket['contact_person'])) . '</p>';
            echo '<p><strong>Phone:</strong> ' . (empty($ticket['phone']) ? 'N/A' : htmlspecialchars($ticket['phone'])) . '</p>';
            echo '<p><strong>Email:</strong> ' . (empty($ticket['email']) ? 'N/A' : htmlspecialchars($ticket['email'])) . '</p>';
            echo '<p><strong>Address:</strong> ' . (empty($ticket['address']) ? 'N/A' : htmlspecialchars($ticket['address'])) . '</p>';
            echo '<p><strong>Location Coordinates:</strong> ' . (empty($ticket['location_coordinates']) ? 'N/A' : htmlspecialchars($ticket['location_coordinates'])) . '</p>';

            if ($ticket['job_type'] === 'installation' && !empty($ticket['installation_id'])) {
                echo '<hr>';
                echo '<h5>Linked Installation:</h5>';
                echo '<p><strong>Installation ID:</strong> ' . htmlspecialchars($ticket['installation_id']) . '</p>';
                echo '<p><strong>Actual Installation Date:</strong> ' . htmlspecialchars($ticket['actual_installation_date']) . '</p>';
                // Optionally, fetch and display materials used for this installation here
            }

            echo '<hr>';
            echo '<p><small><strong>Created At:</strong> ' . htmlspecialchars($ticket['created_at']) . '</small></p>';
            echo '<p><small><strong>Last Updated:</strong> ' . htmlspecialchars($ticket['updated_at']) . '</small></p>';

        } else {
            echo '<div class="alert alert-warning">Ticket not found.</div>';
        }
    } catch (PDOException $e) {
        echo '<div class="alert alert-danger">Database error: ' . $e->getMessage() . '</div>';
    }
} else {
    echo '<div class="alert alert-danger">No ticket ID provided.</div>';
}
?>
