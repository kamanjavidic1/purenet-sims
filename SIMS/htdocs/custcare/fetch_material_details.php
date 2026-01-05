<?php
session_start();
require_once '../db_connect.php'; // Adjust path as needed

// Ensure the user is logged in and is a customercare agent
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customercare') {
    // For AJAX requests, send a 403 Forbidden status
    http_response_code(403);
    echo "Access denied.";
    exit();
}

// Ensure inventory_id is provided and is a valid integer
if (!isset($_GET['inventory_id']) || !filter_var($_GET['inventory_id'], FILTER_VALIDATE_INT)) {
    http_response_code(400); // Bad Request
    echo "Invalid material ID provided.";
    exit();
}

$inventory_id = intval($_GET['inventory_id']);

try {
    // Fetch detailed information for the specific inventory item
    $stmt = $pdo->prepare("
        SELECT
            i.inventory_id,
            m.name AS material_name,
            m.description AS material_description,
            m.is_serialized,
            i.serial_number,
            i.quantity,
            i.status,
            i.location,
            i.last_updated
        FROM
            inventory i
        JOIN
            materials m ON i.material_id = m.material_id
        WHERE
            i.inventory_id = ?
    ");
    $stmt->execute([$inventory_id]);
    $material = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($material) {
        // Format the output for the modal body
        echo '<div class="container-fluid">';
        echo '<h5><strong>Material Name:</strong> ' . htmlspecialchars($material['material_name']) . '</h5>';
        echo '<p><strong>Description:</strong> ' . (empty($material['material_description']) ? 'N/A' : htmlspecialchars($material['material_description'])) . '</p>';
        echo '<p><strong>Type:</strong> ' . ($material['is_serialized'] ? 'Serialized Item' : 'Bulk Item') . '</p>';
        if ($material['is_serialized']) {
            echo '<p><strong>Serial Number:</strong> ' . (empty($material['serial_number']) ? 'N/A' : htmlspecialchars($material['serial_number'])) . '</p>';
        } else {
            echo '<p><strong>Quantity:</strong> ' . htmlspecialchars($material['quantity']) . '</p>';
        }
        echo '<p><strong>Current Status:</strong> ';
        $status_class = '';
        $display_status = ucfirst(str_replace('_', ' ', $material['status']));

        if ($material['status'] === 'available') {
            if ($material['is_serialized'] == 0 && $material['quantity'] <= 5) {
                $status_class = 'badge-low-stock';
                $display_status = 'Low Stock';
            } else {
                $status_class = 'badge-available';
            }
        } elseif ($material['status'] === 'out_of_stock') {
            $status_class = 'badge-out-of-stock';
            $display_status = 'Out of Stock';
        } else {
            $status_class = 'badge-secondary'; // Default for other statuses
        }
        echo '<span class="badge ' . $status_class . '">' . htmlspecialchars($display_status) . '</span></p>';

        echo '<p><strong>Location:</strong> ' . (empty($material['location']) ? 'N/A' : htmlspecialchars($material['location'])) . '</p>';
        echo '<p><strong>Last Updated:</strong> ' . htmlspecialchars($material['last_updated']) . '</p>';
        echo '</div>';

    } else {
        http_response_code(404); // Not Found
        echo '<div class="alert alert-danger">Material details not found for ID: ' . htmlspecialchars($inventory_id) . '</div>';
    }

} catch (PDOException $e) {
    http_response_code(500); // Internal Server Error
    echo '<div class="alert alert-danger">Database error: ' . $e->getMessage() . '</div>';
    error_log("Error fetching material details: " . $e->getMessage());
}
?>
