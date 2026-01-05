<?php
// Start the session only if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is an admin OR a customer care agent
// This condition now correctly allows both 'admin' and 'customercare' roles.
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'customercare')) {
    header('Location: ../index.php'); // Redirect to login if not authorized
    exit();
}

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include the database connection file (path adjusted)
require_once '../db_connect.php';

// Initialize message variables
$message = '';
$message_type = '';

// Check if the form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and retrieve form data
    $material_name = htmlspecialchars(trim($_POST['material_name']));
    $description = htmlspecialchars(trim($_POST['description'] ?? ''));
    $is_serialized = isset($_POST['is_serialized']) ? 1 : 0;
    $serial_number = htmlspecialchars(trim($_POST['serial_number'] ?? '')); // Use null coalescing for optional fields
    $quantity_input = intval($_POST['quantity'] ?? 1); // Quantity from input, default to 1

    $purchase_date = htmlspecialchars(trim($_POST['purchase_date'] ?? date('Y-m-d')));
    $notes = htmlspecialchars(trim($_POST['notes'] ?? ''));

    // Basic validation
    if (empty($material_name)) {
        $message = 'Material Name is required.';
        $message_type = 'danger';
    } elseif ($is_serialized && empty($serial_number)) {
        $message = 'Serial Number is required for serialized items.';
        $message_type = 'danger';
    } elseif (!$is_serialized && $quantity_input <= 0) { // Check quantity for non-serialized
        $message = 'Quantity must be greater than 0 for non-serialized items.';
        $message_type = 'danger';
    } else {
        try {
            // Start a transaction for atomicity
            $pdo->beginTransaction();

            // 1. Check if material type already exists in 'materials' table
            $stmt = $pdo->prepare("SELECT material_id FROM materials WHERE name = ?");
            $stmt->execute([$material_name]);
            $material = $stmt->fetch(PDO::FETCH_ASSOC);

            $material_id = null;

            if ($material) {
                // Material type exists, get its ID
                $material_id = $material['material_id'];
            } else {
                // Material type does not exist, insert new material type
                $stmt = $pdo->prepare("INSERT INTO materials (name, description, is_serialized) VALUES (?, ?, ?)");
                $stmt->execute([$material_name, $description, $is_serialized]);
                $material_id = $pdo->lastInsertId();
            }

            if ($material_id) {
                // 2. Insert into 'inventory' table
                if ($is_serialized) {
                    // For serialized items, insert one by one, quantity is always 1
                    // Use $serial_number directly as it's already sanitized
                    $stmt = $pdo->prepare("INSERT INTO inventory (material_id, serial_number, quantity, status, purchase_date, notes) VALUES (?, ?, 1, 'available', ?, ?)");
                    $stmt->execute([$material_id, $serial_number, $purchase_date, $notes]);
                    $message = "Serialized item '{$material_name}' with serial '{$serial_number}' added successfully!";
                    $message_type = 'success';
                } else {
                    // For non-serialized items, insert with the specified quantity
                    $stmt = $pdo->prepare("INSERT INTO inventory (material_id, serial_number, quantity, status, purchase_date, notes) VALUES (?, NULL, ?, 'available', ?, ?)");
                    $stmt->execute([$material_id, $quantity_input, $purchase_date, $notes]);
                    $message = "Non-serialized material '{$material_name}' (Quantity: {$quantity_input}) added successfully!";
                    $message_type = 'success';
                }
            } else {
                throw new Exception("Failed to get or create material ID.");
            }

            $pdo->commit();
            // No redirect here, message will be displayed on the same page.

        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($is_serialized && $e->getCode() == 23000) { // SQLSTATE for integrity constraint violation (e.g., duplicate serial)
                $message = "Error: Serial number '{$serial_number}' already exists. Please use a unique serial number.";
            } else {
                $message = "Database error: " . $e->getMessage();
            }
            $message_type = 'danger';
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = "Application error: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Material & Inventory</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body {
            font-family: "Inter", sans-serif;
            background: linear-gradient(135deg, #e0f2f7 0%, #c2e0f0 100%); /* Vibrant, soft gradient */
            color: #333;
        }
        .container {
            max-width: 800px;
            margin-top: 40px;
            margin-bottom: 40px;
            padding: 40px;
            background-color:#e8e8ca;
            border-radius: 20px; /* More pronounced rounded corners */
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15); /* Stronger, softer shadow */
            border: 1px solid #e0e0e0; /* Subtle border for definition */
        }
        h2 {
            color: #004085; /* Deep blue for headings */
            margin-bottom: 35px;
            text-align: center;
            font-weight: 800; /* Extra bold heading */
            font-size: 2.5em; /* Larger heading */
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .navbar {
            border-radius: 18px; /* Match container rounding */
            margin-bottom: 35px;
            background: linear-gradient(45deg, #007bff, #0056b3); /* Vibrant blue gradient */
            padding: 18px 30px; /* More padding */
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1); /* Clearer shadow */
        }
        .navbar-brand, .nav-link {
            color: white !important; /* White text on dark blue background */
            font-weight: 700; /* Bolder */
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .navbar-brand:hover, .nav-link:hover {
            color: #e0f2f7 !important; /* Lighter hover state */
            transform: translateY(-2px);
        }
        .nav-link.active {
            background-color: rgba(255, 255, 255, 0.2); /* White overlay for active */
            border-radius: 10px;
            transform: translateY(-1px);
        }
        .form-control, .form-select {
            border-radius: 10px;
            padding: 12px 15px;
            border: 1px solid #cce0f0; /* Softer border */
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.05);
        }
        .form-control:focus, .form-select:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.3rem rgba(0, 123, 255, 0.25);
        }
        .btn-primary {
            background: linear-gradient(45deg, #007bff, #0056b3); /* Vibrant blue gradient */
            border: none;
            border-radius: 10px; /* More rounded buttons */
            padding: 14px 28px; /* Larger padding */
            font-weight: 700; /* Bolder font */
            font-size: 1.2em;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1); /* Clearer button shadow */
        }
        .btn-primary:hover {
            background: linear-gradient(45deg, #0056b3, #004085); /* Darker hover gradient */
            transform: translateY(-2px) scale(1.02); /* Lift and slightly enlarge */
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
        }
        .alert {
            border-radius: 12px;
            padding: 18px 25px;
            font-size: 1.1em;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 5px solid; /* Accent border */
        }
        .alert-success { border-color: #28a745; background-color: #d4edda; color: #155724; }
        .alert-danger { border-color: #dc3545; background-color: #f8d7da; color: #721c24; }
        .form-check-input {
            margin-top: 0.3em;
            border-radius: 0.25em; /* Keep square for checkboxes */
            border-color: #cce0f0;
        }
        .form-check-label {
            color: #555;
            font-size: 1.05em;
        }
        .form-text {
            color: #777;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
    <div class="container">
        <nav class="navbar navbar-expand-lg navbar-light">
            <div class="container-fluid">
                <a class="navbar-brand" href="admin_dashboard.php">PureNet Admin</a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav me-auto">
                        <li class="nav-item">
                            <a class="nav-link" href="admin_dashboard.php">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" aria-current="page" href="add_materials.php">Add New Material</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="view_materials.php">View Materials</a>
                        </li>
                    </ul>
                    <ul class="navbar-nav">
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>

        <h2>Add New Material & Inventory Item</h2>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action=""> <!-- Changed action to empty string for self-submission -->
            <div class="mb-3">
                <label for="material_name" class="form-label">Material Name:</label>
                <input type="text" class="form-control" id="material_name" name="material_name" required value="<?php echo htmlspecialchars($_POST['material_name'] ?? ''); ?>">
            </div>
            <div class="mb-3">
                <label for="description" class="form-label">Description:</label>
                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="is_serialized" name="is_serialized" <?php echo (isset($_POST['is_serialized']) && $_POST['is_serialized']) ? 'checked' : ''; ?>>
                <label class="form-check-label" for="is_serialized">Is Serialized? (e.g., Router, ONT)</label>
            </div>

            <div id="serialized_fields" style="display: none;">
                <div class="mb-3">
                    <label for="serial_number" class="form-label">Serial Number:</label>
                    <input type="text" class="form-control" id="serial_number" name="serial_number" value="<?php echo htmlspecialchars($_POST['serial_number'] ?? ''); ?>">
                    <div class="form-text">Required if 'Is Serialized?' is checked.</div>
                </div>
            </div>

            <div id="non_serialized_fields" style="display: none;">
                <div class="mb-3">
                    <label for="quantity" class="form-label">Quantity (for bulk items like cable):</label>
                    <input type="number" class="form-control" id="quantity" name="quantity" min="1" value="<?php echo htmlspecialchars($_POST['quantity'] ?? 1); ?>">
                    <div class="form-text">This quantity is for initial input of bulk items.</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="purchase_date" class="form-label">Purchase Date:</label>
                <input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?php echo htmlspecialchars($_POST['purchase_date'] ?? date('Y-m-d')); ?>">
            </div>
            <div class="mb-3">
                <label for="notes" class="form-label">Notes (e.g., supplier, batch info):</label>
                <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-100">Add Material</button>
        </form>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        // JavaScript to toggle visibility of serial number/quantity fields
        document.addEventListener('DOMContentLoaded', function() {
            const isSerializedCheckbox = document.getElementById('is_serialized');
            const serializedFields = document.getElementById('serialized_fields');
            const nonSerializedFields = document.getElementById('non_serialized_fields');
            const serialNumberInput = document.getElementById('serial_number');
            const quantityInput = document.getElementById('quantity');

            function toggleFields() {
                if (isSerializedCheckbox.checked) {
                    serializedFields.style.display = 'block';
                    nonSerializedFields.style.display = 'none';
                    serialNumberInput.setAttribute('required', 'required');
                    quantityInput.removeAttribute('required'); // Not required if serialized
                    quantityInput.value = 1; // Reset quantity
                } else {
                    serializedFields.style.display = 'none';
                    nonSerializedFields.style.display = 'block';
                    serialNumberInput.removeAttribute('required');
                    serialNumberInput.value = ''; // Clear serial number
                    quantityInput.setAttribute('required', 'required'); // Quantity required for non-serialized
                }
            }

            // Initial call to set correct state
            toggleFields();

            // Add event listener for changes
            isSerializedCheckbox.addEventListener('change', toggleFields);
        });
    </script>
</body>
</html>
