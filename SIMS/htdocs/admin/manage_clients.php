<?php
// =============================================================================
// A-SIMS: Redesigned Client Hub
// =============================================================================
// This page provides a two-panel interface for managing clients. The left
// panel lists all clients, and the right panel shows a detailed "focus" view
// of the selected client, including KPIs, job history, and notes.
// =============================================================================

// --- SETUP & INITIALIZATION ---
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db(['admin', 'customercare']);
$current_role = $_SESSION['role']; // Get current user role

$page_title = "Client Hub";
$message = '';
$message_type = '';

// =============================================================================
// --- HANDLE FORM SUBMISSIONS ---
// =============================================================================

// --- Handle Add/Edit Client ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'manage_client') {
    $client_id = $_POST['client_id'] ?? null;
    $name = trim($_POST['name']);
    $contact_person = trim($_POST['contact_person']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $address = trim($_POST['address']);

    if (empty($name) || empty($phone)) {
        $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Client Name and Phone are required fields.'];
    } else {
        try {
            if (empty($client_id)) {
                $stmt = $pdo->prepare("INSERT INTO clients (name, contact_person, phone, email, address) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$name, $contact_person, $phone, $email, $address]);
                $new_client_id = $pdo->lastInsertId();
                $_SESSION['flash_message'] = ['type' => 'success', 'body' => 'Client added successfully!'];
                header("Location: manage_clients.php?id=" . $new_client_id);
                exit();
            } else {
                $stmt = $pdo->prepare("UPDATE clients SET name = ?, contact_person = ?, phone = ?, email = ?, address = ? WHERE client_id = ?");
                $stmt->execute([$name, $contact_person, $phone, $email, $address, $client_id]);
                $_SESSION['flash_message'] = ['type' => 'success', 'body' => 'Client updated successfully!'];
            }
        } catch (PDOException $e) {
            $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Error: A client with this name and address may already exist.'];
        }
    }
    $redirect_id = $client_id ?? ($_GET['id'] ?? '');
    header("Location: manage_clients.php?id=" . $redirect_id);
    exit();
}

// --- Handle Bulk Client Upload (Admin Only) ---
if ($current_role === 'admin' && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'bulk_add_clients') {
    if (isset($_FILES['client_csv']) && $_FILES['client_csv']['error'] == UPLOAD_ERR_OK) {
        $file = $_FILES['client_csv']['tmp_name'];
        $mime_type = mime_content_type($file);
        if ($mime_type != 'text/csv' && $mime_type != 'application/csv') {
             $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Invalid file type. Please upload a valid CSV file.'];
        } else {
            $handle = fopen($file, "r");
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO clients (name, contact_person, phone, email, address) VALUES (?, ?, ?, ?, ?)");
            $success_count = 0; $error_count = 0;
            fgetcsv($handle); // Skip header row
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) == 5 && !empty(trim($data[0])) && !empty(trim($data[2]))) {
                    try {
                        $stmt->execute([trim($data[0]), trim($data[1]), trim($data[2]), trim($data[3]), trim($data[4])]);
                        $success_count++;
                    } catch (PDOException $e) { $error_count++; }
                } else { $error_count++; }
            }
            fclose($handle);
            if ($error_count > 0) {
                $pdo->rollBack();
                $_SESSION['flash_message'] = ['type' => 'danger', 'body' => "Upload failed. Found errors in $error_count row(s). No clients were added."];
            } else {
                $pdo->commit();
                $_SESSION['flash_message'] = ['type' => 'success', 'body' => "Bulk import successful! Added $success_count new clients."];
            }
        }
    } else {
        $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'File upload failed. Please try again.'];
    }
    header("Location: manage_clients.php");
    exit();
}

