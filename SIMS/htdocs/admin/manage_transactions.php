<?php
session_start(); // Start the session

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php'); // Redirect to login if not authorized
    exit();
}

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once '../db_connect.php'; // Adjust path for db_connect.php

$message = '';
$message_type = '';

// --- Fetch necessary data for dropdowns and internal account mapping ---
$accounts = [];
$expense_categories = [];
$revenue_sources = [];
$asset_accounts = []; // Specifically for Cash/Bank
$revenue_accounts = []; // Specifically for Revenue accounts (e.g., Installation Fees, Service Fees)
$expense_accounts = []; // Specifically for Expense accounts (e.g., Material Purchases, Rent)

// Store specific account IDs for internal mapping
$cash_account_id = null;
$bank_account_id = null;
$accounts_receivable_id = null; // Useful if you want to track money owed to you

try {
    // Fetch all accounts
    $stmt_accounts = $pdo->query("SELECT account_id, account_name, account_type FROM accounts ORDER BY account_name ASC");
    $accounts_raw = $stmt_accounts->fetchAll(PDO::FETCH_ASSOC);

    foreach ($accounts_raw as $account) {
        $accounts[$account['account_id']] = $account; // Store by ID for easy lookup
        if ($account['account_type'] === 'asset') {
            $asset_accounts[] = $account;
            if ($account['account_name'] === 'Cash') {
                $cash_account_id = $account['account_id'];
            } elseif ($account['account_name'] === 'Bank Account') {
                $bank_account_id = $account['account_id'];
            } elseif ($account['account_name'] === 'Accounts Receivable') {
                $accounts_receivable_id = $account['account_id'];
            }
        } elseif ($account['account_type'] === 'revenue') {
            $revenue_accounts[] = $account;
        } elseif ($account['account_type'] === 'expense') {
            $expense_accounts[] = $account;
        }
    }

    // Fetch expense categories
    $stmt_exp_cat = $pdo->query("SELECT category_id, category_name FROM expense_categories ORDER BY category_name ASC");
    $expense_categories = $stmt_exp_cat->fetchAll(PDO::FETCH_ASSOC);

    // Fetch revenue sources
    $stmt_rev_src = $pdo->query("SELECT source_id, source_name FROM revenue_sources ORDER BY source_name ASC");
    $revenue_sources = $stmt_rev_src->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Database error fetching dropdown data: " . $e->getMessage();
    $message_type = 'danger';
    error_log("Manage Transactions PDOException (fetch dropdowns): " . $e->getMessage());
} catch (Exception $e) {
    $message = "Application error fetching dropdown data: " . $e->getMessage();
    $message_type = 'danger';
    error_log("Manage Transactions Exception (fetch dropdowns): " . $e->getMessage());
}


