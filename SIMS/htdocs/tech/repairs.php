    <?php
    session_start();
    require_once '../db_connect.php';

    // Ensure this script is only accessible by technicians
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'technician') {
        http_response_code(403); // Forbidden
        echo json_encode(['error' => 'Unauthorized access.']);
        exit();
    }

    header('Content-Type: application/json'); // Set header to indicate JSON response

    $material_id = isset($_GET['material_id']) ? intval($_GET['material_id']) : 0;

    if ($material_id <= 0) {
        echo json_encode(['error' => 'Invalid material ID.']);
        exit();
    }

    $serialized_items = [];
    try {
        // Fetch serialized items for the given material_id that are 'in stock'
        $stmt = $pdo->prepare("
            SELECT
                inventory_id,
                serial_number
            FROM
                inventory
            WHERE
                material_id = ? AND is_serialized = 1 AND status = 'in stock'
            ORDER BY
                serial_number ASC
        ");
        $stmt->execute([$material_id]);
        $serialized_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($serialized_items);

    } catch (PDOException $e) {
        error_log("Error fetching serialized inventory: " . $e->getMessage());
        echo json_encode(['error' => 'Database error.']);
    }
    ?>
    
    