// --- Handle saving client notes ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'save_notes') {
    $client_id_notes = $_POST['client_id_notes'];
    $notes = trim($_POST['notes']);
    try {
        $stmt = $pdo->prepare("UPDATE clients SET notes = ? WHERE client_id = ?");
        $stmt->execute([$notes, $client_id_notes]);
        $_SESSION['flash_message'] = ['type' => 'success', 'body' => 'Client notes saved successfully.'];
    } catch (PDOException $e) {
        $_SESSION['flash_message'] = ['type' => 'danger', 'body' => 'Error saving notes: ' . $e->getMessage()];
    }
    header("Location: manage_clients.php?id=" . $client_id_notes);
    exit();
}

if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message']['body'];
    $message_type = $_SESSION['flash_message']['type'];
    unset($_SESSION['flash_message']);
}

// =============================================================================
// --- DATA FETCHING ---
// =============================================================================

$search_term = $_GET['search'] ?? '';
$clients_list = [];
$sql_clients = "SELECT c.client_id, c.name, c.phone, c.email, COUNT(CASE WHEN jt.status IN ('pending', 'assigned', 'in progress') THEN jt.ticket_id END) as open_tickets_count FROM clients c LEFT JOIN job_tickets jt ON c.client_id = jt.client_id";
$params_clients = [];
if (!empty($search_term)) {
    $sql_clients .= " WHERE c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?";
    $params_clients = ["%$search_term%", "%$search_term%", "%$search_term%"];
}
$sql_clients .= " GROUP BY c.client_id, c.name, c.phone, c.email ORDER BY c.name ASC";
$stmt_clients = $pdo->prepare($sql_clients);
$stmt_clients->execute($params_clients);
$clients_list = $stmt_clients->fetchAll(PDO::FETCH_ASSOC);

$selected_client_id = $_GET['id'] ?? ($clients_list[0]['client_id'] ?? null);
$client_focus_data = null;
if ($selected_client_id) {
    $stmt_focus = $pdo->prepare("SELECT * FROM clients WHERE client_id = ?");
    $stmt_focus->execute([$selected_client_id]);
    $client_details = $stmt_focus->fetch(PDO::FETCH_ASSOC);

    if ($client_details) {
        $client_focus_data = ['details' => $client_details];
        $stmt_ltv = $pdo->prepare("SELECT SUM(t.amount) FROM transactions t JOIN job_tickets jt ON t.description LIKE CONCAT('%', jt.ticket_id, '%') WHERE jt.client_id = ?");
        $stmt_ltv->execute([$selected_client_id]);
        $client_focus_data['kpi_ltv'] = $stmt_ltv->fetchColumn() ?? 0;
        $stmt_total_jobs = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE client_id = ? AND status = 'completed'");
        $stmt_total_jobs->execute([$selected_client_id]);
        $client_focus_data['kpi_total_jobs'] = $stmt_total_jobs->fetchColumn() ?? 0;
        $stmt_last_service = $pdo->prepare("SELECT MAX(scheduled_date) FROM job_tickets WHERE client_id = ? AND status = 'completed'");
        $stmt_last_service->execute([$selected_client_id]);
        $client_focus_data['kpi_last_service'] = $stmt_last_service->fetchColumn();
        $stmt_history = $pdo->prepare("SELECT ticket_id, job_type, scheduled_date, status FROM job_tickets WHERE client_id = ? ORDER BY scheduled_date DESC");
        $stmt_history->execute([$selected_client_id]);
        $client_focus_data['job_history'] = $stmt_history->fetchAll(PDO::FETCH_ASSOC);
    }
}

