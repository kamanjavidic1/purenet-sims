<?php
// =============================================================================
// A-SIMS: Enhanced Accounting Dashboard
// =============================================================================
// This file provides a comprehensive accounting overview, including a dashboard
// with financial summaries and charts, and an advanced transaction management
// system with filtering, bulk actions, and data export capabilities.
// =============================================================================

// --- SETUP & INITIALIZATION ---
require_once 'admin_template.php'; // Assumes this file contains the base template functions
$pdo = a_sims_start_session_and_connect_db(); // Assumes this function starts session and returns a PDO object

$page_title = "Accounting Dashboard";
$message = '';
$message_type = '';

// --- Use Session Flash Messages for Redirects ---
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message']['body'];
    $message_type = $_SESSION['flash_message']['type'];
    unset($_SESSION['flash_message']);
}

// --- Build URL Query String for State Preservation ---
// This ensures filters and pagination state are maintained across actions.
$query_params = [];
if (!empty($_GET['tab'])) $query_params['tab'] = $_GET['tab'];
if (!empty($_GET['period'])) $query_params['period'] = $_GET['period'];
if (!empty($_GET['page'])) $query_params['page'] = $_GET['page'];
if (!empty($_GET['filter_date_from'])) $query_params['filter_date_from'] = $_GET['filter_date_from'];
if (!empty($_GET['filter_date_to'])) $query_params['filter_date_to'] = $_GET['filter_date_to'];
if (!empty($_GET['filter_category'])) $query_params['filter_category'] = $_GET['filter_category'];
$preserved_query_string = http_build_query($query_params);


// =============================================================================
// --- FORM & ACTION HANDLING ---
// =============================================================================
try {
    // --- Add / Edit a Single Transaction ---
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'manage_transaction') {
        $transaction_id = $_POST['transaction_id'] ?? null;
        $transaction_date = $_POST['transaction_date'];
        $description = trim($_POST['description']);
        $amount = $_POST['amount'];
        $debit_account_id = $_POST['debit_account_id'];
        $credit_account_id = $_POST['credit_account_id'];
        $expense_category_id = !empty($_POST['expense_category_id']) ? $_POST['expense_category_id'] : null;

        if ($debit_account_id == $credit_account_id) {
             throw new Exception("Debit and Credit accounts cannot be the same.");
        }

        if (empty($transaction_id)) {
            $stmt = $pdo->prepare("INSERT INTO transactions (transaction_date, description, amount, debit_account_id, credit_account_id, expense_category_id) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$transaction_date, $description, $amount, $debit_account_id, $credit_account_id, $expense_category_id]);
            $success_message = "Transaction added successfully!";
        } else {
            $stmt = $pdo->prepare("UPDATE transactions SET transaction_date = ?, description = ?, amount = ?, debit_account_id = ?, credit_account_id = ?, expense_category_id = ? WHERE transaction_id = ?");
            $stmt->execute([$transaction_date, $description, $amount, $debit_account_id, $credit_account_id, $expense_category_id, $transaction_id]);
            $success_message = "Transaction updated successfully!";
        }
        
        $_SESSION['flash_message'] = ['type' => 'success', 'body' => $success_message];
        header("Location: accounting_dashboard.php?" . $preserved_query_string);
        exit();
    }

    // --- Handle Bulk Actions (e.g., Delete) ---
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'bulk_action') {
        $bulk_action = $_POST['bulk_action_name'];
        $transaction_ids = $_POST['transaction_ids'] ?? [];

        if ($bulk_action == 'delete' && !empty($transaction_ids)) {
            // Ensure all IDs are integers to prevent SQL injection
            $sanitized_ids = array_map('intval', $transaction_ids);
            $placeholders = implode(',', array_fill(0, count($sanitized_ids), '?'));
            
            $stmt = $pdo->prepare("DELETE FROM transactions WHERE transaction_id IN ($placeholders)");
            $stmt->execute($sanitized_ids);
            
            $_SESSION['flash_message'] = ['type' => 'success', 'body' => count($sanitized_ids) . ' transaction(s) deleted successfully.'];
        } else {
            $_SESSION['flash_message'] = ['type' => 'warning', 'body' => 'No action performed. Please select an action and at least one transaction.'];
        }
        header("Location: accounting_dashboard.php?" . $preserved_query_string);
        exit();
    }

} catch (Exception $e) {
    $_SESSION['flash_message'] = ['type' => 'danger', 'body' => "An error occurred: " . $e->getMessage()];
    header("Location: accounting_dashboard.php?" . $preserved_query_string);
    exit();
}


