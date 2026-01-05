<?php
// =============================================================================
// A-SIMS: Smart Job Ticket Assistant with Client & Tech SMS Notifications
// =============================================================================
// This page now sends notifications to both clients and technicians.
// =============================================================================

require_once 'admin_template.php';
require_once 'sms_handler.php';
$pdo = a_sims_start_session_and_connect_db(['admin', 'customercare']);
$current_role = $_SESSION['role'];

$page_title = "Create Job Ticket";
$message = '';
$message_type = '';
$ticket_to_edit = null;
$assigned_team_ids = [];

// --- Data Fetching ---
$clients = $pdo->query("SELECT client_id, name, phone, address FROM clients ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$technicians = $pdo->query("SELECT user_id, username, phone FROM users WHERE role = 'technician' ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['client_id'])) {
    $ticket_id = $_POST['ticket_id'] ?? null;
    $client_id = $_POST['client_id'];
    $job_type = $_POST['job_type'];
    $description = trim($_POST['description']);
    $assigned_technician_ids = $_POST['assigned_to_user_ids'] ?? [];
    $primary_technician_id = !empty($assigned_technician_ids) ? $assigned_technician_ids[0] : null;
    $scheduled_date = $_POST['scheduled_date'];
    $eta = trim($_POST['eta']); // Get the new ETA field
    $status = empty($primary_technician_id) ? 'pending' : 'assigned';
    $admin_notes = trim($_POST['admin_notes']);

    try {
        $pdo->beginTransaction();

        if (empty($ticket_id)) {
            $stmt = $pdo->prepare("INSERT INTO job_tickets (client_id, job_type, description, assigned_to_user_id, scheduled_date, status, admin_notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$client_id, $job_type, $description, $primary_technician_id, $scheduled_date, $status, $admin_notes]);
            $ticket_id_for_sms = $pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare("UPDATE job_tickets SET client_id = ?, job_type = ?, description = ?, assigned_to_user_id = ?, scheduled_date = ?, status = ?, admin_notes = ? WHERE ticket_id = ?");
            $stmt->execute([$client_id, $job_type, $description, $primary_technician_id, $scheduled_date, $status, $admin_notes, $ticket_id]);
            $ticket_id_for_sms = $ticket_id;
        }

        // --- TEAM ASSIGNMENT & SMS LOGIC ---
        $stmt_clear_team = $pdo->prepare("DELETE FROM ticket_technicians WHERE ticket_id = ?");
        $stmt_clear_team->execute([$ticket_id_for_sms]);

        $flash_message_parts = ["Job ticket saved!"];
        
        $stmt_client = $pdo->prepare("SELECT name, address, phone FROM clients WHERE client_id = ?");
        $stmt_client->execute([$client_id]);
        $client_info = $stmt_client->fetch(PDO::FETCH_ASSOC);

        if (!empty($assigned_technician_ids)) {
            $sms_tech_success = 0;
            $sms_tech_fail = 0;
            $stmt_team = $pdo->prepare("INSERT INTO ticket_technicians (ticket_id, user_id) VALUES (?, ?)");
            foreach ($assigned_technician_ids as $tech_id) {
                $stmt_team->execute([$ticket_id_for_sms, $tech_id]);
                $tech_phone = null;
                foreach ($technicians as $tech) { if ($tech['user_id'] == $tech_id) { $tech_phone = $tech['phone']; break; } }
                if ($tech_phone && $client_info) {
                    if (sendTicketNotification($tech_phone, $ticket_id_for_sms, $client_info['name'], $client_info['address'])) { $sms_tech_success++; } else { $sms_tech_fail++; }
                } else { $sms_tech_fail++; }
            }
            $flash_message_parts[] = "Tech notifications: {$sms_tech_success} sent, {$sms_tech_fail} failed.";
        }
        
        // --- CLIENT SMS LOGIC ---
        if ($client_info && !empty($client_info['phone']) && !empty($eta)) {
            if (sendClientNotification($client_info['phone'], $ticket_id_for_sms, $eta)) {
                $flash_message_parts[] = "Client SMS sent.";
            } else {
                $flash_message_parts[] = "Client SMS failed.";
            }
        }

        $pdo->commit();
        
        // --- Build the final success message ---
        $flash_message_body = implode(" ", $flash_message_parts);
        $_SESSION['flash_message'] = ['type' => 'success', 'body' => $flash_message_body];
        header("Location: manage_job_tickets.php");
        exit();

    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "Error saving job ticket: " . $e->getMessage();
        $message_type = 'danger';
    }
}

// --- Check for Edit Mode ---
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $page_title = "Edit Ticket #" . $_GET['id'];
    $stmt = $pdo->prepare("SELECT * FROM job_tickets WHERE ticket_id = ?");
    $stmt->execute([$_GET['id']]);
    $ticket_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($ticket_to_edit) {
        $stmt_team = $pdo->prepare("SELECT user_id FROM ticket_technicians WHERE ticket_id = ?");
        $stmt_team->execute([$ticket_to_edit['ticket_id']]);
        $assigned_team_ids = $stmt_team->fetchAll(PDO::FETCH_COLUMN);
    }
}