// =============================================================================
// --- PAGE DISPLAY ---
// =============================================================================
a_sims_display_page_header($page_title);
?>
<style>
    .client-hub-layout { display: flex; height: calc(100vh - 180px); }
    .client-list-panel { width: 350px; flex-shrink: 0; background: #fff; border-right: 1px solid #e3e6f0; display: flex; flex-direction: column; }
    .client-focus-panel { flex-grow: 1; padding: 2rem; overflow-y: auto; background: #f8f9fc; }
    .client-list-header { padding: 1rem; border-bottom: 1px solid #e3e6f0; }
    .client-list-body { overflow-y: auto; flex-grow: 1; }
    .client-card { display: block; padding: 1rem; border-bottom: 1px solid #e3e6f0; text-decoration: none; color: #5a5c69; transition: background-color 0.2s; }
    .client-card:hover { background-color: #f8f9fc; }
    .client-card.active { background-color: #4e73df; color: #fff; }
    .client-card.active .text-muted { color: #eaecf4 !important; }
    .client-card h6 { margin-bottom: 0.25rem; }
    .client-card p { margin-bottom: 0; font-size: 0.85rem; }
    .open-tickets-badge { font-size: 0.7rem; }
    .focus-header { margin-bottom: 1.5rem; }
    .focus-kpi-card { text-align: center; }
    .focus-kpi-card .kpi-value { font-size: 1.5rem; font-weight: 700; color: #4e73df; }
    .focus-kpi-card .kpi-label { font-size: 0.8rem; text-transform: uppercase; color: #858796; }
    .focus-tabs .nav-link { color: #858796; font-weight: 600; }
    .focus-tabs .nav-link.active { color: #4e73df; border-color: #4e73df #4e73df #fff; }
    .badge-status { font-size: 0.85em; padding: 0.4em 0.7em; }
    .badge-pending { background-color: #f6c23e !important; color: #5a5c69 !important; }
    .badge-assigned { background-color: #36b9cc !important; }
    .badge-in-progress { background-color: #4e73df !important; }
    .badge-completed { background-color: #1cc88a !important; }
    .badge-cancelled { background-color: #e74a3b !important; }
    .placeholder-panel { display: grid; place-items: center; text-align: center; height: 100%; color: #b7b9cc; }
    .placeholder-panel i { font-size: 4rem; margin-bottom: 1rem; }
</style>
<?php
a_sims_display_sidebar('Clients');
a_sims_display_main_content_start($page_title);
?>
<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="client-hub-layout">
        <div class="client-list-panel">
            <div class="client-list-header d-flex flex-column gap-3">
                <form action="" method="GET">
                    <div class="input-group"><input type="text" name="search" class="form-control" placeholder="Search clients..." value="<?php echo htmlspecialchars($search_term); ?>"><button class="btn btn-outline-secondary" type="submit"><i class="fa fa-search"></i></button></div>
                </form>
                <div class="btn-group"><button class="btn btn-sm btn-primary" id="addClientBtn"><i class="fa fa-plus"></i> Add</button>
                <?php if ($current_role === 'admin'): ?>
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#bulkAddModal"><i class="fa fa-file-csv"></i> Bulk Add</button>
                <?php endif; ?>
                </div>
            </div>
            <div class="client-list-body">
                <?php if(empty($clients_list)): ?>
                    <p class="p-3 text-muted">No clients found.</p>
                <?php else: ?>
                    <?php foreach($clients_list as $client): ?>
                    <a href="?id=<?php echo $client['client_id']; ?>&search=<?php echo urlencode($search_term); ?>" class="client-card <?php echo ($selected_client_id == $client['client_id']) ? 'active' : ''; ?>">
                        <h6><?php echo htmlspecialchars($client['name']); ?></h6>
                        <p class="text-muted d-flex justify-content-between align-items-center">
                            <span><i class="fa fa-phone fa-fw me-1"></i><?php echo htmlspecialchars($client['phone']); ?></span>
                            <?php if($client['open_tickets_count'] > 0): ?>
                                <span class="badge bg-danger rounded-pill open-tickets-badge"><?php echo $client['open_tickets_count']; ?> Open</span>
                            <?php endif; ?>
                        </p>
                    </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="client-focus-panel">
            <?php if ($client_focus_data): ?>
                <?php $client = $client_focus_data['details']; ?>
                <div class="focus-header d-flex justify-content-between align-items-start">
                    <div><h2 class="mb-0"><?php echo htmlspecialchars($client['name']); ?></h2><p class="text-muted"><i class="fa fa-map-marker-alt fa-fw me-1"></i><?php echo htmlspecialchars($client['address'] ?? 'No address provided'); ?></p></div>
                    <div><a href="create_job_ticket.php?client_id=<?php echo $client['client_id']; ?>" class="btn btn-primary"><i class="fa fa-plus"></i> New Job Ticket</a><button class="btn btn-outline-secondary ms-2" id="editClientBtn"><i class="fa fa-edit"></i> Edit Client</button></div>
                </div>
                <div class="row mb-4">
                    <div class="col-md-4"><div class="card h-100"><div class="card-body focus-kpi-card"><div class="kpi-value">Ksh <?php echo number_format($client_focus_data['kpi_ltv']); ?></div><div class="kpi-label">Lifetime Value</div></div></div></div>
                    <div class="col-md-4"><div class="card h-100"><div class="card-body focus-kpi-card"><div class="kpi-value"><?php echo $client_focus_data['kpi_total_jobs']; ?></div><div class="kpi-label">Completed Jobs</div></div></div></div>
                    <div class="col-md-4"><div class="card h-100"><div class="card-body focus-kpi-card"><div class="kpi-value"><?php echo $client_focus_data['kpi_last_service'] ? date("M d, Y", strtotime($client_focus_data['kpi_last_service'])) : 'N/A'; ?></div><div class="kpi-label">Last Service</div></div></div></div>
                </div>
                <div class="card">
                    <div class="card-header focus-tabs"><ul class="nav nav-tabs card-header-tabs" id="client-info-tabs" role="tablist"><li class="nav-item"><button class="nav-link active" id="history-tab" data-bs-toggle="tab" data-bs-target="#history-pane" type="button">Job History</button></li><li class="nav-item"><button class="nav-link" id="notes-tab" data-bs-toggle="tab" data-bs-target="#notes-pane" type="button">Notes & Comms</button></li></ul></div>
                    <div class="card-body"><div class="tab-content" id="client-info-content">
                        <div class="tab-pane fade show active" id="history-pane" role="tabpanel">
                            <table class="table table-sm table-hover">
                                <thead><tr><th>Ticket ID</th><th>Job Type</th><th>Date</th><th>Status</th></tr></thead>
                                <tbody>
                                    <?php if(empty($client_focus_data['job_history'])): ?>
                                        <tr><td colspan="4" class="text-center text-muted pt-3">No job history found.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($client_focus_data['job_history'] as $job): ?>
                                        <tr>
                                            <td><a href="manage_job_tickets.php?id=<?php echo $job['ticket_id']; ?>">#<?php echo $job['ticket_id']; ?></a></td>
                                            <td><?php echo ucfirst(htmlspecialchars($job['job_type'])); ?></td>
                                            <td><?php echo date("M d, Y", strtotime($job['scheduled_date'])); ?></td>
                                            <td><span class="badge rounded-pill badge-status badge-<?php echo str_replace(' ', '-', $job['status']); ?>"><?php echo ucfirst(htmlspecialchars($job['status'])); ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="tab-pane fade" id="notes-pane" role="tabpanel">
                            <form action="manage_clients.php" method="POST">
                                <input type="hidden" name="action" value="save_notes"><input type="hidden" name="client_id_notes" value="<?php echo $client['client_id']; ?>">
                                <div class="mb-3"><label for="client_notes" class="form-label small text-muted">Add timestamped notes for your team. Old notes cannot be edited.</label><textarea name="notes" id="client_notes" class="form-control" rows="8"><?php echo htmlspecialchars($client['notes'] ?? ''); ?></textarea></div>
                                <button type="submit" class="btn btn-secondary btn-sm">Save Notes</button>
                            </form>
                        </div>
                    </div></div>
                </div>
            <?php else: ?>
                <div class="placeholder-panel"><div><i class="fa fa-users"></i><h4 class="font-weight-bold">Select a client</h4><p>Choose a client from the list on the left to view their details.</p></div></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add/Edit Client Modal -->
<div class="modal fade" id="clientFormModal" tabindex="-1" aria-labelledby="clientFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="manage_clients.php" method="POST" class="needs-validation" novalidate>
                <div class="modal-header"><h5 class="modal-title" id="clientFormModalLabel">Add New Client</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="manage_client"><input type="hidden" name="client_id" id="modal_client_id">
                    <div class="mb-3"><label for="name" class="form-label">Client Name*</label><input type="text" class="form-control" id="modal_name" name="name" required></div>
                    <div class="mb-3"><label for="phone" class="form-label">Phone*</label><input type="tel" class="form-control" id="modal_phone" name="phone" required></div>
                    <div class="mb-3"><label for="contact_person" class="form-label">Contact Person</label><input type="text" class="form-control" id="modal_contact_person" name="contact_person"></div>
                    <div class="mb-3"><label for="email" class="form-label">Email</label><input type="email" class="form-control" id="modal_email" name="email"></div>
                    <div class="mb-3"><label for="address" class="form-label">Address</label><textarea class="form-control" id="modal_address" name="address" rows="3"></textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary fw-bold" id="modal_submit_button">Add Client</button></div>
            </form>
        </div>
    </div>
</div>

<?php if ($current_role === 'admin'): ?>
<!-- Bulk Add Clients Modal -->
<div class="modal fade" id="bulkAddModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="manage_clients.php" method="POST" enctype="multipart/form-data">
                <div class="modal-header"><h5 class="modal-title">Bulk Add Clients from CSV</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="bulk_add_clients">
                    <div class="alert alert-info">
                        <p class="mb-1 small">Upload a CSV with columns: <code>name, contact_person, phone, email, address</code></p>
                        <p class="small mt-2 mb-0">'name' and 'phone' are required.</p>
                        <a href="data:text/csv;charset=utf-8,name,contact_person,phone,email,address%0AJohn%20Doe,Jane%20Doe,0712345678,john.doe@example.com,123%20Main%20St" download="client_template.csv" class="btn btn-sm btn-link p-0">Download Template</a>
                    </div>
                    <div class="mb-3"><label for="client_csv" class="form-label">CSV File*</label><input type="file" class="form-control" id="client_csv" name="client_csv" accept=".csv" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Upload and Add</button></div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const clientFormModalEl = document.getElementById('clientFormModal');
    if (!clientFormModalEl) return;

    const clientFormModal = new bootstrap.Modal(clientFormModalEl);
    const clientForm = document.querySelector('#clientFormModal form');
    const modalTitle = document.getElementById('clientFormModalLabel');
    const submitButton = document.getElementById('modal_submit_button');
    
    const clientData = <?php echo json_encode($client_focus_data['details'] ?? null); ?>;

    const addClientBtn = document.getElementById('addClientBtn');
    if(addClientBtn) {
        addClientBtn.addEventListener('click', function() {
            clientForm.reset();
            clientForm.action = 'manage_clients.php';
            document.getElementById('modal_client_id').value = '';
            modalTitle.textContent = 'Add New Client';
            submitButton.innerHTML = '<i class="fa fa-plus"></i> Add Client';
            clientFormModal.show();
        });
    }

    const editClientBtn = document.getElementById('editClientBtn');
    if(editClientBtn && clientData) {
        editClientBtn.addEventListener('click', function() {
            clientForm.reset();
            clientForm.action = `manage_clients.php?id=${clientData.client_id}&search=<?php echo urlencode($search_term); ?>`;
            
            // Populate the form
            document.getElementById('modal_client_id').value = clientData.client_id;
            document.getElementById('modal_name').value = clientData.name;
            document.getElementById('modal_phone').value = clientData.phone;
            document.getElementById('modal_contact_person').value = clientData.contact_person || '';
            document.getElementById('modal_email').value = clientData.email || '';
            // CORRECTED: Use .value for textarea elements
            document.getElementById('modal_address').value = clientData.address || '';

            modalTitle.textContent = 'Edit Client Details';
            submitButton.innerHTML = '<i class="fa fa-save"></i> Update Client';
            clientFormModal.show();
        });
    }
});
</script>
