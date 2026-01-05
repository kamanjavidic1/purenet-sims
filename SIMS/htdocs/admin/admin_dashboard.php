<?php
// =============================================================================
// A-SIMS: Redesigned Admin Dashboard (Command Center)
// =============================================================================
// This dashboard provides a high-level command center for business operations,
// focusing on actionable insights and key performance indicators.
// =============================================================================

// --- SETUP & INITIALIZATION ---
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "Command Center";
$message = '';
$message_type = 'info';

// --- Initialize all variables to prevent errors ---
$profit_loss_current_month = 0; $open_tickets_count = 0; $total_clients_count = 0;
$installations_chart_labels = []; $installations_chart_data = []; $repairs_chart_data = [];
$technician_performance = [];
$urgent_tickets = []; $upcoming_schedule = []; $recent_activity = [];
$available_years = [date('Y')];

try {
    // --- Get available years for filter ---
    $stmt_years = $pdo->query("SELECT DISTINCT YEAR(created_at) AS year FROM job_tickets ORDER BY year DESC");
    $available_years = $stmt_years->fetchAll(PDO::FETCH_COLUMN);
    if (empty($available_years)) { $available_years[] = date('Y'); }
    $selected_year = $_GET['year'] ?? date('Y');

    // =========================================================================
    // --- LEFT COLUMN DATA (THE 30,000-FOOT VIEW) ---
    // =========================================================================

    // --- KPI Card Data (Current Month) ---
    $current_month_start = date('Y-m-01');
    $current_month_end = date('Y-m-t');

    // Financial KPI (Profit/Loss)
    $stmt_income = $pdo->prepare("SELECT SUM(t.amount) FROM transactions t JOIN accounts a ON t.debit_account_id = a.account_id WHERE a.account_type = 'revenue' AND t.transaction_date BETWEEN ? AND ?");
    $stmt_income->execute([$current_month_start, $current_month_end]);
    $total_income_current_month = $stmt_income->fetchColumn() ?? 0;
    $stmt_expenses = $pdo->prepare("SELECT SUM(t.amount) FROM transactions t JOIN accounts a ON t.credit_account_id = a.account_id WHERE a.account_type = 'expense' AND t.transaction_date BETWEEN ? AND ?");
    $stmt_expenses->execute([$current_month_start, $current_month_end]);
    $total_expenses_current_month = $stmt_expenses->fetchColumn() ?? 0;
    $profit_loss_current_month = $total_income_current_month - $total_expenses_current_month;

    // Operational KPIs
    $open_tickets_count = $pdo->query("SELECT COUNT(*) FROM job_tickets WHERE status IN ('pending', 'assigned', 'in progress')")->fetchColumn() ?? 0;
    $total_clients_count = $pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn() ?? 0;

    // --- Chart Data (Selected Year) ---
    // Installations vs. Repairs Chart
    $all_months = array_map(fn($m) => date('F', mktime(0, 0, 0, $m, 1)), range(1, 12));
    $installations_chart_labels = $all_months;

    $stmt_inst = $pdo->prepare("SELECT MONTH(created_at) as month_num, COUNT(ticket_id) as count FROM job_tickets WHERE job_type = 'installation' AND YEAR(created_at) = ? GROUP BY month_num");
    $stmt_inst->execute([$selected_year]);
    $installs_by_month = $stmt_inst->fetchAll(PDO::FETCH_KEY_PAIR);
    $installations_chart_data = array_map(fn($m) => $installs_by_month[$m] ?? 0, range(1, 12));
    
    $stmt_rep = $pdo->prepare("SELECT MONTH(created_at) as month_num, COUNT(ticket_id) as count FROM job_tickets WHERE job_type = 'repair' AND YEAR(created_at) = ? GROUP BY month_num");
    $stmt_rep->execute([$selected_year]);
    $repairs_by_month = $stmt_rep->fetchAll(PDO::FETCH_KEY_PAIR);
    $repairs_chart_data = array_map(fn($m) => $repairs_by_month[$m] ?? 0, range(1, 12));

    // --- Technician Performance Table ---
    $stmt_tech = $pdo->prepare("SELECT u.username, COUNT(jt.ticket_id) AS total_tickets, COUNT(CASE WHEN jt.status = 'completed' THEN 1 END) AS completed_tickets FROM users u LEFT JOIN job_tickets jt ON u.user_id = jt.assigned_to_user_id AND YEAR(jt.created_at) = ? WHERE u.role = 'technician' GROUP BY u.user_id, u.username ORDER BY completed_tickets DESC");
    $stmt_tech->execute([$selected_year]);
    $technician_performance = $stmt_tech->fetchAll(PDO::FETCH_ASSOC);

    // =========================================================================
    // --- RIGHT COLUMN DATA (THE ACTION FEED) ---
    // =========================================================================

    // --- Urgent Tickets Tab ---
    $stmt_urgent = $pdo->prepare("
        SELECT jt.ticket_id, c.name AS client_name, jt.status, jt.scheduled_date, 'overdue' AS reason
        FROM job_tickets jt JOIN clients c ON jt.client_id = c.client_id
        WHERE jt.status != 'completed' AND jt.status != 'cancelled' AND jt.scheduled_date < CURDATE()
        UNION
        SELECT jt.ticket_id, c.name AS client_name, jt.status, jt.created_at as scheduled_date, 'stale' AS reason
        FROM job_tickets jt JOIN clients c ON jt.client_id = c.client_id
        WHERE jt.status = 'pending' AND jt.created_at < NOW() - INTERVAL 48 HOUR
        ORDER BY scheduled_date ASC
    ");
    $stmt_urgent->execute();
    $urgent_tickets = $stmt_urgent->fetchAll(PDO::FETCH_ASSOC);

    // --- Upcoming Schedule Tab ---
    $stmt_upcoming = $pdo->prepare("
        SELECT jt.ticket_id, c.name AS client_name, u.username AS technician_name, jt.scheduled_date
        FROM job_tickets jt
        JOIN clients c ON jt.client_id = c.client_id
        JOIN users u ON jt.assigned_to_user_id = u.user_id
        WHERE jt.status = 'assigned' AND jt.scheduled_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY
        ORDER BY jt.scheduled_date ASC
    ");
    $stmt_upcoming->execute();
    $upcoming_schedule = $stmt_upcoming->fetchAll(PDO::FETCH_ASSOC);

    // --- Recent Activity Tab (Simulated) ---
    // In a real app, this would come from a dedicated 'activity_log' table.
    $stmt_activity = $pdo->query("
        (SELECT ticket_id, client_id, status, created_at AS activity_date, 'created' as type FROM job_tickets ORDER BY created_at DESC LIMIT 3)
        UNION
        (SELECT ticket_id, client_id, status, updated_at AS activity_date, 'updated' as type FROM job_tickets WHERE updated_at IS NOT NULL ORDER BY updated_at DESC LIMIT 3)
        ORDER BY activity_date DESC LIMIT 5
    ");
    $recent_activity = $stmt_activity->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

a_sims_display_page_header($page_title);
?>
<!-- Chart.js for data visualization -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
    /* General Page Styling */
    body { background-color: #f8f9fc; }
    .card { border: none; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
    
    /* Header Styling */
    .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; }
    
    /* KPI Card Styling */
    .kpi-card { text-decoration: none; display: block; }
    .kpi-card .card-body { padding: 1.5rem; }
    .kpi-card .kpi-icon { font-size: 2.5rem; color: #e0e0e0; transition: color 0.3s; }
    .kpi-card:hover .kpi-icon { color: #c0c0c0; }
    .kpi-card .kpi-label { font-size: 0.9rem; font-weight: 700; text-transform: uppercase; }
    .kpi-card .kpi-value { font-size: 1.75rem; font-weight: 700; }
    .profit-positive { color: #1cc88a; }
    .profit-negative { color: #e74a3b; }

    /* Action Feed Styling */
    .action-feed .nav-link { color: #858796; font-weight: 600; }
    .action-feed .nav-link.active { color: #4e73df; border-bottom: 3px solid #4e73df; background: none; }
    .action-feed-item { display: flex; align-items: center; padding: 0.75rem 1rem; border-bottom: 1px solid #e3e6f0; }
    .action-feed-item:last-child { border-bottom: none; }
    .action-feed-icon { width: 40px; height: 40px; flex-shrink: 0; display: grid; place-items: center; border-radius: 50%; margin-right: 1rem; }
    .action-feed-content p { margin-bottom: 0; line-height: 1.3; }
    .action-feed-content .text-muted { font-size: 0.8rem; }
    .reason-overdue { color: #e74a3b; font-weight: 600; font-size: 0.75rem; }
    .reason-stale { color: #f6c23e; font-weight: 600; font-size: 0.75rem; }
    
    /* Technician Performance Table */
    .progress { height: 8px; }
</style>
<?php
a_sims_display_sidebar('Dashboard');
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<!-- Redesigned Page Header -->
<div class="page-header">
    <div>
        <h1 class="h3 mb-0 text-gray-800" id="dashboard-greeting">Good Morning, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h1>
        <p class="text-muted mb-0">Here's what's happening with your business today.</p>
    </div>
    <div class="d-flex align-items-center">
        <form method="GET" action="" class="d-inline-flex align-items-center me-3">
            <label for="year_filter" class="col-form-label me-2 small">YEAR:</label>
            <select class="form-select form-select-sm" id="year_filter" name="year" onchange="this.form.submit()">
                <?php foreach ($available_years as $year_option): ?>
                <option value="<?php echo htmlspecialchars($year_option); ?>" <?php echo ($selected_year == $year_option) ? 'selected' : ''; ?>><?php echo htmlspecialchars($year_option); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <div class="dropdown">
            <button class="btn btn-primary dropdown-toggle" type="button" id="createNewButton" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-plus fa-sm"></i> Create New
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="createNewButton">
                <li><a class="dropdown-item" href="create_job_ticket.php">New Job Ticket</a></li>
                <li><a class="dropdown-item" href="manage_clients.php?action=add">New Client</a></li>
                <li><a class="dropdown-item" href="accounting_dashboard.php?tab=transactions">New Transaction</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- Main Content Row -->
<div class="row">

    <!-- Left Column: The 30,000-Foot View -->
    <div class="col-xl-8 col-lg-7">
        <!-- KPI Cards -->
        <div class="row">
            <div class="col-lg-4 col-md-6 mb-4">
                <a href="accounting_dashboard.php" class="kpi-card">
                    <div class="card h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="kpi-label text-secondary">Profit/Loss (<?php echo date('F'); ?>)</div>
                                <div class="kpi-value <?php echo ($profit_loss_current_month >= 0) ? 'profit-positive' : 'profit-negative'; ?>">
                                    Ksh <?php echo number_format($profit_loss_current_month); ?>
                                </div>
                            </div>
                            <div class="kpi-icon"><i class="fas fa-chart-line"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <a href="manage_job_tickets.php" class="kpi-card">
                    <div class="card h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="kpi-label text-secondary">Open Tickets</div>
                                <div class="kpi-value text-gray-800"><?php echo $open_tickets_count; ?></div>
                            </div>
                            <div class="kpi-icon"><i class="fas fa-ticket-alt"></i></div>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <a href="manage_clients.php" class="kpi-card">
                    <div class="card h-100">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="kpi-label text-secondary">Total Clients</div>
                                <div class="kpi-value text-gray-800"><?php echo $total_clients_count; ?></div>
                            </div>
                            <div class="kpi-icon"><i class="fas fa-users"></i></div>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Charts -->
        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Job Volume (<?php echo $selected_year; ?>)</h6></div>
            <div class="card-body"><canvas id="jobVolumeChart" style="height: 250px;"></canvas></div>
        </div>
        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Technician Performance (<?php echo $selected_year; ?>)</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless table-hover mb-0">
                        <thead><tr><th>Technician</th><th class="text-center">Completed</th><th class="text-center">Total Assigned</th><th>Completion Rate</th></tr></thead>
                        <tbody>
                            <?php foreach ($technician_performance as $tech): 
                                $rate = ($tech['total_tickets'] > 0) ? ($tech['completed_tickets'] / $tech['total_tickets']) * 100 : 0;
                                $rate_color = $rate > 75 ? 'success' : ($rate > 50 ? 'warning' : 'danger');
                            ?>
                            <tr>
                                <td class="align-middle"><?php echo htmlspecialchars($tech['username']); ?></td>
                                <td class="text-center align-middle"><span class="badge bg-success rounded-pill"><?php echo $tech['completed_tickets']; ?></span></td>
                                <td class="text-center align-middle"><span class="badge bg-secondary rounded-pill"><?php echo $tech['total_tickets']; ?></span></td>
                                <td class="align-middle">
                                    <div class="progress" title="<?php echo round($rate); ?>%">
                                        <div class="progress-bar bg-<?php echo $rate_color; ?>" role="progressbar" style="width: <?php echo $rate; ?>%;" aria-valuenow="<?php echo $rate; ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: The Action Feed -->
    <div class="col-xl-4 col-lg-5">
        <div class="card shadow mb-4 action-feed">
            <div class="card-header p-0 bg-white">
                <ul class="nav nav-tabs nav-fill" id="actionFeedTab" role="tablist">
                    <li class="nav-item" role="presentation"><button class="nav-link active" id="urgent-tab" data-bs-toggle="tab" data-bs-target="#urgent-pane" type="button" role="tab">🚨 Urgent</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="schedule-tab" data-bs-toggle="tab" data-bs-target="#schedule-pane" type="button" role="tab">🗓️ Schedule</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" id="activity-tab" data-bs-toggle="tab" data-bs-target="#activity-pane" type="button" role="tab">💬 Activity</button></li>
                </ul>
            </div>
            <div class="card-body p-0">
                <div class="tab-content" id="actionFeedTabContent" style="max-height: 70vh; overflow-y: auto;">
                    <!-- Urgent Tickets Pane -->
                    <div class="tab-pane fade show active" id="urgent-pane" role="tabpanel">
                        <?php if(empty($urgent_tickets)): ?>
                            <div class="p-4 text-center text-muted">No urgent tickets. Great job!</div>
                        <?php else: ?>
                            <?php foreach($urgent_tickets as $ticket): ?>
                            <a href="manage_job_tickets.php?status=<?php echo $ticket['status']; ?>" class="action-feed-item text-decoration-none text-dark">
                                <div class="action-feed-icon bg-light"><i class="fas fa-exclamation-triangle text-danger"></i></div>
                                <div class="action-feed-content">
                                    <p>Ticket #<?php echo $ticket['ticket_id']; ?> for <strong><?php echo htmlspecialchars($ticket['client_name']); ?></strong></p>
                                    <p class="text-muted">Status: <?php echo ucfirst($ticket['status']); ?> <span class="mx-1">&middot;</span> <span class="reason-<?php echo $ticket['reason']; ?>"><?php echo ucfirst($ticket['reason']); ?></span></p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <!-- Upcoming Schedule Pane -->
                    <div class="tab-pane fade" id="schedule-pane" role="tabpanel">
                         <?php if(empty($upcoming_schedule)): ?>
                            <div class="p-4 text-center text-muted">No jobs scheduled in the next 7 days.</div>
                        <?php else: ?>
                            <?php foreach($upcoming_schedule as $ticket): ?>
                            <a href="manage_job_tickets.php?technician=<?php echo $ticket['technician_name']; ?>" class="action-feed-item text-decoration-none text-dark">
                                <div class="action-feed-icon bg-light"><i class="fas fa-calendar-check text-info"></i></div>
                                <div class="action-feed-content">
                                    <p>Ticket #<?php echo $ticket['ticket_id']; ?> for <strong><?php echo htmlspecialchars($ticket['client_name']); ?></strong></p>
                                    <p class="text-muted"><?php echo date("D, M j", strtotime($ticket['scheduled_date'])); ?> &middot; <?php echo htmlspecialchars($ticket['technician_name']); ?></p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <!-- Recent Activity Pane -->
                    <div class="tab-pane fade" id="activity-pane" role="tabpanel">
                        <?php if(empty($recent_activity)): ?>
                             <div class="p-4 text-center text-muted">No recent activity.</div>
                        <?php else: ?>
                            <?php foreach($recent_activity as $activity): 
                                $icon = $activity['type'] == 'created' ? 'fa-plus' : 'fa-check';
                                $color = $activity['type'] == 'created' ? 'primary' : 'success';
                                $text = $activity['type'] == 'created' ? 'New ticket created' : 'Ticket status updated';
                            ?>
                             <a href="manage_job_tickets.php" class="action-feed-item text-decoration-none text-dark">
                                <div class="action-feed-icon bg-light"><i class="fas <?php echo $icon; ?> text-<?php echo $color; ?>"></i></div>
                                <div class="action-feed-content">
                                    <p><strong><?php echo $text; ?></strong> (#<?php echo $activity['ticket_id']; ?>)</p>
                                    <p class="text-muted"><?php echo date("M j, g:i a", strtotime($activity['activity_date'])); ?></p>
                                </div>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Dynamic Greeting
    const hour = new Date().getHours();
    let greeting = "Good Morning";
    if (hour >= 12) greeting = "Good Afternoon";
    if (hour >= 18) greeting = "Good Evening";
    document.getElementById('dashboard-greeting').textContent = `${greeting}, <?php echo htmlspecialchars($_SESSION['username']); ?>!`;

    // --- Chart Configurations ---
    const chartDefaultOptions = { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }, plugins: { legend: { display: true, position: 'top' } } };

    // --- Job Volume Chart Initialization ---
    new Chart(document.getElementById('jobVolumeChart'), {
        type: 'bar',
        data: { 
            labels: <?php echo json_encode($installations_chart_labels); ?>, 
            datasets: [
                { 
                    label: 'Installations', 
                    data: <?php echo json_encode($installations_chart_data); ?>, 
                    backgroundColor: 'rgba(78, 115, 223, 0.7)', 
                    borderColor: 'rgba(78, 115, 223, 1)',
                    borderWidth: 1,
                    borderRadius: 4
                },
                { 
                    label: 'Repairs', 
                    data: <?php echo json_encode($repairs_chart_data); ?>, 
                    backgroundColor: 'rgba(28, 200, 138, 0.7)',
                    borderColor: 'rgba(28, 200, 138, 1)',
                    borderWidth: 1,
                    borderRadius: 4
                }
            ] 
        },
        options: chartDefaultOptions
    });
});
</script>
<?php a_sims_display_page_footer(); ?>