// =============================================================================
// --- DATA FETCHING & FILTERING ---
// =============================================================================
$active_tab = $_GET['tab'] ?? 'dashboard';
$selected_period = $_GET['period'] ?? date('Y-m');
$period_start = date('Y-m-01', strtotime($selected_period));
$period_end = date('Y-m-t', strtotime($selected_period));
$selected_year = date('Y', strtotime($selected_period));

$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 50;
$offset = ($page > 0) ? ($page - 1) * $perPage : 0;

// Initialize data variables
$total_income = 0; $total_expenses = 0; $profit_loss = 0; $monthly_data = []; $expense_by_category = [];
$all_transactions = []; $all_accounts = []; $transaction_to_edit = null; $all_expense_categories = [];
$total_transactions = 0; $totalPages = 0;

try {
    // --- Dashboard Data (Filtered by Month) ---
    $stmt_income = $pdo->prepare("SELECT SUM(amount) FROM transactions t JOIN accounts a ON t.debit_account_id = a.account_id WHERE a.account_type = 'revenue' AND t.transaction_date BETWEEN ? AND ?");
    $stmt_income->execute([$period_start, $period_end]);
    $total_income = $stmt_income->fetchColumn() ?? 0;

    $stmt_expenses = $pdo->prepare("SELECT SUM(amount) FROM transactions t JOIN accounts a ON t.credit_account_id = a.account_id WHERE a.account_type = 'expense' AND t.transaction_date BETWEEN ? AND ?");
    $stmt_expenses->execute([$period_start, $period_end]);
    $total_expenses = $stmt_expenses->fetchColumn() ?? 0;
    
    $profit_loss = $total_income - $total_expenses;

    // --- Monthly Trends Chart Data ---
    $year_start = $selected_year . '-01-01';
    $year_end = ($selected_year + 1) . '-01-01';
    $stmt_monthly = $pdo->prepare("SELECT DATE_FORMAT(transaction_date, '%M') as month, SUM(CASE WHEN a_debit.account_type = 'revenue' THEN t.amount ELSE 0 END) as income, SUM(CASE WHEN a_credit.account_type = 'expense' THEN t.amount ELSE 0 END) as expense FROM transactions t JOIN accounts a_debit ON t.debit_account_id = a_debit.account_id JOIN accounts a_credit ON t.credit_account_id = a_credit.account_id WHERE transaction_date >= ? AND transaction_date < ? GROUP BY MONTH(transaction_date) ORDER BY MONTH(transaction_date)");
    $stmt_monthly->execute([$year_start, $year_end]);
    $monthly_results = $stmt_monthly->fetchAll(PDO::FETCH_ASSOC);
    $all_months = array_map(fn($m) => date('F', mktime(0, 0, 0, $m, 1)), range(1, 12));
    foreach($all_months as $month) { $monthly_data[$month] = ['income' => 0, 'expense' => 0]; }
    foreach($monthly_results as $row) { $monthly_data[$row['month']] = ['income' => (float)$row['income'], 'expense' => (float)$row['expense']]; }

    // --- Expense Breakdown Chart Data ---
    $stmt_expense_cat = $pdo->prepare("SELECT COALESCE(ec.category_name, 'Uncategorized') as category_name, SUM(t.amount) AS total_amount FROM transactions t JOIN accounts a ON t.credit_account_id = a.account_id LEFT JOIN expense_categories ec ON t.expense_category_id = ec.category_id WHERE a.account_type = 'expense' AND t.transaction_date BETWEEN ? AND ? GROUP BY category_name ORDER BY total_amount DESC");
    $stmt_expense_cat->execute([$period_start, $period_end]);
    $expense_by_category = $stmt_expense_cat->fetchAll(PDO::FETCH_KEY_PAIR);

    // --- Transactions Tab Data ---
    // Build the WHERE clause for filtering
    $where_clauses = [];
    $filter_params = [];
    if (!empty($_GET['filter_date_from'])) { $where_clauses[] = "t.transaction_date >= :start_date"; $filter_params[':start_date'] = $_GET['filter_date_from']; }
    if (!empty($_GET['filter_date_to'])) { $where_clauses[] = "t.transaction_date <= :end_date"; $filter_params[':end_date'] = $_GET['filter_date_to']; }
    if (!empty($_GET['filter_category'])) { $where_clauses[] = "t.expense_category_id = :category_id"; $filter_params[':category_id'] = $_GET['filter_category']; }
    $where_sql = count($where_clauses) > 0 ? "WHERE " . implode(' AND ', $where_clauses) : "";

    // Get total count for pagination
    $total_tx_stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions t $where_sql");
    $total_tx_stmt->execute($filter_params);
    $total_transactions = $total_tx_stmt->fetchColumn();
    $totalPages = $total_transactions > 0 ? ceil($total_transactions / $perPage) : 1;

    // Get transactions for the current page
    $query_all_tx = "SELECT t.*, da.account_name as debit_account, ca.account_name as credit_account, da.account_type as debit_type, ca.account_type as credit_type, ec.category_name FROM transactions t JOIN accounts da ON t.debit_account_id = da.account_id JOIN accounts ca ON t.credit_account_id = ca.account_id LEFT JOIN expense_categories ec ON t.expense_category_id = ec.category_id $where_sql ORDER BY t.transaction_date DESC, t.transaction_id DESC LIMIT :limit OFFSET :offset";
    $stmt_all_tx = $pdo->prepare($query_all_tx);
    $stmt_all_tx->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt_all_tx->bindValue(':offset', $offset, PDO::PARAM_INT);
    foreach ($filter_params as $key => $value) { $stmt_all_tx->bindValue($key, $value); }
    $stmt_all_tx->execute();
    $all_transactions = $stmt_all_tx->fetchAll(PDO::FETCH_ASSOC);

    // --- Data for Modals & Dropdowns ---
    $stmt_accounts = $pdo->query("SELECT account_id, account_name, account_type FROM accounts ORDER BY account_name");
    $all_accounts = $stmt_accounts->fetchAll(PDO::FETCH_ASSOC);
    $stmt_exp_cats = $pdo->query("SELECT category_id, category_name FROM expense_categories ORDER BY category_name");
    $all_expense_categories = $stmt_exp_cats->fetchAll(PDO::FETCH_ASSOC);

    // --- Handle Edit Request ---
    if (isset($_GET['action']) && $_GET['action'] == 'edit_tx' && isset($_GET['id'])) {
        $stmt_edit_tx = $pdo->prepare("SELECT * FROM transactions WHERE transaction_id = ?");
        $stmt_edit_tx->execute([$_GET['id']]);
        $transaction_to_edit = $stmt_edit_tx->fetch(PDO::FETCH_ASSOC);
        $active_tab = 'transactions'; // Force transactions tab to be active
    }

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

// =============================================================================
// --- PAGE DISPLAY ---
// =============================================================================
a_sims_display_page_header($page_title);
?>
<!-- External Libraries: Chart.js for charts, jsPDF for PDF export -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>

<style>
    /* General Styling */
    .stat-card { border-radius: .75rem; color: white; padding: 1.25rem; box-shadow: 0 0.25rem 1rem rgba(0,0,0,0.1); transition: transform 0.2s ease-in-out; }
    .stat-card:hover { transform: translateY(-3px); }
    .stat-card .stat-icon { font-size: 2.5rem; opacity: 0.7; }
    .table-container { max-height: 65vh; overflow-y: auto; }
    
    /* Enhanced Transactions Table Styling */
    .transactions-table { border-collapse: separate; border-spacing: 0 5px; }
    .transactions-table thead th { background-color: #f8f9fa; font-weight: 600; color: #495057; border-bottom: 2px solid #dee2e6; padding: 1rem; }
    .transactions-table tbody tr { background-color: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.05); border-radius: .5rem; transition: all 0.2s ease-in-out; }
    .transactions-table tbody tr:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.08); }
    .transactions-table td { padding: 1rem; vertical-align: middle; border-top: 1px solid #f1f1f1; border-bottom: 1px solid #f1f1f1; }
    .transactions-table td:first-child { border-left: 1px solid #f1f1f1; border-top-left-radius: .5rem; border-bottom-left-radius: .5rem; }
    .transactions-table td:last-child { border-right: 1px solid #f1f1f1; border-top-right-radius: .5rem; border-bottom-right-radius: .5rem; }
    .transactions-table .form-check { min-height: auto; padding-left: 1.5rem; }
    
    /* Account Tags */
    .account-tag { display: inline-block; padding: .25em .6em; font-size: .8em; font-weight: 600; line-height: 1; text-align: center; white-space: nowrap; vertical-align: baseline; border-radius: .375rem; }
    .account-tag-revenue, .account-tag-asset { background-color: #d1fae5; color: #065f46; }
    .account-tag-expense { background-color: #fee2e2; color: #991b1b; }
    .account-tag-liability, .account-tag-equity { background-color: #feefc3; color: #92400e; }
</style>

<?php
a_sims_display_sidebar('Accounting');
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" id="accountingTab" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'dashboard') ? 'active' : ''; ?>" id="dashboard-tab" data-bs-toggle="tab" data-bs-target="#dashboard-pane" type="button">Dashboard</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'transactions') ? 'active' : ''; ?>" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions-pane" type="button">Transactions</button></li>
        </ul>
    </div>
    <div class="card-body bg-light p-0">
        <div class="tab-content" id="accountingTabContent">
            <!-- ======================== DASHBOARD PANE ======================== -->
            <div class="tab-pane fade <?php echo ($active_tab == 'dashboard') ? 'show active' : ''; ?>" id="dashboard-pane" role="tabpanel">
                <div class="p-4">
                    <div class="card mb-4 border-0">
                        <div class="card-body">
                            <form method="GET" action="" class="row g-3 align-items-center">
                                <div class="col-auto"><label for="period_filter" class="col-form-label fw-bold">Filter For Month:</label></div>
                                <div class="col-md-3"><input type="month" class="form-control" id="period_filter" name="period" value="<?php echo htmlspecialchars($selected_period); ?>"></div>
                                <div class="col-auto"><button type="submit" class="btn btn-info">Apply</button></div>
                            </form>
                        </div>
                    </div>
                    <h5 class="mb-3">Financial Overview for <?php echo date("F Y", strtotime($selected_period)); ?></h5>
                    <div class="row">
                        <div class="col-lg-4 col-md-6 mb-4"><div class="card stat-card bg-success"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="text-uppercase">Total Income</div><div class="h4 fw-bold">Ksh <?php echo number_format($total_income, 2); ?></div></div><i class="fas fa-arrow-up stat-icon"></i></div></div></div>
                        <div class="col-lg-4 col-md-6 mb-4"><div class="card stat-card bg-danger"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="text-uppercase">Total Expenses</div><div class="h4 fw-bold">Ksh <?php echo number_format($total_expenses, 2); ?></div></div><i class="fas fa-arrow-down stat-icon"></i></div></div></div>
                        <div class="col-lg-4 col-md-6 mb-4"><div class="card stat-card <?php echo ($profit_loss >= 0) ? 'bg-primary' : 'bg-warning text-dark'; ?>"><div class="card-body d-flex justify-content-between align-items-center"><div><div class="text-uppercase">Profit / Loss</div><div class="h4 fw-bold">Ksh <?php echo number_format($profit_loss, 2); ?></div></div><i class="fas fa-chart-line stat-icon"></i></div></div></div>
                    </div>
                    <div class="row">
                        <div class="col-lg-7 mb-4"><div class="card h-100"><div class="card-header"><h5 class="mb-0">Yearly Trends (<?php echo $selected_year; ?>)</h5></div><div class="card-body"><canvas id="monthlyTrendChart" style="height: 300px;"></canvas></div></div></div>
                        <div class="col-lg-5 mb-4"><div class="card h-100"><div class="card-header"><h5 class="mb-0">Expense Breakdown (<?php echo date("F Y", strtotime($selected_period)); ?>)</h5></div><div class="card-body"><canvas id="expenseBreakdownChart" style="height: 300px;"></canvas></div></div></div>
                    </div>
                </div>
            </div>

            <!-- ======================== TRANSACTIONS PANE ======================== -->
            <div class="tab-pane fade <?php echo ($active_tab == 'transactions') ? 'show active' : ''; ?>" id="transactions-pane" role="tabpanel">
                <div class="card border-0">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">All Transactions</h5>
                    </div>
                    <!-- Filter Bar -->
                    <div class="card-body p-3 bg-light border-bottom">
                        <form method="GET" action="" class="row g-3 align-items-center">
                            <input type="hidden" name="tab" value="transactions">
                            <div class="col-md-3"><input type="date" class="form-control" name="filter_date_from" title="Start Date" value="<?php echo htmlspecialchars($_GET['filter_date_from'] ?? ''); ?>"></div>
                            <div class="col-md-3"><input type="date" class="form-control" name="filter_date_to" title="End Date" value="<?php echo htmlspecialchars($_GET['filter_date_to'] ?? ''); ?>"></div>
                            <div class="col-md-3">
                                <select name="filter_category" class="form-select">
                                    <option value="">All Expense Categories</option>
                                    <?php foreach($all_expense_categories as $cat): ?>
                                        <option value="<?php echo $cat['category_id']; ?>" <?php echo (($_GET['filter_category'] ?? '') == $cat['category_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['category_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 d-flex"><button type="submit" class="btn btn-info me-2 flex-grow-1"><i class="fa fa-filter"></i> Filter</button><a href="?tab=transactions" class="btn btn-secondary flex-grow-1">Reset</a></div>
                        </form>
                    </div>
                    <!-- Actions Bar -->
                    <div class="d-flex justify-content-between align-items-center p-3">
                       <input type="text" id="txSearch" class="form-control form-control-sm" style="width: 250px;" placeholder="Filter visible results...">
                       <div class="d-flex gap-2">
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary dropdown-toggle" type="button" id="exportDropdown" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa fa-download"></i> Export</button>
                                <ul class="dropdown-menu" aria-labelledby="exportDropdown">
                                    <li><button class="dropdown-item" id="exportCsvBtn">Export as CSV</button></li>
                                    <li><button class="dropdown-item" id="exportPdfBtn">Export as PDF</button></li>
                                </ul>
                            </div>
                           <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#transactionModal"><i class="fa fa-plus"></i> Add New Transaction</button>
                       </div>
                    </div>
                    <!-- Transactions Table -->
                    <form id="bulk-action-form" action="accounting_dashboard.php?<?php echo $preserved_query_string; ?>" method="POST">
                        <input type="hidden" name="action" value="bulk_action">
                        <input type="hidden" name="bulk_action_name" id="bulk_action_name" value="">
                        <div class="table-container">
                            <table class="table transactions-table" id="transactionsTable">
                                <thead class="table-light" style="position: sticky; top: 0;">
                                    <tr>
                                        <th class="text-center" style="width: 5%;"><input class="form-check-input" type="checkbox" id="selectAllCheckbox"></th>
                                        <th style="width: 10%;">Date</th>
                                        <th>Description</th>
                                        <th style="width: 15%;">Debit</th>
                                        <th style="width: 15%;">Credit</th>
                                        <th class="text-end" style="width: 15%;">Amount</th>
                                        <th class="text-center" style="width: 10%;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($all_transactions)): ?>
                                        <tr><td colspan="7" class="text-center p-4">No transactions found matching your criteria.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($all_transactions as $tx): 
                                            $is_expense = $tx['credit_type'] === 'expense';
                                            $amount_color_class = $is_expense ? 'text-danger' : 'text-success';
                                        ?>
                                        <tr>
                                            <td class="text-center"><input class="form-check-input row-checkbox" type="checkbox" name="transaction_ids[]" value="<?php echo $tx['transaction_id']; ?>"></td>
                                            <td><?php echo date("M d, Y", strtotime($tx['transaction_date'])); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($tx['description']); ?>
                                                <?php if($tx['category_name']): ?><br><small class="text-muted fst-italic"><?php echo htmlspecialchars($tx['category_name']); ?></small><?php endif; ?>
                                            </td>
                                            <td><span class="account-tag account-tag-<?php echo $tx['debit_type']; ?>"><?php echo htmlspecialchars($tx['debit_account']); ?></span></td>
                                            <td><span class="account-tag account-tag-<?php echo $tx['credit_type']; ?>"><?php echo htmlspecialchars($tx['credit_account']); ?></span></td>
                                            <td class="text-end fw-bold <?php echo $amount_color_class; ?>"><?php echo $is_expense ? '-' : '+'; ?> Ksh <?php echo number_format($tx['amount'], 2); ?></td>
                                            <td class="text-center">
                                                <a href="?action=edit_tx&id=<?php echo $tx['transaction_id']; ?>&<?php echo $preserved_query_string; ?>" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="fa fa-edit"></i></a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer d-flex justify-content-between align-items-center">
                            <div class="d-flex align-items-center gap-2">
                                <label for="bulk-action-select" class="form-label mb-0">With Selected:</label>
                                <select class="form-select form-select-sm" id="bulk-action-select" style="width: auto;">
                                    <option value="">Choose action...</option>
                                    <option value="delete">Delete</option>
                                </select>
                                <button type="submit" class="btn btn-sm btn-secondary" id="apply-bulk-action">Apply</button>
                            </div>
                            <nav>
                                <ul class="pagination mb-0">
                                    <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page - 1; ?>&<?php echo $preserved_query_string; ?>">Previous</a></li>
                                    <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page + 1; ?>&<?php echo $preserved_query_string; ?>">Next</a></li>
                                </ul>
                            </nav>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ======================== ADD/EDIT TRANSACTION MODAL ======================== -->
<div class="modal fade" id="transactionModal" tabindex="-1" aria-labelledby="transactionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="accounting_dashboard.php?<?php echo $preserved_query_string; ?>" method="POST" id="transactionForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="transactionModalLabel"><?php echo $transaction_to_edit ? 'Edit Transaction' : 'Add New Transaction'; ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="manage_transaction">
                    <input type="hidden" name="transaction_id" value="<?php echo $transaction_to_edit['transaction_id'] ?? ''; ?>">
                    <div id="modal-error-alert" class="alert alert-danger d-none" role="alert"></div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label for="transaction_date" class="form-label">Date*</label><input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?php echo htmlspecialchars($transaction_to_edit['transaction_date'] ?? date('Y-m-d')); ?>" required></div>
                        <div class="col-md-6 mb-3"><label for="amount" class="form-label">Amount*</label><input type="number" step="0.01" class="form-control" id="amount" name="amount" value="<?php echo htmlspecialchars($transaction_to_edit['amount'] ?? ''); ?>" required></div>
                    </div>
                    <div class="mb-3"><label for="description" class="form-label">Description*</label><input type="text" class="form-control" id="description" name="description" value="<?php echo htmlspecialchars($transaction_to_edit['description'] ?? ''); ?>" required></div>
                    <div class="mb-3"><label for="debit_account_id" class="form-label">Debit Account (From)*</label><select class="form-select" id="debit_account_id" name="debit_account_id" required><option value="" disabled selected>Select account</option><?php foreach($all_accounts as $acc): ?><option value="<?php echo $acc['account_id']; ?>" data-type="<?php echo $acc['account_type']; ?>" <?php echo ($transaction_to_edit['debit_account_id'] ?? '') == $acc['account_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($acc['account_name']); ?></option><?php endforeach; ?></select></div>
                    <div class="mb-3"><label for="credit_account_id" class="form-label">Credit Account (To)*</label><select class="form-select" id="credit_account_id" name="credit_account_id" required><option value="" disabled selected>Select account</option><?php foreach($all_accounts as $acc): ?><option value="<?php echo $acc['account_id']; ?>" data-type="<?php echo $acc['account_type']; ?>" <?php echo ($transaction_to_edit['credit_account_id'] ?? '') == $acc['account_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($acc['account_name']); ?></option><?php endforeach; ?></select></div>
                    <div class="mb-3 d-none" id="expense_category_wrapper"><label for="expense_category_id" class="form-label">Expense Category</label><select class="form-select" id="expense_category_id" name="expense_category_id"><option value="" selected>Select if applicable...</option><?php foreach($all_expense_categories as $cat): ?><option value="<?php echo $cat['category_id']; ?>" <?php echo ($transaction_to_edit['expense_category_id'] ?? '') == $cat['category_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['category_name']); ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary"><?php echo $transaction_to_edit ? 'Update' : 'Add'; ?> Transaction</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>

<!-- ======================== JAVASCRIPT LOGIC ======================== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const { jsPDF } = window.jspdf;

    // --- Dashboard Charts ---
    const monthlyChartEl = document.getElementById('monthlyTrendChart');
    if (monthlyChartEl) { new Chart(monthlyChartEl.getContext('2d'), { type: 'line', data: { labels: <?php echo json_encode(array_keys($monthly_data)); ?>, datasets: [ { label: 'Income', data: <?php echo json_encode(array_column($monthly_data, 'income')); ?>, borderColor: 'rgba(28, 200, 138, 1)', backgroundColor: 'rgba(28, 200, 138, 0.1)', fill: true, tension: 0.3 }, { label: 'Expenses', data: <?php echo json_encode(array_column($monthly_data, 'expense')); ?>, borderColor: 'rgba(231, 74, 59, 1)', backgroundColor: 'rgba(231, 74, 59, 0.1)', fill: true, tension: 0.3 } ] }, options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { callback: value => `Ksh ${value}` } } }, plugins: { tooltip: { callbacks: { label: context => `${context.dataset.label}: Ksh ${context.formattedValue}` } } } } }); }
    const expenseChartEl = document.getElementById('expenseBreakdownChart');
    if (expenseChartEl) { new Chart(expenseChartEl.getContext('2d'), { type: 'doughnut', data: { labels: <?php echo json_encode(array_keys($expense_by_category)); ?>, datasets: [{ label: 'Expenses', data: <?php echo json_encode(array_values($expense_by_category)); ?>, backgroundColor: ['#e74a3b', '#f6c23e', '#4e73df', '#36b9cc', '#858796', '#5a5c69'], hoverOffset: 4 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right' }, tooltip: { callbacks: { label: context => `${context.label}: Ksh ${context.formattedValue}` } } } } }); }
    
    // --- Auto-open Edit Modal ---
    <?php if (isset($transaction_to_edit) && $transaction_to_edit): ?>
        const transactionModal = new bootstrap.Modal(document.getElementById('transactionModal'));
        transactionModal.show();
    <?php endif; ?>

    // --- Transactions Tab Logic ---
    const transactionsPane = document.getElementById('transactions-pane');
    if (transactionsPane) {
        // Live search/filter for visible rows
        const txSearchInput = document.getElementById('txSearch');
        const transactionsTableBody = document.querySelector('#transactionsTable tbody');
        txSearchInput.addEventListener('keyup', e => {
            const searchTerm = e.target.value.toLowerCase();
            transactionsTableBody.querySelectorAll('tr').forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none';
            });
        });

        // Bulk action checkbox logic
        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        const rowCheckboxes = document.querySelectorAll('.row-checkbox');
        selectAllCheckbox.addEventListener('change', function() {
            rowCheckboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
        });

        // Bulk action form submission
        const applyBulkActionBtn = document.getElementById('apply-bulk-action');
        applyBulkActionBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const selectedAction = document.getElementById('bulk-action-select').value;
            if (!selectedAction) {
                alert('Please select a bulk action to apply.');
                return;
            }
            const checkedBoxes = document.querySelectorAll('.row-checkbox:checked').length;
            if (checkedBoxes === 0) {
                alert('Please select at least one transaction.');
                return;
            }
            if (confirm(`Are you sure you want to ${selectedAction} ${checkedBoxes} transaction(s)? This action cannot be undone.`)) {
                document.getElementById('bulk_action_name').value = selectedAction;
                document.getElementById('bulk-action-form').submit();
            }
        });

        // Export functionality
        document.getElementById('exportPdfBtn').addEventListener('click', function() {
            const doc = new jsPDF();
            doc.autoTable({ html: '#transactionsTable' });
            doc.save('transactions-<?php echo date("Y-m-d"); ?>.pdf');
        });

        document.getElementById('exportCsvBtn').addEventListener('click', function() {
            let csvContent = "data:text/csv;charset=utf-8,";
            const rows = document.querySelectorAll("#transactionsTable tr");
            rows.forEach(function(row) {
                let rowData = [];
                // Skip the checkbox and action columns for export
                row.querySelectorAll("th:not(:first-child):not(:last-child), td:not(:first-child):not(:last-child)").forEach(function(cell) {
                    rowData.push('"' + cell.innerText.replace(/"/g, '""') + '"');
                });
                csvContent += rowData.join(",") + "\r\n";
            });
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "transactions-<?php echo date("Y-m-d"); ?>.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });
    }

    // --- Smart Transaction Modal Logic ---
    const transactionForm = document.getElementById('transactionForm');
    if (transactionForm) {
        const debitSelect = document.getElementById('debit_account_id');
        const creditSelect = document.getElementById('credit_account_id');
        const expenseWrapper = document.getElementById('expense_category_wrapper');
        const expenseCategorySelect = document.getElementById('expense_category_id');
        const modalErrorAlert = document.getElementById('modal-error-alert');

        function updateAccountOptions() {
            const selectedDebit = debitSelect.value;
            const selectedCredit = creditSelect.value;
            
            // Enable all options before disabling specific ones
            Array.from(creditSelect.options).forEach(opt => opt.disabled = false);
            Array.from(debitSelect.options).forEach(opt => opt.disabled = false);

            if (selectedDebit) {
                creditSelect.querySelector(`option[value='${selectedDebit}']`).disabled = true;
            }
            if (selectedCredit) {
                debitSelect.querySelector(`option[value='${selectedCredit}']`).disabled = true;
            }
        }

        function toggleExpenseCategory() {
            const selectedCreditOption = creditSelect.options[creditSelect.selectedIndex];
            if (selectedCreditOption && selectedCreditOption.dataset.type === 'expense') {
                expenseWrapper.classList.remove('d-none');
            } else {
                expenseWrapper.classList.add('d-none');
                expenseCategorySelect.value = ''; // Reset value when hidden
            }
        }

        debitSelect.addEventListener('change', updateAccountOptions);
        creditSelect.addEventListener('change', function() {
            updateAccountOptions();
            toggleExpenseCategory();
        });

        transactionForm.addEventListener('submit', function(e) {
            if (debitSelect.value && debitSelect.value === creditSelect.value) {
                e.preventDefault();
                modalErrorAlert.textContent = 'Error: Debit and Credit accounts cannot be the same.';
                modalErrorAlert.classList.remove('d-none');
            } else {
                modalErrorAlert.classList.add('d-none');
            }
        });

        // Initial setup on modal open
        updateAccountOptions();
        toggleExpenseCategory();
    }
});
</script>
