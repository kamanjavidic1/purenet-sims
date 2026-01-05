<?php
// =============================================================================
// A-SIMS: Redesigned Analytics Hub
// =============================================================================
// This page provides a tabbed interface for deep-dive analytics into
// different aspects of the business: Overview, Operations, and Resources.
// =============================================================================

require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "Analytics Hub";
$message = '';
$message_type = 'danger';

// --- Date Filtering ---
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// --- Initialize Data Arrays ---
$total_installations = 0; $total_repairs = 0; $total_profit = 0; $avg_items_per_install = 0;
$financial_trend_data = []; $ticket_funnel_data = []; $top_technicians = [];
$top_materials_data = []; $fleet_cost_data = [];

try {
    // =========================================================================
    // --- DATA FETCHING (Organized by Tab) ---
    // =========================================================================

    // --- Business Overview Tab Data ---
    $stmt_inst = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE job_type = 'installation' AND scheduled_date BETWEEN ? AND ?");
    $stmt_inst->execute([$start_date, $end_date]);
    $total_installations = $stmt_inst->fetchColumn();

    $stmt_rep = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE job_type = 'repair' AND scheduled_date BETWEEN ? AND ?");
    $stmt_rep->execute([$start_date, $end_date]);
    $total_repairs = $stmt_rep->fetchColumn();

    $stmt_financials = $pdo->prepare("SELECT DATE_FORMAT(transaction_date, '%Y-%m') as month, SUM(CASE WHEN a.account_type = 'revenue' THEN t.amount ELSE 0 END) as income, SUM(CASE WHEN a.account_type = 'expense' THEN t.amount ELSE 0 END) as expense FROM transactions t JOIN accounts a ON t.debit_account_id = a.account_id OR t.credit_account_id = a.account_id WHERE t.transaction_date BETWEEN ? AND ? GROUP BY month ORDER BY month ASC");
    $stmt_financials->execute([$start_date, $end_date]);
    $financial_results = $stmt_financials->fetchAll(PDO::FETCH_ASSOC);
    foreach($financial_results as $row) {
        $profit = $row['income'] - $row['expense'];
        $financial_trend_data[$row['month']] = ['income' => $row['income'], 'expense' => $row['expense'], 'profit' => $profit];
    }
    $total_profit = array_sum(array_column($financial_trend_data, 'profit'));
    $total_income = array_sum(array_column($financial_trend_data, 'income'));

    // --- Operations Deep Dive Tab Data ---
    $stmt_funnel = $pdo->prepare("SELECT status, COUNT(*) as count FROM job_tickets WHERE created_at BETWEEN ? AND ? GROUP BY status");
    $stmt_funnel->execute([$start_date . ' 00:00:00', $end_date . ' 23:59:59']);
    $ticket_funnel_data = $stmt_funnel->fetchAll(PDO::FETCH_KEY_PAIR);
    // Ensure all statuses are present for the funnel chart
    $funnel_statuses = ['pending', 'assigned', 'in progress', 'completed', 'cancelled'];
    foreach($funnel_statuses as $status) {
        if (!isset($ticket_funnel_data[$status])) {
            $ticket_funnel_data[$status] = 0;
        }
    }


    $stmt_tech = $pdo->prepare("SELECT u.username, COUNT(jt.ticket_id) as completed_jobs, AVG(TIMESTAMPDIFF(HOUR, jt.created_at, jt.updated_at)) as avg_completion_hours FROM job_tickets jt JOIN users u ON jt.assigned_to_user_id = u.user_id WHERE jt.status = 'completed' AND jt.scheduled_date BETWEEN ? AND ? GROUP BY u.username ORDER BY completed_jobs DESC LIMIT 5");
    $stmt_tech->execute([$start_date, $end_date]);
    $top_technicians = $stmt_tech->fetchAll(PDO::FETCH_ASSOC);

    // --- Resource Management Tab Data ---
    $stmt_mats = $pdo->prepare("SELECT m.name, SUM(im.quantity_used) as total_used FROM installation_materials im JOIN materials m ON im.material_id = m.material_id JOIN installations i ON im.installation_id = i.installation_id WHERE i.installation_date BETWEEN ? AND ? GROUP BY m.name ORDER BY total_used DESC LIMIT 10");
    $stmt_mats->execute([$start_date, $end_date]);
    $top_materials_data = $stmt_mats->fetchAll(PDO::FETCH_KEY_PAIR);

    $stmt_avg_items = $pdo->prepare("SELECT AVG(item_count) FROM (SELECT SUM(im.quantity_used) AS item_count FROM installation_materials im JOIN installations i ON im.installation_id = i.installation_id WHERE i.installation_date BETWEEN ? AND ? GROUP BY im.installation_id) AS installation_item_counts");
    $stmt_avg_items->execute([$start_date, $end_date]);
    $avg_items_per_install = $stmt_avg_items->fetchColumn() ?? 0;

    $stmt_fuel = $pdo->prepare("SELECT SUM(total_cost) FROM fuel_logs WHERE log_date BETWEEN ? AND ?");
    $stmt_fuel->execute([$start_date, $end_date]);
    $total_fuel_cost = $stmt_fuel->fetchColumn() ?? 0;

    $stmt_maint = $pdo->prepare("SELECT SUM(cost) FROM maintenance_logs WHERE maintenance_date BETWEEN ? AND ?");
    $stmt_maint->execute([$start_date, $end_date]);
    $total_maint_cost = $stmt_maint->fetchColumn() ?? 0;
    $fleet_cost_data = ['Fuel' => $total_fuel_cost, 'Maintenance' => $total_maint_cost];

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
}