// --- Handle form submission for adding, editing, or deleting a transaction ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        $pdo->beginTransaction();

        switch ($action) {
            case 'add_transaction':
                $transaction_date = htmlspecialchars(trim($_POST['transaction_date']));
                $description = htmlspecialchars(trim($_POST['description']));
                $amount = filter_var($_POST['amount'], FILTER_VALIDATE_FLOAT);
                $transaction_type = htmlspecialchars(trim($_POST['transaction_type'])); // 'income' or 'expense'
                $payment_account_id = filter_var($_POST['payment_account_id'], FILTER_VALIDATE_INT); // This is the Cash/Bank account
                $category_source_id = filter_var($_POST['category_source_id'], FILTER_VALIDATE_INT); // This is expense_category_id or revenue_source_id

                $debit_account_id = null;
                $credit_account_id = null;
                $expense_category_id_for_db = null;
                $revenue_source_id_for_db = null;

                $errors = [];

                // Basic validation
                if (empty($transaction_date)) { $errors[] = "Transaction Date is required."; }
                if (empty($description)) { $errors[] = "Description is required."; }
                if ($amount === false || $amount <= 0) { $errors[] = "Amount must be a positive number."; }
                if ($payment_account_id === false || $payment_account_id <= 0) { $errors[] = "Payment/Receipt Account (Cash/Bank) is required."; }
                if ($category_source_id === false || $category_source_id <= 0) { $errors[] = "Category/Source is required for this transaction type."; }

                // Determine Debit and Credit accounts based on transaction type
                if ($transaction_type === 'income') {
                    $debit_account_id = $payment_account_id; // Cash or Bank is debited
                    $revenue_source_id_for_db = $category_source_id;

                    $selected_revenue_source_name = '';
                    foreach ($revenue_sources as $rs) {
                        if ($rs['source_id'] == $revenue_source_id_for_db) {
                            $selected_revenue_source_name = $rs['source_name'];
                            break;
                        }
                    }

                    if (strpos($selected_revenue_source_name, 'Installation') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Installation Fees'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_revenue_source_name, 'Service') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Service Fees'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_revenue_source_name, 'Product') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Product Sales'; }))[0]['account_id'] ?? null;
                    } else {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Other Income'; }))[0]['account_id'] ?? null;
                        if ($credit_account_id === null && !empty($revenue_accounts)) {
                             $credit_account_id = $revenue_accounts[0]['account_id']; // Fallback to first available revenue account
                        }
                    }
                    if ($credit_account_id === null) { $errors[] = "A suitable Revenue Account could not be determined. Please ensure your accounts are set up correctly."; }

                } elseif ($transaction_type === 'expense') {
                    $credit_account_id = $payment_account_id; // Cash or Bank is credited
                    $expense_category_id_for_db = $category_source_id;

                    $selected_expense_category_name = '';
                    foreach ($expense_categories as $ec) {
                        if ($ec['category_id'] == $expense_category_id_for_db) {
                            $selected_expense_category_name = $ec['category_name'];
                            break;
                        }
                    }

                    if (strpos($selected_expense_category_name, 'Material') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Material Purchases'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Salaries') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Salaries'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Rent') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Rent'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Utilities') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Utilities'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Transportation') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Transportation'; }))[0]['account_id'] ?? null;
                    } else {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Miscellaneous Expenses'; }))[0]['account_id'] ?? null;
                        if ($debit_account_id === null && !empty($expense_accounts)) {
                             $debit_account_id = $expense_accounts[0]['account_id']; // Fallback to first available expense account
                        }
                    }
                    if ($debit_account_id === null) { $errors[] = "A suitable Expense Account could not be determined. Please ensure your accounts are set up correctly."; }

                } else {
                    $errors[] = "Invalid transaction type selected.";
                }

                if (!empty($errors)) {
                    $message = "Please correct the following issues:<br>" . implode("<br>", $errors);
                    $message_type = 'danger';
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO transactions (
                            transaction_date, description, amount,
                            debit_account_id, credit_account_id,
                            expense_category_id, revenue_source_id,
                            related_entity_type, related_entity_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $transaction_date, $description, $amount,
                        $debit_account_id, $credit_account_id,
                        $expense_category_id_for_db, $revenue_source_id_for_db,
                        'none', NULL // Manual transactions are not related to specific entities initially
                    ]);
                    $message = "Transaction added successfully!";
                    $message_type = 'success';
                }
                break;

            case 'edit_transaction':
                $transaction_id = filter_var($_POST['edit_transaction_id'], FILTER_VALIDATE_INT);
                $transaction_date = htmlspecialchars(trim($_POST['edit_transaction_date']));
                $description = htmlspecialchars(trim($_POST['edit_description']));
                $amount = filter_var($_POST['edit_amount'], FILTER_VALIDATE_FLOAT);
                $transaction_type = htmlspecialchars(trim($_POST['edit_transaction_type']));
                $payment_account_id = filter_var($_POST['edit_payment_account_id'], FILTER_VALIDATE_INT);
                $category_source_id = filter_var($_POST['edit_category_source_id'], FILTER_VALIDATE_INT);

                $debit_account_id = null;
                $credit_account_id = null;
                $expense_category_id_for_db = null;
                $revenue_source_id_for_db = null;

                $errors = [];

                if ($transaction_id === false || $transaction_id <= 0) { $errors[] = "Invalid Transaction ID for edit."; }
                if (empty($transaction_date)) { $errors[] = "Transaction Date is required."; }
                if (empty($description)) { $errors[] = "Description is required."; }
                if ($amount === false || $amount <= 0) { $errors[] = "Amount must be a positive number."; }
                if ($payment_account_id === false || $payment_account_id <= 0) { $errors[] = "Payment/Receipt Account (Cash/Bank) is required."; }
                if ($category_source_id === false || $category_source_id <= 0) { $errors[] = "Category/Source is required for this transaction type."; }

                // Determine Debit and Credit accounts based on transaction type (similar to add)
                if ($transaction_type === 'income') {
                    $debit_account_id = $payment_account_id;
                    $revenue_source_id_for_db = $category_source_id;
                    $expense_category_id_for_db = NULL; // Ensure expense category is null for income

                    $selected_revenue_source_name = '';
                    foreach ($revenue_sources as $rs) {
                        if ($rs['source_id'] == $revenue_source_id_for_db) {
                            $selected_revenue_source_name = $rs['source_name'];
                            break;
                        }
                    }
                    if (strpos($selected_revenue_source_name, 'Installation') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Installation Fees'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_revenue_source_name, 'Service') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Service Fees'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_revenue_source_name, 'Product') !== false) {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Revenue - Product Sales'; }))[0]['account_id'] ?? null;
                    } else {
                        $credit_account_id = array_values(array_filter($revenue_accounts, function($acc) { return $acc['account_name'] === 'Other Income'; }))[0]['account_id'] ?? null;
                        if ($credit_account_id === null && !empty($revenue_accounts)) { $credit_account_id = $revenue_accounts[0]['account_id']; }
                    }
                    if ($credit_account_id === null) { $errors[] = "A suitable Revenue Account could not be determined for edit."; }

                } elseif ($transaction_type === 'expense') {
                    $credit_account_id = $payment_account_id;
                    $expense_category_id_for_db = $category_source_id;
                    $revenue_source_id_for_db = NULL; // Ensure revenue source is null for expense

                    $selected_expense_category_name = '';
                    foreach ($expense_categories as $ec) {
                        if ($ec['category_id'] == $expense_category_id_for_db) {
                            $selected_expense_category_name = $ec['category_name'];
                            break;
                        }
                    }
                    if (strpos($selected_expense_category_name, 'Material') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Material Purchases'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Salaries') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Salaries'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Rent') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Rent'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Utilities') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Utilities'; }))[0]['account_id'] ?? null;
                    } elseif (strpos($selected_expense_category_name, 'Transportation') !== false) {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Expenses - Transportation'; }))[0]['account_id'] ?? null;
                    } else {
                        $debit_account_id = array_values(array_filter($expense_accounts, function($acc) { return $acc['account_name'] === 'Miscellaneous Expenses'; }))[0]['account_id'] ?? null;
                        if ($debit_account_id === null && !empty($expense_accounts)) { $debit_account_id = $expense_accounts[0]['account_id']; }
                    }
                    if ($debit_account_id === null) { $errors[] = "A suitable Expense Account could not be determined for edit."; }
                } else {
                    $errors[] = "Invalid transaction type selected for edit.";
                }

                if (!empty($errors)) {
                    $message = "Please correct the following issues for edit:<br>" . implode("<br>", $errors);
                    $message_type = 'danger';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE transactions SET
                            transaction_date = ?, description = ?, amount = ?,
                            debit_account_id = ?, credit_account_id = ?,
                            expense_category_id = ?, revenue_source_id = ?,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE transaction_id = ?
                    ");
                    $stmt->execute([
                        $transaction_date, $description, $amount,
                        $debit_account_id, $credit_account_id,
                        $expense_category_id_for_db, $revenue_source_id_for_db,
                        $transaction_id
                    ]);
                    $message = "Transaction #{$transaction_id} updated successfully!";
                    $message_type = 'success';
                }
                break;

            case 'delete_transaction':
                $transaction_id = filter_var($_POST['delete_transaction_id'], FILTER_VALIDATE_INT);
                if ($transaction_id === false || $transaction_id <= 0) {
                    $message = "Invalid Transaction ID for delete.";
                    $message_type = 'danger';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM transactions WHERE transaction_id = ?");
                    $stmt->execute([$transaction_id]);
                    $message = "Transaction #{$transaction_id} deleted successfully.";
                    $message_type = 'success';
                }
                break;

            default:
                $message = "Invalid action requested.";
                $message_type = 'danger';
                break;
        }

        $pdo->commit();

        // --- POST-Redirect-GET ---
        $_SESSION['form_message'] = $message;
        $_SESSION['form_message_type'] = $message_type;
        header('Location: manage_transactions.php'); // Redirect to prevent resubmission
        exit();

    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "Database error: " . $e->getMessage();
        $message_type = 'danger';
        error_log("Manage Transactions PDOException: " . $e->getMessage());
    } catch (Exception $e) {
        $pdo->rollBack();
        $message = "Application error: " . $e->getMessage();
        $message_type = 'danger';
        error_log("Manage Transactions Exception: " . $e->getMessage());
    }
}

