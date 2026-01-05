<?php
// =============================================================================
// A-SIMS: Manage Job Tickets with KPI Dashboard & Notifications
// =============================================================================
// This file displays all job tickets and includes a KPI dashboard. It has been
// updated to display flash messages (like SMS confirmation) from other pages.
// =============================================================================

// --- SETUP & INITIALIZATION ---
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db(['admin', 'customercare']);
$current_role = $_SESSION['role'];

$page_title = "Manage Job Tickets";
$message = '';
$message_type = '';

// --- NEW: Check for a flash message from the session ---
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message']['body'];
    $message_type = $_SESSION['flash_message']['type'];
    unset($_SESSION['flash_message']); // Clear the message so it doesn't show again
}


// Handle status updates from the modal
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_status') {
    $ticket_id = $_POST['ticket_id'];
    $new_status = $_POST['status'];
    $admin_notes = trim($_POST['admin_notes']);

    try {
        $stmt = $pdo->prepare("UPDATE job_tickets SET status = ?, admin_notes = CONCAT(IFNULL(admin_notes, ''), ?) WHERE ticket_id = ?");
        $notes_to_append = "\n[Update by " . $_SESSION['username'] . " - " . date('Y-m-d H:i') . "]: " . $admin_notes;
        $stmt->execute([$new_status, $notes_to_append, $ticket_id]);
        $message = "Ticket #$ticket_id status updated successfully!";
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = "Error updating ticket status: " . $e->getMessage();
        $message_type = 'danger';
    }
}

// Handle ticket deletion
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM job_tickets WHERE ticket_id = ?");
        $stmt->execute([$_GET['id']]);
        $message = "Ticket deleted successfully.";
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = "Error deleting ticket: " . $e->getMessage();
        $message_type = 'danger';
    }
}


// =============================================================================
// --- DATA FETCHING ---
// =============================================================================

// --- Fetch KPI Data ---
try {
    $stmt_repairs = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE job_type = 'repair' AND status IN ('pending', 'assigned', 'in progress')");
    $stmt_repairs->execute();
    $active_repairs_count = $stmt_repairs->fetchColumn();

    $stmt_installs = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE job_type = 'installation' AND status IN ('pending', 'assigned', 'in progress')");
    $stmt_installs->execute();
    $active_installs_count = $stmt_installs->fetchColumn();

    $stmt_completed = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE status = 'completed' AND DATE(created_at) = CURDATE()");
    $stmt_completed->execute();
    $completed_today_count = $stmt_completed->fetchColumn();

} catch (PDOException $e) {
    $active_repairs_count = 0;
    $active_installs_count = 0;
    $completed_today_count = 0;
    $message = "Could not load KPI data. " . $e->getMessage();
    $message_type = 'danger';
}


// --- Fetch Technicians for Filter ---
$tech_stmt = $pdo->query("SELECT user_id, username FROM users WHERE role = 'technician' ORDER BY username");
$technicians = $tech_stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch Job Tickets with Filtering ---
$sql = "SELECT jt.ticket_id, c.name AS client_name, c.phone AS client_phone, c.address AS client_address, jt.job_type, u.username AS technician_name, jt.scheduled_date, jt.status, jt.description, jt.admin_notes FROM job_tickets jt JOIN clients c ON jt.client_id = c.client_id LEFT JOIN users u ON jt.assigned_to_user_id = u.user_id";

$filters = [];
$params = [];

$status_filter = $_GET['status'] ?? 'all';
if ($status_filter !== 'all') { $filters[] = "jt.status = ?"; $params[] = $status_filter; }

$tech_filter = $_GET['technician'] ?? 'all';
if ($tech_filter !== 'all') { $filters[] = "jt.assigned_to_user_id = ?"; $params[] = $tech_filter; }

