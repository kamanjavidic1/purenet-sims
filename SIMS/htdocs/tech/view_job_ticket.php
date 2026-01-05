<?php
require_once 'tech_template.php';
$pdo = t_sims_start_session_and_connect_db();

$page_title = "View Job Ticket";
$technician_id = $_SESSION['user_id'];
$ticket_id = $_GET['id'] ?? 0;
$ticket = null;

if ($ticket_id) {
    $stmt = $pdo->prepare("
        SELECT jt.*, c.name as client_name, c.address, c.phone 
        FROM job_tickets jt
        JOIN clients c ON jt.client_id = c.client_id
        WHERE jt.ticket_id = ? AND jt.assigned_to_user_id = ?
    ");
    $stmt->execute([$ticket_id, $technician_id]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$ticket) {
    $page_title = "Ticket Not Found";
} else {
    $page_title = "Ticket #" . $ticket['ticket_id'];
}

t_sims_display_page_header($page_title);
?>
<style>
    .details-card .label { font-weight: 600; color: #555; }
    .badge-status { font-size: 1em; padding: 0.5em 0.8em; }
</style>
<?php
t_sims_display_sidebar('Dashboard'); // Keep dashboard active as this is a view page
t_sims_display_main_content_start($page_title);
?>

<?php if ($ticket): ?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Job Details</h5>
        <a href="tech_dashboard.php" class="btn btn-sm btn-secondary"><i class="fa fa-arrow-left me-1"></i>Back to Dashboard</a>
    </div>
    <div class="card-body details-card">
        <div class="row">
            <div class="col-md-6">
                <p><span class="label">Client:</span><br><?php echo htmlspecialchars($ticket['client_name']); ?></p>
                <p><span class="label">Address:</span><br><?php echo htmlspecialchars($ticket['address']); ?></p>
                <p><span class="label">Contact:</span><br><?php echo htmlspecialchars($ticket['phone']); ?></p>
            </div>
            <div class="col-md-6">
                <p><span class="label">Job Type:</span><br><?php echo ucfirst(htmlspecialchars($ticket['job_type'])); ?></p>
                <p><span class="label">Scheduled Date:</span><br><?php echo date("M d, Y", strtotime($ticket['scheduled_date'])); ?></p>
                <p><span class="label">Status:</span><br><span class="badge rounded-pill bg-primary badge-status"><?php echo ucfirst(htmlspecialchars($ticket['status'])); ?></span></p>
            </div>
        </div>
        <hr>
        <p><span class="label">Job Description:</span></p>
        <p><?php echo nl2br(htmlspecialchars($ticket['description'])); ?></p>
        <p><span class="label">Admin Notes:</span></p>
        <p class="bg-light p-3 rounded"><?php echo nl2br(htmlspecialchars($ticket['admin_notes'])); ?></p>
    </div>
</div>
<?php else: ?>
<div class="alert alert-warning">The requested job ticket was not found or is not assigned to you.</div>
<?php endif; ?>

<?php
t_sims_display_page_footer();
?>