a_sims_display_page_header($page_title);
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>
<style>
    .kpi-card { text-align: center; }
    .kpi-card .kpi-value { font-size: 2.5rem; font-weight: 700; }
    .kpi-card .kpi-label { font-weight: 500; color: #858796; }
    .nav-tabs .nav-link { color: #858796; font-weight: 600; }
    .nav-tabs .nav-link.active { color: #4e73df; border-color: #dee2e6 #dee2e6 #fff; border-bottom-width: 3px;}
</style>
<?php
a_sims_display_sidebar('Analytics');
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-center">
            <div class="col-auto"><label class="form-label fw-bold">Select Date Range:</label></div>
            <div class="col-md-3"><input type="date" name="start_date" class="form-control" value="<?php echo htmlspecialchars($start_date); ?>"></div>
            <div class="col-auto">to</div>
            <div class="col-md-3"><input type="date" name="end_date" class="form-control" value="<?php echo htmlspecialchars($end_date); ?>"></div>
            <div class="col-auto"><button type="submit" class="btn btn-primary">Filter</button></div>
        </form>
    </div>
</div>

<!-- Tabbed Interface -->
<ul class="nav nav-tabs" id="analyticsTab" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview-pane" type="button">📊 Business Overview</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="operations-tab" data-bs-toggle="tab" data-bs-target="#operations-pane" type="button">⚙️ Operations Deep Dive</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="resources-tab" data-bs-toggle="tab" data-bs-target="#resources-pane" type="button">📦 Resource Management</button></li>
</ul>

<div class="tab-content bg-white p-4 border border-top-0" id="analyticsTabContent">
    <!-- Business Overview Pane -->
    <div class="tab-pane fade show active" id="overview-pane" role="tabpanel">
        <div class="row">
            <div class="col-lg-3 col-md-6 mb-4"><div class="card kpi-card h-100"><div class="card-body"><div class="kpi-value text-primary"><?php echo $total_installations; ?></div><div class="kpi-label">Installations</div></div></div></div>
            <div class="col-lg-3 col-md-6 mb-4"><div class="card kpi-card h-100"><div class="card-body"><div class="kpi-value text-warning"><?php echo $total_repairs; ?></div><div class="kpi-label">Repairs</div></div></div></div>
            <div class="col-lg-3 col-md-6 mb-4"><div class="card kpi-card h-100"><div class="card-body"><div class="kpi-value text-success">Ksh <?php echo number_format($total_income); ?></div><div class="kpi-label">Total Income</div></div></div></div>
            <div class="col-lg-3 col-md-6 mb-4"><div class="card kpi-card h-100"><div class="card-body"><div class="kpi-value text-danger">Ksh <?php echo number_format($total_profit); ?></div><div class="kpi-label">Net Profit</div></div></div></div>
        </div>
        <div class="card"><div class="card-header"><h5 class="mb-0">Financial Trends</h5></div><div class="card-body"><canvas id="financialTrendChart" style="height: 350px;"></canvas></div></div>
    </div>

    <!-- Operations Deep Dive Pane -->
    <div class="tab-pane fade" id="operations-pane" role="tabpanel">
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="card h-100"><div class="card-header"><h5 class="mb-0">Ticket Funnel</h5></div><div class="card-body"><canvas id="ticketFunnelChart" style="height: 350px;"></canvas></div></div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="card h-100"><div class="card-header"><h5 class="mb-0">Top Technician Performance</h5></div>
                    <div class="card-body p-0"><div class="table-responsive"><table class="table table-striped table-hover mb-0">
                        <thead class="table-light"><tr><th>Technician</th><th class="text-center">Completed Jobs</th><th class="text-center">Avg. Time (Hrs)</th></tr></thead>
                        <tbody>
                            <?php if(empty($top_technicians)): ?>
                                <tr><td colspan="3" class="text-center">No completed jobs in this period.</td></tr>
                            <?php else: ?>
                                <?php foreach($top_technicians as $tech): ?>
                                <tr><td><?php echo htmlspecialchars($tech['username']); ?></td><td class="text-center fw-bold"><?php echo $tech['completed_jobs']; ?></td><td class="text-center"><?php echo round($tech['avg_completion_hours'], 1); ?></td></tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Resource Management Pane -->
    <div class="tab-pane fade" id="resources-pane" role="tabpanel">
        <div class="row">
            <div class="col-lg-7 mb-4">
                <div class="card h-100"><div class="card-header"><h5 class="mb-0">Top 10 Most Used Materials</h5></div><div class="card-body"><canvas id="topMaterialsChart" style="height: 350px;"></canvas></div></div>
            </div>
            <div class="col-lg-5 mb-4">
                <div class="card h-100"><div class="card-header"><h5 class="mb-0">Fleet Costs Breakdown</h5></div><div class="card-body d-flex justify-content-center align-items-center"><canvas id="fleetCostChart" style="max-height: 300px;"></canvas></div></div>
                <div class="card mt-4"><div class="card-body text-center"><h6 class="card-title">Avg. Items Per Installation</h6><p class="card-text display-4 fw-bold text-info"><?php echo round($avg_items_per_install, 1); ?></p></div></div>
            </div>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    Chart.register(ChartDataLabels);
    const defaultChartOptions = { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } } };

    // --- Financial Trend Chart ---
    new Chart(document.getElementById('financialTrendChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_keys($financial_trend_data)); ?>,
            datasets: [
                { label: 'Income', data: <?php echo json_encode(array_column($financial_trend_data, 'income')); ?>, borderColor: '#1cc88a', backgroundColor: 'rgba(28, 200, 138, 0.1)', fill: true, tension: 0.3 },
                { label: 'Expenses', data: <?php echo json_encode(array_column($financial_trend_data, 'expense')); ?>, borderColor: '#e74a3b', backgroundColor: 'rgba(231, 74, 59, 0.1)', fill: true, tension: 0.3 },
                { label: 'Profit', data: <?php echo json_encode(array_column($financial_trend_data, 'profit')); ?>, borderColor: '#4e73df', type: 'line', fill: false, tension: 0.3 }
            ]
        },
        options: { ...defaultChartOptions, scales: { y: { beginAtZero: true, ticks: { callback: value => `Ksh ${value}` } } } }
    });

    // --- Ticket Funnel Chart ---
    new Chart(document.getElementById('ticketFunnelChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_keys($ticket_funnel_data)); ?>,
            datasets: [{ label: 'Ticket Count', data: <?php echo json_encode(array_values($ticket_funnel_data)); ?>, backgroundColor: ['#f6c23e', '#36b9cc', '#4e73df', '#1cc88a', '#e74a3b'] }]
        },
        options: { ...defaultChartOptions, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }, plugins: { legend: { display: false }, datalabels: { anchor: 'end', align: 'top', color: '#666', font: { weight: 'bold' } } } }
    });

    // --- Top Materials Chart ---
    new Chart(document.getElementById('topMaterialsChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_keys($top_materials_data)); ?>,
            datasets: [{ label: 'Quantity Used', data: <?php echo json_encode(array_values($top_materials_data)); ?>, backgroundColor: '#4e73df' }]
        },
        options: { ...defaultChartOptions, indexAxis: 'y', plugins: { legend: { display: false } } }
    });

    // --- Fleet Cost Chart ---
    new Chart(document.getElementById('fleetCostChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode(array_keys($fleet_cost_data)); ?>,
            datasets: [{ data: <?php echo json_encode(array_values($fleet_cost_data)); ?>, backgroundColor: ['#f6c23e', '#858796'], hoverOffset: 4 }]
        },
        options: { ...defaultChartOptions, plugins: { legend: { position: 'bottom' }, datalabels: { formatter: (value, ctx) => { let sum = 0; let dataArr = ctx.chart.data.datasets[0].data; dataArr.map(data => { sum += data; }); let percentage = (value*100 / sum).toFixed(1)+"%"; return percentage; }, color: '#fff' } } }
    });
});
</script>