if (!empty($filters)) { $sql .= " WHERE " . implode(" AND ", $filters); }
$sql .= " ORDER BY jt.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =============================================================================
// --- PAGE DISPLAY ---
// =============================================================================
a_sims_display_page_header($page_title);
?>
<style>
    .kpi-card { transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out; }
    .kpi-card:hover { transform: translateY(-5px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15); }
    .kpi-icon { font-size: 2.5rem; opacity: 0.3; }
    .filter-btn-group .btn { margin-right: 5px; margin-bottom: 5px; }
    .badge-status { font-size: 0.85em; padding: 0.4em 0.7em; border-radius: 0.25rem; color: #fff; }
    .badge-pending { background-color: #f6c23e; color: #5a5c69;}
    .badge-assigned { background-color: #36b9cc; }
    .badge-in-progress { background-color: #4e73df; }
    .badge-completed { background-color: #1cc88a; }
    .badge-cancelled { background-color: #e74a3b; }
    .table-container { max-height: 55vh; overflow-y: auto; }
</style>
<?php
a_sims_display_sidebar('Job Tickets', 'Manage Tickets', $current_role);
a_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- KPI Cards Row -->
<div class="row mb-4">
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="card kpi-card border-left-primary shadow-sm h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Active Repairs</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $active_repairs_count; ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-wrench fa-2x text-gray-300 kpi-icon"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="card kpi-card border-left-info shadow-sm h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Active Installations</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $active_installs_count; ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-plug fa-2x text-gray-300 kpi-icon"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4 col-md-6 mb-3">
        <div class="card kpi-card border-left-success shadow-sm h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Completed Today</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $completed_today_count; ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-check-circle fa-2x text-gray-300 kpi-icon"></i></div>
                </div>
            </div>
        </div>
    </div>
</div>


<div class="card d-flex flex-column" style="height: calc(100vh - 240px);">
    <div class="card-header">
        <h5 class="mb-0">All Job Tickets</h5>
    </div>
    <div class="card-body d-flex flex-column">
        <!-- Filter Controls -->
        <form action="" method="GET" id="filterForm">
            <div class="row align-items-end mb-3">
                <div class="col-md-8 filter-btn-group">
                    <strong>Filter by Status:</strong>
                    <a href="?status=all" class="btn btn-sm <?php echo ($status_filter == 'all') ? 'btn-primary' : 'btn-outline-secondary'; ?>">All</a>
                    <a href="?status=pending" class="btn btn-sm <?php echo ($status_filter == 'pending') ? 'btn-warning' : 'btn-outline-warning'; ?>">Pending</a>
                    <a href="?status=assigned" class="btn btn-sm <?php echo ($status_filter == 'assigned') ? 'btn-info' : 'btn-outline-info'; ?>">Assigned</a>
                    <a href="?status=in progress" class="btn btn-sm <?php echo ($status_filter == 'in progress') ? 'btn-primary' : 'btn-outline-primary'; ?>">In Progress</a>
                    <a href="?status=completed" class="btn btn-sm <?php echo ($status_filter == 'completed') ? 'btn-success' : 'btn-outline-success'; ?>">Completed</a>
                    <a href="?status=cancelled" class="btn btn-sm <?php echo ($status_filter == 'cancelled') ? 'btn-danger' : 'btn-outline-danger'; ?>">Cancelled</a>
                </div>
                <div class="col-md-4">
                    <div class="input-group">
                        <select name="technician" class="form-select form-select-sm">
                            <option value="all">All Technicians</option>
                            <?php foreach ($technicians as $tech): ?>
                                <option value="<?php echo $tech['user_id']; ?>" <?php echo ($tech_filter == $tech['user_id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($tech['username']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-secondary">Apply Filter</button>
                    </div>
                </div>
            </div>
        </form>

        <!-- Tickets Table -->
        <div class="table-responsive table-container flex-grow-1">
            <table class="table table-hover table-striped">
                <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                    <tr>
                        <th>ID</th>
                        <th>Client</th>
                        <th>Job Type</th>
                        <th>Assigned To</th>
                        <th>Scheduled Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tickets)): ?>
                        <tr><td colspan="7" class="text-center">No job tickets found with the selected filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $ticket): ?>
                        <tr>
                            <td><?php echo $ticket['ticket_id']; ?></td>
                            <td><?php echo htmlspecialchars($ticket['client_name']); ?></td>
                            <td><?php echo ucfirst(htmlspecialchars($ticket['job_type'])); ?></td>
                            <td><?php echo htmlspecialchars($ticket['technician_name'] ?? 'N/A'); ?></td>
                            <td><?php echo date("M d, Y", strtotime($ticket['scheduled_date'])); ?></td>
                            <td><span class="badge badge-status badge-<?php echo str_replace(' ', '-', $ticket['status']); ?>"><?php echo ucfirst(htmlspecialchars($ticket['status'])); ?></span></td>
                            <td>
                                <button class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#viewDetailsModal" data-ticket-details='<?php echo json_encode($ticket, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>' title="View Details"><i class="fa fa-eye"></i></button>
                                <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#updateStatusModal" data-ticket-id="<?php echo $ticket['ticket_id']; ?>" data-current-status="<?php echo $ticket['status']; ?>" title="Update Status"><i class="fa fa-tasks"></i></button>
                                <a href="create_job_ticket.php?action=edit&id=<?php echo $ticket['ticket_id']; ?>" class="btn btn-sm btn-warning" title="Edit Ticket"><i class="fa fa-edit"></i></a>
                                <a href="?action=delete&id=<?php echo $ticket['ticket_id']; ?>" class="btn btn-sm btn-danger" title="Delete" onclick="return confirm('Are you sure you want to delete this ticket? This action cannot be undone.');"><i class="fa fa-trash"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Job Ticket Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="manage_job_tickets.php" method="POST">
                <div class="modal-header"><h5 class="modal-title">Update Ticket Status</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="ticket_id" id="modal_update_ticket_id">
                    <p>Updating status for Ticket #<strong id="modal_update_ticket_id_display"></strong></p>
                    <div class="mb-3"><label for="status" class="form-label">New Status</label><select class="form-select" id="modal_update_status" name="status" required><option value="pending">Pending</option><option value="assigned">Assigned</option><option value="in progress">In Progress</option><option value="completed">Completed</option><option value="cancelled">Cancelled</option></select></div>
                    <div class="mb-3"><label for="admin_notes" class="form-label">Admin Notes</label><textarea class="form-control" id="admin_notes" name="admin_notes" rows="3" placeholder="Add any relevant notes for this status change..."></textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Save Changes</button></div>
            </form>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // For View Details Modal
    const viewDetailsModal = document.getElementById('viewDetailsModal');
    if(viewDetailsModal) {
        viewDetailsModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const details = JSON.parse(button.getAttribute('data-ticket-details'));
            const modalBody = viewDetailsModal.querySelector('.modal-body');
            const statusBadge = `<span class="badge badge-status badge-${details.status.replace(/ /g, '-')}">${details.status}</span>`;
            modalBody.innerHTML = `
                <div class="row">
                    <div class="col-md-6"><h5>Ticket Info</h5><p><strong>Ticket ID:</strong> ${details.ticket_id}</p><p><strong>Job Type:</strong> ${details.job_type}</p><p><strong>Status:</strong> ${statusBadge}</p><p><strong>Scheduled Date:</strong> ${new Date(details.scheduled_date).toLocaleDateString()}</p></div>
                    <div class="col-md-6"><h5>Client & Technician</h5><p><strong>Client:</strong> ${details.client_name}</p><p><strong>Contact:</strong> ${details.client_phone || 'N/A'}</p><p><strong>Address:</strong> ${details.client_address || 'N/A'}</p><p><strong>Assigned To:</strong> ${details.technician_name || 'N/A'}</p></div>
                </div><hr><h5>Description & Notes</h5><p><strong>Description:</strong></p><div class="bg-light p-2 rounded mb-3" style="white-space: pre-wrap;">${details.description || 'No description provided.'}</div><p><strong>Admin Notes:</strong></p><div class="bg-light p-2 rounded" style="white-space: pre-wrap;">${details.admin_notes || 'No admin notes.'}</div>`;
        });
    }

    // For Update Status Modal
    const updateStatusModal = document.getElementById('updateStatusModal');
    if(updateStatusModal) {
        updateStatusModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const ticketId = button.getAttribute('data-ticket-id');
            const currentStatus = button.getAttribute('data-current-status');
            updateStatusModal.querySelector('#modal_update_ticket_id').value = ticketId;
            updateStatusModal.querySelector('#modal_update_ticket_id_display').textContent = ticketId;
            updateStatusModal.querySelector('#modal_update_status').value = currentStatus;
        });
    }
});
</script>