a_sims_display_page_header($page_title);
?>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<?php
a_sims_display_sidebar('Job Tickets', 'Create New Ticket', $current_role);
a_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header"><h5 class="mb-0"><?php echo $page_title; ?></h5></div>
            <div class="card-body">
                <form action="create_job_ticket.php<?php echo $ticket_to_edit ? '?action=edit&id='.$ticket_to_edit['ticket_id'] : ''; ?>" method="POST">
                    <input type="hidden" name="ticket_id" value="<?php echo $ticket_to_edit['ticket_id'] ?? ''; ?>">
                    <input type="hidden" name="original_status" value="<?php echo $ticket_to_edit['status'] ?? ''; ?>">
                    
                    <div class="mb-3">
                        <label for="client_id" class="form-label">Client*</label>
                        <select class="form-select" id="client_id" name="client_id" required>
                            <option value="" disabled selected>Select a client</option>
                            <option value="add_new" class="text-primary fw-bold">-- Add New Client --</option>
                            <?php foreach($clients as $client): ?>
                                <option value="<?php echo $client['client_id']; ?>" <?php echo ($ticket_to_edit['client_id'] ?? '') == $client['client_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($client['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="clientDetailsPreview" class="alert alert-secondary mt-2" style="display: none;">
                        <h6 class="alert-heading">Client Details</h6>
                        <p class="mb-1 small"><strong>Phone:</strong> <span id="clientPhone"></span></p>
                        <p class="mb-0 small"><strong>Address:</strong> <span id="clientAddress"></span></p>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="job_type" class="form-label">Job Type*</label>
                            <select class="form-select" id="job_type" name="job_type" required>
                                <option value="installation" <?php echo ($ticket_to_edit['job_type'] ?? '') == 'installation' ? 'selected' : ''; ?>>Installation</option>
                                <option value="repair" <?php echo ($ticket_to_edit['job_type'] ?? '') == 'repair' ? 'selected' : ''; ?>>Repair</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="scheduled_date" class="form-label">Scheduled Date*</label>
                            <input type="date" class="form-control" id="scheduled_date" name="scheduled_date" value="<?php echo htmlspecialchars($ticket_to_edit['scheduled_date'] ?? date('Y-m-d')); ?>" required>
                        </div>
                    </div>

                    <!-- NEW: ETA Field -->
                    <div class="mb-3">
                        <label for="eta" class="form-label">Expected Time of Arrival (ETA)</label>
                        <input type="text" class="form-control" id="eta" name="eta" placeholder="e.g., 10:00 AM - 12:00 PM">
                        <div class="form-text">This will be sent to the client via SMS. Leave blank to not send.</div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Job Description</label>
                        <textarea class="form-control" id="description" name="description" rows="4" placeholder="Describe the job or issue..."><?php echo htmlspecialchars($ticket_to_edit['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label for="assigned_to_user_ids" class="form-label">Assign to Technician(s)</label>
                        <select class="form-select" id="assigned_to_user_ids" name="assigned_to_user_ids[]" multiple>
                            <?php foreach($technicians as $tech): ?>
                                <option value="<?php echo $tech['user_id']; ?>" <?php echo in_array($tech['user_id'], $assigned_team_ids) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tech['username']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="admin_notes" class="form-label">Admin Notes</label>
                        <textarea class="form-control" id="admin_notes" name="admin_notes" rows="3" placeholder="Internal notes for the team..."><?php echo htmlspecialchars($ticket_to_edit['admin_notes'] ?? ''); ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end">
                        <a href="manage_job_tickets.php" class="btn btn-secondary me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary"><?php echo $ticket_to_edit ? 'Update Ticket' : 'Create Ticket'; ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Add New Client Modal -->
<div class="modal fade" id="addClientModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="addClientModalLabel">Add New Client</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form id="newClientForm" novalidate><div id="modal-alert-placeholder"></div><div class="mb-3"><label for="new_client_name" class="form-label">Client Name*</label><input type="text" class="form-control" id="new_client_name" name="new_client_name" required></div><div class="mb-3"><label for="new_client_contact_person" class="form-label">Contact Person</label><input type="text" class="form-control" id="new_client_contact_person" name="new_client_contact_person"></div><div class="mb-3"><label for="new_client_phone" class="form-label">Phone*</label><input type="tel" class="form-control" id="new_client_phone" name="new_client_phone" required></div><div class="mb-3"><label for="new_client_email" class="form-label">Email</label><input type="email" class="form-control" id="new_client_email" name="new_client_email"></div><div class="mb-3"><label for="new_client_address" class="form-label">Address</label><textarea class="form-control" id="new_client_address" name="new_client_address" rows="2"></textarea></div></form></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="saveNewClientBtn">Save Client</button></div></div></div></div>

<?php a_sims_display_page_footer(); ?>
<script>
$(document).ready(function() {
    const clientsData = <?php echo json_encode(array_column($clients, null, 'client_id')); ?>;
    const clientSelect = $('#client_id');
    const addClientModal = new bootstrap.Modal(document.getElementById('addClientModal'));
    const clientDetailsPreview = $('#clientDetailsPreview');

    clientSelect.select2({ theme: 'bootstrap-5' });
    $('#assigned_to_user_ids').select2({
        theme: 'bootstrap-5',
        placeholder: 'Select one or more technicians',
        allowClear: true
    });

    function showClientDetails(clientId) {
        if (clientId && clientsData[clientId]) {
            const client = clientsData[clientId];
            $('#clientPhone').text(client.phone || 'N/A');
            $('#clientAddress').text(client.address || 'N/A');
            clientDetailsPreview.slideDown();
        } else {
            clientDetailsPreview.slideUp();
        }
    }

    clientSelect.on('change', function() {
        const selectedValue = $(this).val();
        if (selectedValue === 'add_new') {
            $(this).val("").trigger("change"); 
            addClientModal.show();
        } else {
            showClientDetails(selectedValue);
        }
    });

    const initialClientId = clientSelect.val();
    if (initialClientId) {
        showClientDetails(initialClientId);
    }

    $('#saveNewClientBtn').on('click', function() {
        const form = $('#newClientForm');
        const alertPlaceholder = $('#modal-alert-placeholder');
        
        alertPlaceholder.html('<div class="alert alert-info">Processing...</div>');

        $.ajax({
            type: 'POST',
            url: 'add_client_ajax.php',
            data: form.serialize(),
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    clientsData[response.client_id] = {
                        client_id: response.client_id,
                        name: response.client_name,
                        phone: form.find('#new_client_phone').val(),
                        address: form.find('#new_client_address').val()
                    };
                    const newOption = new Option(response.client_name, response.client_id, true, true);
                    clientSelect.append(newOption).trigger('change');
                    addClientModal.hide();
                    form[0].reset();
                    alertPlaceholder.html('');
                } else {
                    alertPlaceholder.html(`<div class="alert alert-danger">${response.message}</div>`);
                }
            },
            error: function() {
                alertPlaceholder.html('<div class="alert alert-danger">An unexpected error occurred. Please try again.</div>');
            }
        });
    });

    $('#addClientModal').on('hidden.bs.modal', function () {
        $('#newClientForm')[0].reset();
        $('#modal-alert-placeholder').html('');
    });
});
</script>
