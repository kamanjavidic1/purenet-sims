<?php
session_start();
require_once '../db_connect.php'; // Ensure this path is correct

// Allow both admin and customercare roles
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'customercare'])) {
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

// --- Data Collection ---
$name = trim($_POST['new_client_name'] ?? '');
$contact_person = trim($_POST['new_client_contact_person'] ?? '');
$phone = trim($_POST['new_client_phone'] ?? '');
$email = trim($_POST['new_client_email'] ?? '');
$address = trim($_POST['new_client_address'] ?? '');

// --- Server-Side Validation (Corrected) ---
// Only Name and Phone are required to match the form's UI
$errors = [];
if (empty($name)) {
    $errors[] = 'Client Name';
}
if (empty($phone)) {
    $errors[] = 'Phone';
}

if (!empty($errors)) {
    $error_message = 'The following fields are required: ' . implode(', ', $errors) . '.';
    echo json_encode(['success' => false, 'message' => $error_message]);
    exit();
}

// --- Database Insertion ---
try {
    $stmt = $pdo->prepare("INSERT INTO clients (name, contact_person, phone, email, address) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$name, $contact_person, $phone, $email, $address]);
    $new_client_id = $pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'message' => 'Client added successfully!',
        'client_id' => $new_client_id,
        'client_name' => htmlspecialchars($name) // Send back the name for the dropdown
    ]);

} catch (PDOException $e) {
    $error_message = "A database error occurred. Please try again.";
    // Provide a more specific error for duplicate entries
    if ($e->getCode() == 23000) { 
        $error_message = "A client with this name or phone number may already exist.";
    }
    echo json_encode(['success' => false, 'message' => $error_message]);
}
?>
