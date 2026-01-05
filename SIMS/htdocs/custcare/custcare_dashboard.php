<?php
require_once 'custcare_template.php';
$pdo = c_sims_start_session_and_connect_db();

$page_title = "Customer Care Dashboard";
$message = '';
$message_type = '';

// --- Data Fetching ---
$recent_job_tickets = [];
$low_stock_items = []; // Changed from available_materials
$low_stock_count = 0;
$total_open_tickets_count = 0;
$total_clients_count = 0;

try {
    // KPI: Total Open Tickets Count (Assigned, Pending, In Progress)
    $stmt_open_tickets = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE status IN ('assigned', 'pending', 'in progress')");
    $stmt_open_tickets->execute();
    $total_open_tickets_count = $stmt_open_tickets->fetchColumn();

    // KPI: Total Clients
    $stmt_clients = $pdo->prepare("SELECT COUNT(*) FROM clients");
    $stmt_clients->execute();
    $total_clients_count = $stmt_clients->fetchColumn();
    
    // KPI & Table: Low Stock Items (re-using the count for the KPI card)
    $stmt_low_stock = $pdo->prepare("
        SELECT m.material_id, m.name AS material_name, i.quantity
        FROM inventory i
        JOIN materials m ON i.material_id = m.material_id
        WHERE m.is_serialized = 0 AND i.quantity <= 5 AND i.status = 'available'
        ORDER BY i.quantity ASC, m.name ASC
    ");
    $stmt_low_stock->execute();
    $low_stock_items = $stmt_low_stock->fetchAll(PDO::FETCH_ASSOC);
    $low_stock_count = count($low_stock_items);

    // Table: Fetch Recent Job Tickets
    $stmt_tickets = $pdo->prepare("SELECT jt.ticket_id, jt.job_type, jt.scheduled_date, jt.status, c.name AS client_name, u.username AS technician_username FROM job_tickets jt JOIN clients c ON jt.client_id = c.client_id LEFT JOIN users u ON jt.assigned_to_user_id = u.user_id ORDER BY jt.created_at DESC LIMIT 10");
    $stmt_tickets->execute();
    $recent_job_tickets = $stmt_tickets->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

c_sims_display_page_header($page_title);
?>
<style>
    .kpi-card { text-align: right; border-left-width: .25rem; transition: all 0.2s ease-in-out; }
    .kpi-card-link { text-decoration: none; }
    .kpi-card-link .kpi-card:hover { transform: translateY(-3px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
    .kpi-card .card-body { padding: 1.25rem; }
    .kpi-card .kpi-icon { font-size: 2.5rem; color: #dddfeb; }
    .kpi-card .kpi-label { font-size: 0.9rem; font-weight: 700; text-transform: uppercase; }
    .kpi-card .kpi-value { font-size: 1.5rem; font-weight: 700; }
    .table-container { max-height: 55vh; overflow-y: auto; }
    .badge-status { font-size: 0.8em; }
    .badge-pending { background-color: #f6c23e !important; color: #5a5c69 !important; }
    .badge-assigned { background-color: #36b9cc !important; }
    .badge-in-progress { background-color: #4e73df !important; }
    .badge-completed { background-color: #1cc88a !important; }
    .badge-cancelled { background-color: #e74a3b !important; }
</style>
<?php
c_sims_display_sidebar('Dashboard');
c_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- KPI Cards Row -->
<div class="row">
    <div class="col-xl-4 col-md-6 mb-4">
        <a href="../admin/manage_job_tickets.php" class="kpi-card-link">
            <div class="card kpi-card border-left-info shadow h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="kpi-label text-info">Total Open Tickets</div>
                        <div class="kpi-value text-gray-800"><?php echo $total_open_tickets_count; ?></div>
                    </div>
                    <div class="kpi-icon"><i class="fas fa-ticket-alt"></i></div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-xl-4 col-md-6 mb-4">
        <a href="../admin/manage_clients.php" class="kpi-card-link">
            <div class="card kpi-card border-left-primary shadow h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="kpi-label text-primary">Total Clients</div>
                        <div class="kpi-value text-gray-800"><?php echo $total_clients_count; ?></div>
                    </div>
                    <div class="kpi-icon"><i class="fas fa-users"></i></div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-xl-4 col-md-6 mb-4">
        <a href="../admin/manage_inventory.php" class="kpi-card-link">
            <div class="card kpi-card border-left-danger shadow h-100">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="kpi-label text-danger">Low Stock Items</div>
                        <div class="kpi-value text-gray-800"><?php echo $low_stock_count; ?></div>
                    </div>
                    <div class="kpi-icon"><i class="fas fa-box-open"></i></div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Main Content Row -->
<div class="row">
    <!-- Recent Job Tickets Column -->
    <div class="col-lg-8 mb-4">
        <div class="card shadow h-100">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Recent Job Tickets</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead class="table-light"><tr><th>ID</th><th>Client</th><th>Assigned To</th><th>Scheduled</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php if(empty($recent_job_tickets)): ?>
                                <tr><td colspan="5" class="text-center py-4">No recent job tickets found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recent_job_tickets as $ticket): ?>
                                <tr>
                                    <td><a href="../admin/manage_job_tickets.php?ticket_id=<?php echo $ticket['ticket_id']; ?>">#<?php echo $ticket['ticket_id']; ?></a></td>
                                    <td><?php echo htmlspecialchars($ticket['client_name']); ?></td>
                                    <td><?php echo htmlspecialchars($ticket['technician_username'] ?? 'N/A'); ?></td>
                                    <td><?php echo date("d M, Y", strtotime($ticket['scheduled_date'])); ?></td>
                                    <td><span class="badge rounded-pill badge-<?php echo str_replace(' ', '-', $ticket['status']); ?> badge-status"><?php echo ucfirst(htmlspecialchars($ticket['status'])); ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Low Stock Items Column -->
    <div class="col-lg-4 mb-4">
        <div class="card shadow h-100">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-danger">Low Stock Items</h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive table-container">
                    <table class="table table-hover mb-0">
                        <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Material</th><th>Qty Left</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if(empty($low_stock_items)): ?>
                                <tr><td colspan="3" class="text-center py-4">No items are low on stock.</td></tr>
                            <?php else: ?>
                                <?php foreach ($low_stock_items as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['material_name']); ?></td>
                                    <td><span class="badge bg-danger"><?php echo htmlspecialchars($item['quantity']); ?></span></td>
                                    <td>
                                        <a href="../admin/manage_inventory.php?action=edit&id=<?php echo $item['material_id']; ?>" class="btn btn-sm btn-warning">
                                            View Stock
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php c_sims_display_page_footer(); ?>
<script>
// No script needed for this page anymore as the search was removed.
</script>