// Check for messages from previous POST-Redirect-GET
if (isset($_SESSION['form_message'])) {
    $message = $_SESSION['form_message'];
    $message_type = $_SESSION['form_message_type'];
    unset($_SESSION['form_message']);
    unset($_SESSION['form_message_type']);
}

// --- Fetch all transactions for display ---
$transactions = [];
try {
    $stmt_transactions = $pdo->query("
        SELECT
            t.transaction_id,
            t.transaction_date,
            t.description,
            t.amount,
            t.debit_account_id,
            t.credit_account_id,
            COALESCE(ec.category_name, 'N/A') AS expense_category_name, -- Use COALESCE
            COALESCE(rs.source_name, 'N/A') AS revenue_source_name,     -- Use COALESCE
            t.expense_category_id,
            t.revenue_source_id,
            t.related_entity_type,
            t.related_entity_id,
            t.created_at,
            COALESCE(da.account_name, 'Unknown Account') AS debit_account_name,   -- Use COALESCE
            COALESCE(ca.account_name, 'Unknown Account') AS credit_account_name   -- Use COALESCE
        FROM
            transactions t
        LEFT JOIN -- Changed to LEFT JOIN
            accounts da ON t.debit_account_id = da.account_id
        LEFT JOIN -- Changed to LEFT JOIN
            accounts ca ON t.credit_account_id = ca.account_id
        LEFT JOIN
            expense_categories ec ON t.expense_category_id = ec.category_id
        LEFT JOIN
            revenue_sources rs ON t.revenue_source_id = rs.source_id
        ORDER BY
            t.transaction_date DESC, t.transaction_id DESC
    ");
    $transactions = $stmt_transactions->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $message .= (empty($message) ? '' : '<br>') . "Database error fetching transactions: " . $e->getMessage();
    $message_type = 'danger';
    error_log("Manage Transactions PDOException (fetch transactions): " . $e->getMessage());
}

// Prepare data for JavaScript (for client-side editing/deleting)
$all_transactions_data = json_encode($transactions);
$all_accounts_data = json_encode($accounts_raw); // Pass raw accounts for full details
$all_expense_categories_data = json_encode($expense_categories);
$all_revenue_sources_data = json_encode($revenue_sources);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Transactions - PureNet Inventory</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts - Roboto for Material Design feel -->
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background: #f4f6f9; /* Light gray background */
            color: #333;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            overflow-x: hidden;
        }
        .wrapper {
            display: flex;
            width: 100%;
            flex-grow: 1;
        }
        .sidebar {
            width: 280px;
            min-width: 280px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background: #212529; /* Dark background for sidebar */
            color: white;
            padding-top: 20px;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            transition: all 0.3s ease;
        }
        .sidebar.collapsed {
            margin-left: -280px;
        }
        .sidebar .sidebar-header {
            text-align: center;
            padding: 20px 0;
            margin-bottom: 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .sidebar .sidebar-header h3 {
            color: white;
            font-weight: 700;
            font-size: 1.8em;
            margin-bottom: 0;
        }
        .sidebar ul.components {
            padding: 20px 0;
            list-style: none;
        }
        .sidebar ul.components li {
            position: relative;
        }
        .sidebar ul.components li a {
            padding: 15px 25px;
            display: block;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            border-left: 5px solid transparent; /* For active indicator */
        }
        .sidebar ul.components li a:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.1);
            border-left: 5px solid #007bff; /* Primary blue on hover */
        }
        .sidebar ul.components li.active > a,
        .sidebar ul.components li a.active {
            color: #fff;
            background: rgba(0, 123, 255, 0.8); /* Primary blue for active */
            border-left: 5px solid #007bff;
        }
        .sidebar ul.components li a .dropdown-toggle::after {
            float: right;
            margin-top: 8px;
        }
        .sidebar ul ul a {
            padding-left: 45px !important;
            background: #343a40; /* Slightly lighter for sub-menu */
            font-size: 0.9em;
            border-left: none;
        }
        .sidebar ul ul a:hover {
            background: #495057;
            border-left: none;
        }

        .main-content {
            width: calc(100% - 280px);
            margin-left: 280px;
            padding: 30px;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }
        .main-content.shifted {
            margin-left: 0;
            width: 100%;
        }

        .top-navbar {
            background-color: #ffffff;
            padding: 15px 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .top-navbar .navbar-brand {
            color: #007bff !important;
            font-weight: 700;
            font-size: 1.6em;
        }
        .top-navbar .nav-link {
            color: #555 !important;
            font-weight: 500;
            transition: color 0.3s ease;
        }
        .top-navbar .nav-link:hover {
            color: #007bff !important;
        }
        .top-navbar .btn-toggle-sidebar {
            background: none;
            border: none;
            color: #555;
            font-size: 1.5em;
            cursor: pointer;
            padding: 0 10px;
            transition: color 0.3s ease;
        }
        .top-navbar .btn-toggle-sidebar:hover {
            color: #007bff;
        }

        .container-fluid-content {
            padding: 30px;
            background-color: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            flex-grow: 1;
        }

        h2 {
            color: #343a40;
            margin-bottom: 35px;
            text-align: center;
            font-weight: 700;
            font-size: 2.2em;
        }
        h4 {
            color: #0056b3;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .card {
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: none;
        }
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.12);
        }
        .card-title {
            color: #343a40;
            font-weight: 600;
            font-size: 1.3em;
            margin-bottom: 15px;
        }
        .card-body {
            padding: 25px;
        }
        .alert {
            border-radius: 8px;
            padding: 15px 20px;
            font-size: 1em;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .alert-success { border-left: 5px solid #28a745; background-color: #d4edda; color: #155724; }
        .alert-danger { border-left: 5px solid #dc3545; background-color: #f8d7da; color: #721c24; }
        .alert-info { border-left: 5px solid #17a2b8; background-color: #d1ecf1; color: #0c5460; }

        .form-control, .form-select {
            border-radius: 8px;
            padding: 12px 15px;
            border: 1px solid #dee2e6;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.05);
        }
        .form-control:focus, .form-select:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }
        .btn-primary {
            background: #007bff;
            border: none;
            color: white;
            transition: all 0.3s ease;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(0, 123, 255, 0.2);
        }
        .btn-primary:hover {
            background: #0056b3;
            transform: translateY(-2px);
            box-shadow: 0 5px 12px rgba(0,0,0,0.15);
        }
        .btn-secondary {
            background: #6c757d;
            border: none;
            color: white;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 5px 12px rgba(0,0,0,0.15);
        }
        .table {
            margin-top: 20px;
            border-radius: 8px;
            /* overflow: hidden; */ /* Managed by table-scroll-container */
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .table thead {
            background-color: #007bff;
            color: white;
        }
        .table th, .table td {
            vertical-align: middle;
            padding: 12px 15px;
        }
        .footer {
            background: #ffffff;
            color: #555;
            padding: 20px 0;
            text-align: center;
            margin-top: 40px;
            border-top: 1px solid #eee;
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.05);
            width: 100%;
        }
        .footer p {
            margin-bottom: 5px;
            font-size: 0.9em;
        }
        .footer a {
            color: #007bff;
            text-decoration: none;
        }
        .footer a:hover {
            text-decoration: underline;
            color: #0056b3;
        }

        /* Styles for scrollable table container */
        .table-scroll-container {
            max-height: 60vh; /* Responsive max height, adjust as needed */
            overflow-y: auto;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-top: 25px;
        }
        .table-scroll-container table {
            margin-top: 0; /* Remove default table margin-top */
            margin-bottom: 0; /* Remove default table margin-bottom */
            border-radius: 0; /* Remove default table border-radius */
            box-shadow: none; /* Remove default table shadow */
            border: none; /* Remove default table border */
            width: 100%; /* Ensure table takes full width of container */
        }
        .table-scroll-container thead th {
            position: sticky;
            top: 0;
            background: #007bff; /* Use a solid color for sticky header background */
            z-index: 10;
        }

        /* New styles for sorting and filtering */
        .filter-sort-controls {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            border: 1px solid #e9ecef;
        }
        .filter-sort-controls .form-label {
            font-weight: 600;
            color: #343a40;
            margin-bottom: 8px;
        }
        .filter-sort-controls .form-control,
        .filter-sort-controls .form-select {
            border-color: #ced4da;
        }
        .sortable-header {
            cursor: pointer;
            position: relative;
            padding-right: 25px !important; /* Make space for sort icons */
        }
        .sortable-header .sort-icon {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 0.8em;
            opacity: 0.6;
        }
        .sortable-header.asc .sort-icon::after {
            content: ' \25B2'; /* Up arrow for ascending */
            opacity: 1;
        }
        .sortable-header.desc .sort-icon::after {
            content: ' \25BC'; /* Down arrow for descending */
            opacity: 1;
        }
        .sortable-header:not(.asc):not(.desc) .sort-icon::after {
            content: ' \21C5'; /* Up-down arrow for unsorted */
        }


        /* Responsive adjustments */
        @media (max-width: 768px) {
            .sidebar {
                width: 0;
                min-width: 0;
                padding-top: 0;
                overflow: hidden;
            }
            .sidebar.active {
                margin-left: 0;
                width: 280px;
                min-width: 280px;
            }
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 15px;
            }
            .main-content.shifted {
                margin-left: 280px;
            }
            .top-navbar .btn-toggle-sidebar {
                display: block;
            }
            .table-responsive {
                border: none; /* Remove default Bootstrap responsive table border */
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="sidebar">
            <div class="sidebar-header">
                <h3>PureNet Admin</h3>
            </div>
            <ul class="list-unstyled components">
                <li>
                    <a href="admin_dashboard.php">Dashboard</a>
                </li>
                <li>
                    <a href="#materialsSubmenu" data-bs-toggle="collapse" aria-expanded="false" class="dropdown-toggle">Materials</a>
                    <ul class="collapse list-unstyled" id="materialsSubmenu">
                        <li>
                            <a href="add_materials.php">Add New Material Item</a>
                        </li>
                        <li>
                            <a href="view_materials.php">View Inventory & Serials</a>
                        </li>
                        <li>
                            <a href="manage_materials.php">Manage Material Types</a>
                        </li>
                    </ul>
                </li>
                <li>
                    <a href="manage_users.php">Manage Users</a>
                </li>
                <li>
                    <a href="manage_clients.php">Manage Clients</a>
                </li>
                <li>
                    <a href="view_all_installations.php">All Installations</a>
                </li>
                <li>
                    <a href="inventory_adjustments.php">Inventory Adjustments</a>
                </li>
                <li>
                    <a href="#jobTicketsSubmenu" data-bs-toggle="collapse" aria-expanded="false" class="dropdown-toggle">Job Tickets</a>
                    <ul class="collapse list-unstyled" id="jobTicketsSubmenu">
                        <li>
                            <a href="create_job_ticket.php">Create New Ticket</a>
                        </li>
                        <li>
                            <a href="manage_job_tickets.php">Manage All Tickets</a>
                        </li>
                    </ul>
                </li>
                <li class="active">
                    <a href="#accountingSubmenu" data-bs-toggle="collapse" aria-expanded="true" class="dropdown-toggle">Accounting</a>
                    <ul class="collapse show list-unstyled" id="accountingSubmenu">
                        <li>
                            <a href="accounting_dashboard.php">Accounting Dashboard</a>
                        </li>
                        <li class="active">
                            <a href="manage_transactions.php">Manage Transactions</a>
                        </li>
                    </ul>
                </li>
                <li>
                    <a href="analytics.php">Analytics (Detailed)</a>
                </li>
                <li>
                    <a href="../logout.php">Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
                </li>
            </ul>
        </nav>

        <!-- Page Content -->
        <div id="content" class="main-content">
            <nav class="navbar navbar-expand-lg top-navbar">
                <div class="container-fluid">
                    <button type="button" id="sidebarCollapse" class="btn btn-toggle-sidebar d-md-none">
                        &#9776; <!-- Hamburger icon -->
                    </button>
                    <a class="navbar-brand ms-auto" href="#">Manage Transactions</a>
                    <ul class="navbar-nav ms-auto d-none d-lg-flex">
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="container-fluid-content">
                <h2>Manage Financial Transactions</h2>
                <p class="text-center text-muted mb-4">Add new income or expense transactions, and view all recorded financial movements.</p>

                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="card mb-5">
                    <div class="card-body">
                        <h4 class="card-title mb-3">Add New Transaction</h4>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="add_transaction">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="transaction_date" class="form-label">Transaction Date <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="amount" class="form-label">Amount (Ksh) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0.01" class="form-control" id="amount" name="amount" placeholder="e.g., 1500.00" required>
                                </div>
                                <div class="col-12">
                                    <label for="description" class="form-label">Description <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="description" name="description" rows="2" placeholder="e.g., Monthly income from installations, Office rent payment" required></textarea>
                                </div>

                                <div class="col-md-6">
                                    <label for="transaction_type" class="form-label">Transaction Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="transaction_type" name="transaction_type" required>
                                        <option value="">-- Select Type --</option>
                                        <option value="income">Income</option>
                                        <option value="expense">Expense</option>
                                    </select>
                                </div>

                                <div class="col-md-6" id="payment_receipt_account_field" style="display: none;">
                                    <label for="payment_account_id" class="form-label" id="payment_account_label">Received Into / Paid From <span class="text-danger">*</span></label>
                                    <select class="form-select" id="payment_account_id" name="payment_account_id">
                                        <option value="">-- Select Account --</option>
                                        <?php foreach ($asset_accounts as $account): ?>
                                            <option value="<?php echo htmlspecialchars($account['account_id']); ?>">
                                                <?php echo htmlspecialchars($account['account_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6" id="category_source_field" style="display: none;">
                                    <label for="category_source_id" class="form-label" id="category_source_label">Category / Source <span class="text-danger">*</span></label>
                                    <select class="form-select" id="category_source_id" name="category_source_id">
                                        <option value="">-- Select --</option>
                                        <!-- Options will be dynamically loaded by JS -->
                                    </select>
                                </div>

                                <div class="col-12 text-center mt-4">
                                    <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-plus-circle me-2"></i>Add Transaction</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <h4 class="mb-3">All Transactions</h4>

                <!-- Filter and Sort Controls -->
                <div class="filter-sort-controls">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="transactionSearch" class="form-label">Search Transactions:</label>
                            <input type="text" class="form-control" id="transactionSearch" placeholder="ID, Description, Account, Category/Source...">
                        </div>
                        <div class="col-md-6">
                            <label for="transactionSort" class="form-label">Sort By:</label>
                            <select class="form-select" id="transactionSort">
                                <option value="transaction_date_desc">Transaction Date (Newest First)</option>
                                <option value="transaction_date_asc">Transaction Date (Oldest First)</option>
                                <option value="transaction_id_asc">Transaction ID (Ascending)</option>
                                <option value="transaction_id_desc">Transaction ID (Descending)</option>
                                <option value="amount_desc">Amount (Highest First)</option>
                                <option value="amount_asc">Amount (Lowest First)</option>
                                <option value="debit_account_name_asc">Debit Account (A-Z)</option>
                                <option value="credit_account_name_asc">Credit Account (A-Z)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <?php if (empty($transactions)): ?>
                    <div class="alert alert-info" role="alert">No transactions recorded yet.</div>
                <?php else: ?>
                    <div class="table-scroll-container">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover" id="transactionsTable">
                                <thead>
                                    <tr>
                                        <th class="sortable-header" data-sort-by="transaction_id">ID <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="transaction_date">Date <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="description">Description <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="amount">Amount (Ksh) <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="debit_account_name">Debit Account <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="credit_account_name">Credit Account <span class="sort-icon"></span></th>
                                        <th class="sortable-header" data-sort-by="category_source">Category/Source <span class="sort-icon"></span></th>
                                        <th>Related Entity</th>
                                        <th class="sortable-header" data-sort-by="created_at">Recorded At <span class="sort-icon"></span></th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Table rows will be rendered by JavaScript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Edit Transaction Modal -->
    <div class="modal fade" id="editTransactionModal" tabindex="-1" aria-labelledby="editTransactionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editTransactionModalLabel">Edit Transaction</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_transaction">
                        <input type="hidden" id="edit_transaction_id" name="edit_transaction_id">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="edit_transaction_date" class="form-label">Transaction Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="edit_transaction_date" name="edit_transaction_date" required>
                            </div>
                            <div class="col-md-6">
                                <label for="edit_amount" class="form-label">Amount (Ksh) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="edit_amount" name="edit_amount" required>
                            </div>
                            <div class="col-12">
                                <label for="edit_description" class="form-label">Description <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="edit_description" name="edit_description" rows="2" required></textarea>
                            </div>

                            <div class="col-md-6">
                                <label for="edit_transaction_type" class="form-label">Transaction Type <span class="text-danger">*</span></label>
                                <select class="form-select" id="edit_transaction_type" name="edit_transaction_type" required>
                                    <option value="">-- Select Type --</option>
                                    <option value="income">Income</option>
                                    <option value="expense">Expense</option>
                                </select>
                            </div>

                            <div class="col-md-6" id="edit_payment_receipt_account_field">
                                <label for="edit_payment_account_id" class="form-label" id="edit_payment_account_label">Received Into / Paid From <span class="text-danger">*</span></label>
                                <select class="form-select" id="edit_payment_account_id" name="edit_payment_account_id" required>
                                    <option value="">-- Select Account --</option>
                                    <?php foreach ($asset_accounts as $account): ?>
                                        <option value="<?php echo htmlspecialchars($account['account_id']); ?>">
                                            <?php echo htmlspecialchars($account['account_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6" id="edit_category_source_field">
                                <label for="edit_category_source_id" class="form-label" id="edit_category_source_label">Category / Source <span class="text-danger">*</span></label>
                                <select class="form-select" id="edit_category_source_id" name="edit_category_source_id" required>
                                    <option value="">-- Select --</option>
                                    <!-- Options will be dynamically loaded by JS -->
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Transaction Modal -->
    <div class="modal fade" id="deleteTransactionModal" tabindex="-1" aria-labelledby="deleteTransactionModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteTransactionModalLabel">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="delete_transaction">
                        <input type="hidden" id="delete_transaction_id" name="delete_transaction_id">
                        <p>Are you sure you want to delete the transaction: "<strong id="delete_transaction_description"></strong>" (ID: <span id="delete_transaction_id_display"></span>)?</p>
                        <div class="alert alert-warning mt-3">
                            <strong>Warning:</strong> Deleting a transaction is irreversible and will affect your financial records.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Transaction</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-logout after 5 minutes (300,000 milliseconds) of inactivity
        const INACTIVITY_TIMEOUT = 5 * 60 * 1000;
        let timeoutTimer;

        function resetTimer() {
            clearTimeout(timeoutTimer);
            timeoutTimer = setTimeout(logoutUser, INACTIVITY_TIMEOUT);
        }

        function logoutUser() {
            window.location.href = '../logout.php'; // Redirect to your logout script
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Initialize the timer on page load
            resetTimer();

            // Listen for user activity events to reset the timer
            document.addEventListener('mousemove', resetTimer);
            document.addEventListener('keypress', resetTimer);
            document.addEventListener('click', resetTimer);
            document.addEventListener('scroll', resetTimer);

            // Sidebar toggle functionality for smaller screens
            const sidebar = document.getElementById('sidebar');
            const content = document.getElementById('content');
            const sidebarCollapse = document.getElementById('sidebarCollapse');

            sidebarCollapse.addEventListener('click', function () {
                sidebar.classList.toggle('active');
                content.classList.toggle('shifted');
            });

            // Close sidebar when clicking outside on small screens
            content.addEventListener('click', function(event) {
                if (window.innerWidth <= 768 && sidebar.classList.contains('active') && !sidebar.contains(event.target) && event.target !== sidebarCollapse) {
                    sidebar.classList.remove('active');
                    content.classList.remove('shifted');
                }
            });

            // --- Transaction Form Logic (Add Transaction) ---
            const transactionTypeSelect = document.getElementById('transaction_type');
            const paymentReceiptAccountField = document.getElementById('payment_receipt_account_field');
            const paymentAccountIdSelect = document.getElementById('payment_account_id');
            const paymentAccountLabel = document.getElementById('payment_account_label');
            const categorySourceField = document.getElementById('category_source_field');
            const categorySourceIdSelect = document.getElementById('category_source_id');
            const categorySourceLabel = document.getElementById('category_source_label');

            // PHP-passed data for dynamic dropdowns
            const expenseCategories = <?php echo $all_expense_categories_data; ?>;
            const revenueSources = <?php echo $all_revenue_sources_data; ?>;
            const allAccounts = <?php echo $all_accounts_data; ?>; // All accounts for mapping in edit modal

            function populateCategorySourceDropdown(selectElement, type, selectedValue = null) {
                selectElement.innerHTML = '<option value="">-- Select --</option>';
                let options = [];
                if (type === 'income') {
                    options = revenueSources;
                } else if (type === 'expense') {
                    options = expenseCategories;
                }

                options.forEach(item => {
                    const option = document.createElement('option');
                    // Use appropriate ID and name properties based on whether it's an expense category or revenue source
                    option.value = item.category_id !== undefined ? item.category_id : item.source_id;
                    option.textContent = item.category_name !== undefined ? item.category_name : item.source_name;
                    if (selectedValue !== null && String(option.value) === String(selectedValue)) {
                        option.selected = true;
                    }
                    selectElement.appendChild(option);
                });
            }

            function toggleFieldsAndPopulateDropdowns(typeSelect, paymentField, paymentSelect, paymentLabel, categoryField, categorySelect, categoryLabel, initialPaymentAccountId = null, initialCategorySourceId = null) {
                const selectedType = typeSelect.value;

                // Reset all fields
                paymentField.style.display = 'none';
                paymentSelect.removeAttribute('required');
                paymentSelect.value = '';

                categoryField.style.display = 'none';
                categorySelect.removeAttribute('required');
                categorySelect.innerHTML = '<option value="">-- Select --</option>'; // Clear options

                if (selectedType === 'income') {
                    paymentField.style.display = 'block';
                    paymentSelect.setAttribute('required', 'required');
                    paymentLabel.textContent = 'Received Into (Cash/Bank) *';
                    // Populate payment accounts (asset accounts)
                    let assetAccounts = allAccounts.filter(account => account.account_type === 'asset');
                    paymentSelect.innerHTML = '<option value="">-- Select Account --</option>';
                    assetAccounts.forEach(account => {
                        const option = document.createElement('option');
                        option.value = account.account_id;
                        option.textContent = account.account_name;
                        if (initialPaymentAccountId !== null && String(option.value) === String(initialPaymentAccountId)) {
                            option.selected = true;
                        }
                        paymentSelect.appendChild(option);
                    });


                    categoryField.style.display = 'block';
                    categorySelect.setAttribute('required', 'required');
                    categoryLabel.textContent = 'Income Source *';
                    populateCategorySourceDropdown(categorySelect, 'income', initialCategorySourceId);

                } else if (selectedType === 'expense') {
                    paymentField.style.display = 'block';
                    paymentSelect.setAttribute('required', 'required');
                    paymentLabel.textContent = 'Paid From (Cash/Bank) *';
                    // Populate payment accounts (asset accounts)
                    let assetAccounts = allAccounts.filter(account => account.account_type === 'asset');
                    paymentSelect.innerHTML = '<option value="">-- Select Account --</option>';
                    assetAccounts.forEach(account => {
                        const option = document.createElement('option');
                        option.value = account.account_id;
                        option.textContent = account.account_name;
                        if (initialPaymentAccountId !== null && String(option.value) === String(initialPaymentAccountId)) {
                            option.selected = true;
                        }
                        paymentSelect.appendChild(option);
                    });

                    categoryField.style.display = 'block';
                    categorySelect.setAttribute('required', 'required');
                    categoryLabel.textContent = 'Expense Category *';
                    populateCategorySourceDropdown(categorySelect, 'expense', initialCategorySourceId);
                }
            }

            // Add event listener for changes in transaction type for ADD form
            transactionTypeSelect.addEventListener('change', function() {
                toggleFieldsAndPopulateDropdowns(
                    transactionTypeSelect,
                    paymentReceiptAccountField,
                    paymentAccountIdSelect,
                    paymentAccountLabel,
                    categorySourceField,
                    categorySourceIdSelect,
                    categorySourceLabel
                );
            });

            // Initial call to set correct visibility based on default selected options for ADD form
            // Ensure the correct payment accounts are populated on initial load
            toggleFieldsAndPopulateDropdowns(
                transactionTypeSelect,
                paymentReceiptAccountField,
                paymentAccountIdSelect,
                paymentAccountLabel,
                categorySourceField,
                categorySourceIdSelect,
                categorySourceLabel,
                paymentAccountIdSelect.value, // Pass current value if any
                categorySourceIdSelect.value // Pass current value if any
            );


            // --- Edit Transaction Modal Logic ---
            const editTransactionModal = document.getElementById('editTransactionModal');
            const editTransactionIdInput = document.getElementById('edit_transaction_id');
            const editTransactionDateInput = document.getElementById('edit_transaction_date');
            const editAmountInput = document.getElementById('edit_amount');
            const editDescriptionInput = document.getElementById('edit_description');
            const editTransactionTypeSelect = document.getElementById('edit_transaction_type');
            const editPaymentReceiptAccountField = document.getElementById('edit_payment_receipt_account_field');
            const editPaymentAccountIdSelect = document.getElementById('edit_payment_account_id');
            const editPaymentAccountLabel = document.getElementById('edit_payment_account_label');
            const editCategorySourceField = document.getElementById('edit_category_source_field');
            const editCategorySourceIdSelect = document.getElementById('edit_category_source_id');
            const editCategorySourceLabel = document.getElementById('edit_category_source_label');

            editTransactionModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget; // Button that triggered the modal
                const transactionId = button.getAttribute('data-id');
                const transactionDate = button.getAttribute('data-date');
                const description = button.getAttribute('data-description');
                const amount = button.getAttribute('data-amount');
                const transactionType = button.getAttribute('data-transaction-type');
                const debitAccountId = button.getAttribute('data-debit-account-id');
                const creditAccountId = button.getAttribute('data-credit-account-id');
                const expenseCategoryId = button.getAttribute('data-expense-category-id');
                const revenueSourceId = button.getAttribute('data-revenue-source-id');

                // Populate form fields
                editTransactionIdInput.value = transactionId;
                editTransactionDateInput.value = transactionDate;
                editAmountInput.value = amount;
                editDescriptionInput.value = description;
                editTransactionTypeSelect.value = transactionType;

                // Determine the payment account ID based on transaction type
                let initialPaymentAccountId = null;
                if (transactionType === 'income') {
                    initialPaymentAccountId = debitAccountId; // For income, cash/bank is debited
                } else if (transactionType === 'expense') {
                    initialPaymentAccountId = creditAccountId; // For expense, cash/bank is credited
                }

                // Determine the category/source ID based on transaction type
                let initialCategorySourceId = null;
                if (transactionType === 'income') {
                    initialCategorySourceId = revenueSourceId;
                } else if (transactionType === 'expense') {
                    initialCategorySourceId = expenseCategoryId;
                }

                // Populate dynamic fields
                toggleFieldsAndPopulateDropdowns(
                    editTransactionTypeSelect,
                    editPaymentReceiptAccountField,
                    editPaymentAccountIdSelect,
                    editPaymentAccountLabel,
                    editCategorySourceField,
                    editCategorySourceIdSelect,
                    editCategorySourceLabel,
                    initialPaymentAccountId,
                    initialCategorySourceId
                );
            });

            // Add event listener for changes in transaction type for EDIT form
            editTransactionTypeSelect.addEventListener('change', function() {
                // When type changes, clear category/source and re-populate based on new type
                toggleFieldsAndPopulateDropdowns(
                    editTransactionTypeSelect,
                    editPaymentReceiptAccountField,
                    editPaymentAccountIdSelect,
                    editPaymentAccountLabel,
                    editCategorySourceField,
                    editCategorySourceIdSelect,
                    editCategorySourceLabel
                );
            });


            // --- Delete Transaction Modal Logic ---
            const deleteTransactionModal = document.getElementById('deleteTransactionModal');
            const deleteTransactionIdInput = document.getElementById('delete_transaction_id');
            const deleteTransactionDescriptionDisplay = document.getElementById('delete_transaction_description');
            const deleteTransactionIdDisplay = document.getElementById('delete_transaction_id_display');

            deleteTransactionModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget; // Button that triggered the modal
                const transactionId = button.getAttribute('data-id');
                const description = button.getAttribute('data-description');

                deleteTransactionIdInput.value = transactionId;
                deleteTransactionDescriptionDisplay.textContent = description;
                deleteTransactionIdDisplay.textContent = transactionId;
            });

            // Helper function to capitalize first letter
            function ucfirst(str) {
                str = (str === null || str === undefined) ? '' : String(str);
                if (str.length === 0) return '';
                return str.charAt(0).toUpperCase() + str.slice(1);
            }

            // Helper function for HTML escaping
            function htmlspecialchars(str) {
                str = (str === null || str === undefined) ? '' : String(str);
                const map = {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                };
                return str.replace(/[&<>"']/g, function(m) { return map[m]; });
            }

            // --- Sorting and Filtering Logic for All Transactions Table ---
            const transactionSearchInput = document.getElementById('transactionSearch');
            const transactionSortSelect = document.getElementById('transactionSort');
            const transactionsTableBody = document.querySelector('#transactionsTable tbody');
            const sortableHeaders = document.querySelectorAll('#transactionsTable .sortable-header');

            let currentTransactionSortColumn = 'transaction_date'; // Default sort column
            let currentTransactionSortDirection = 'desc'; // Default sort direction

            // This data comes from PHP and is already available as $all_transactions_data
            const allTransactionsTableData = <?php echo $all_transactions_data; ?>;

            function renderTransactionsTable(transactionsToRender) {
                if (!transactionsTableBody) {
                    console.error("Error: Transactions table body element not found.");
                    return;
                }

                transactionsTableBody.innerHTML = ''; // Clear current table body

                if (transactionsToRender.length === 0) {
                    const noResultsRow = document.createElement('tr');
                    noResultsRow.innerHTML = `<td colspan="10" class="text-center py-4">No transactions found matching your criteria.</td>`;
                    transactionsTableBody.appendChild(noResultsRow);
                    return;
                }

                transactionsToRender.forEach(transaction => {
                    const row = document.createElement('tr');

                    let categorySourceHtml = '';
                    if (transaction.expense_category_name && transaction.expense_category_name !== 'N/A') {
                        categorySourceHtml = `<span class="badge bg-danger">${htmlspecialchars(transaction.expense_category_name)}</span>`;
                    } else if (transaction.revenue_source_name && transaction.revenue_source_name !== 'N/A') {
                        categorySourceHtml = `<span class="badge bg-success">${htmlspecialchars(transaction.revenue_source_name)}</span>`;
                    } else {
                        categorySourceHtml = `<span class="text-muted">N/A</span>`;
                    }

                    let relatedEntityHtml = '';
                    if (transaction.related_entity_type !== 'none' && transaction.related_entity_id) {
                        relatedEntityHtml = `${htmlspecialchars(ucfirst(transaction.related_entity_type.replace('_', ' ')))}: ${htmlspecialchars(transaction.related_entity_id)}`;
                    } else {
                        relatedEntityHtml = `<span class="text-muted">N/A</span>`;
                    }

                    // Determine transaction type for data-transaction-type attribute
                    const transactionTypeForEdit = (transaction.revenue_source_name && transaction.revenue_source_name !== 'N/A') ? 'income' : 'expense';

                    row.innerHTML = `
                        <td>${htmlspecialchars(transaction.transaction_id)}</td>
                        <td>${htmlspecialchars(transaction.transaction_date)}</td>
                        <td>${htmlspecialchars(transaction.description)}</td>
                        <td>${parseFloat(transaction.amount).toLocaleString('en-KE', { style: 'currency', currency: 'Ksh' })}</td>
                        <td>${htmlspecialchars(transaction.debit_account_name)}</td>
                        <td>${htmlspecialchars(transaction.credit_account_name)}</td>
                        <td>${categorySourceHtml}</td>
                        <td>${relatedEntityHtml}</td>
                        <td>${htmlspecialchars(transaction.created_at)}</td>
                        <td>
                            <button type="button" class="btn btn-sm btn-info edit-transaction-btn"
                                data-bs-toggle="modal" data-bs-target="#editTransactionModal"
                                data-id="${htmlspecialchars(transaction.transaction_id)}"
                                data-date="${htmlspecialchars(transaction.transaction_date)}"
                                data-description="${htmlspecialchars(transaction.description)}"
                                data-amount="${htmlspecialchars(transaction.amount)}"
                                data-debit-account-id="${htmlspecialchars(transaction.debit_account_id ?? '')}"
                                data-credit-account-id="${htmlspecialchars(transaction.credit_account_id ?? '')}"
                                data-expense-category-id="${htmlspecialchars(transaction.expense_category_id ?? '')}"
                                data-revenue-source-id="${htmlspecialchars(transaction.revenue_source_id ?? '')}"
                                data-transaction-type="${transactionTypeForEdit}"
                            >
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button type="button" class="btn btn-sm btn-danger delete-transaction-btn"
                                data-bs-toggle="modal" data-bs-target="#deleteTransactionModal"
                                data-id="${htmlspecialchars(transaction.transaction_id)}"
                                data-description="${htmlspecialchars(transaction.description)}"
                            >
                                <i class="fas fa-trash-alt"></i> Delete
                            </button>
                        </td>
                    `;
                    transactionsTableBody.appendChild(row);
                });

                // Re-attach event listeners for dynamically added buttons/links
                attachDynamicEventListeners();
            }

            function applyTransactionsFilterAndSort() {
                const searchTerm = transactionSearchInput.value.toLowerCase();

                // 1. Filter
                let currentFilteredTransactions = allTransactionsTableData.filter(transaction => {
                    const transactionId = String(transaction.transaction_id || '').toLowerCase();
                    const description = (transaction.description || '').toLowerCase();
                    const debitAccountName = (transaction.debit_account_name || '').toLowerCase();
                    const creditAccountName = (transaction.credit_account_name || '').toLowerCase();
                    const expenseCategoryName = (transaction.expense_category_name || '').toLowerCase();
                    const revenueSourceName = (transaction.revenue_source_name || '').toLowerCase();
                    const relatedEntityType = (transaction.related_entity_type || '').toLowerCase();
                    const relatedEntityId = String(transaction.related_entity_id || '').toLowerCase();

                    return (
                        transactionId.includes(searchTerm) ||
                        description.includes(searchTerm) ||
                        debitAccountName.includes(searchTerm) ||
                        creditAccountName.includes(searchTerm) ||
                        expenseCategoryName.includes(searchTerm) ||
                        revenueSourceName.includes(searchTerm) ||
                        relatedEntityType.includes(searchTerm) ||
                        relatedEntityId.includes(searchTerm)
                    );
                });

                // 2. Sort
                currentFilteredTransactions.sort((a, b) => {
                    let valA, valB;

                    switch (currentTransactionSortColumn) {
                        case 'transaction_id':
                            valA = parseInt(a.transaction_id);
                            valB = parseInt(b.transaction_id);
                            break;
                        case 'transaction_date':
                            valA = new Date(a.transaction_date);
                            valB = new Date(b.transaction_date);
                            break;
                        case 'description':
                            valA = (a.description || '').toLowerCase();
                            valB = (b.description || '').toLowerCase();
                            break;
                        case 'amount':
                            valA = parseFloat(a.amount);
                            valB = parseFloat(b.amount);
                            break;
                        case 'debit_account_name':
                            valA = (a.debit_account_name || '').toLowerCase();
                            valB = (b.debit_account_name || '').toLowerCase();
                            break;
                        case 'credit_account_name':
                            valA = (a.credit_account_name || '').toLowerCase();
                            valB = (b.credit_account_name || '').toLowerCase();
                            break;
                        case 'category_source':
                            // Combine for sorting if needed, or pick one
                            valA = ((a.expense_category_name && a.expense_category_name !== 'N/A') ? a.expense_category_name : a.revenue_source_name || '').toLowerCase();
                            valB = ((b.expense_category_name && b.expense_category_name !== 'N/A') ? b.expense_category_name : b.revenue_source_name || '').toLowerCase();
                            break;
                        case 'created_at':
                            valA = new Date(a.created_at);
                            valB = new Date(b.created_at);
                            break;
                        default:
                            valA = 0; // Fallback
                            valB = 0;
                    }

                    if (valA < valB) {
                        return currentTransactionSortDirection === 'asc' ? -1 : 1;
                    }
                    if (valA > valB) {
                        return currentTransactionSortDirection === 'asc' ? 1 : -1;
                    }
                    return 0;
                });

                renderTransactionsTable(currentFilteredTransactions);
                updateTransactionsSortIcons();
            }

            function updateTransactionsSortIcons() {
                sortableHeaders.forEach(header => {
                    header.classList.remove('asc', 'desc');
                    if (header.dataset.sortBy === currentTransactionSortColumn) {
                        header.classList.add(currentTransactionSortDirection);
                    }
                });
            }

            // Event Listeners for Filter and Sort controls
            if (transactionSearchInput) {
                transactionSearchInput.addEventListener('input', applyTransactionsFilterAndSort);
            }
            if (transactionSortSelect) {
                transactionSortSelect.addEventListener('change', function() {
                    const sortValue = this.value;
                    [currentTransactionSortColumn, currentTransactionSortDirection] = sortValue.split('_');
                    applyTransactionsFilterAndSort();
                });
            }

            // Make table headers clickable for sorting
            sortableHeaders.forEach(header => {
                header.addEventListener('click', function() {
                    const sortBy = this.dataset.sortBy;

                    if (currentTransactionSortColumn === sortBy) {
                        currentTransactionSortDirection = currentTransactionSortDirection === 'asc' ? 'desc' : 'asc';
                    } else {
                        currentTransactionSortColumn = sortBy;
                        // Default to descending for date, ascending for others when changing column
                        currentTransactionSortDirection = (sortBy === 'transaction_date' || sortBy === 'created_at' || sortBy === 'amount') ? 'desc' : 'asc';
                    }
                    // Update the select dropdown to reflect header click
                    if (transactionSortSelect) {
                         transactionSortSelect.value = `${currentTransactionSortColumn}_${currentTransactionSortDirection}`;
                    }
                    applyTransactionsFilterAndSort();
                });
            });

            // Initial render on page load
            applyTransactionsFilterAndSort();
        });
    </script>
</body>
</html>
