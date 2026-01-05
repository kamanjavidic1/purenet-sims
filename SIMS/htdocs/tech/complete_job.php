<?php
require_once 'tech_template.php';
$pdo = t_sims_start_session_and_connect_db();

$page_title = "Complete a Job";
$message = '';
$message_type = '';
$technician_id = $_SESSION['user_id'];
$technician_name = $_SESSION['username'];

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ticket_id = $_POST['selected_ticket_id'] ?? null;
    $job_type = $_POST['job_type'] ?? '';
    $notes = trim($_POST['technician_notes']);
    $materials = $_POST['material_id'] ?? [];
    $inventory_ids_used = $_POST['inventory_id'] ?? [];
    $quantities_used = $_POST['quantity_used'] ?? [];

    if (empty($ticket_id) || empty($notes)) {
        $message = "You must select a job ticket and provide a report.";
        $message_type = 'danger';
    } else {
        try {
            $pdo->beginTransaction();

            // --- NEW: AUTOMATICALLY STOP WORK LOG ---
            // First, find the current open attendance session for this technician
            $stmt_find_att = $pdo->prepare("SELECT attendance_id FROM attendance WHERE user_id = ? AND clock_out_time IS NULL ORDER BY clock_in_time DESC LIMIT 1");
            $stmt_find_att->execute([$technician_id]);
            $current_attendance_id = $stmt_find_att->fetchColumn();

            if ($current_attendance_id) {
                // Now, find and stop the active work log associated with this attendance session and ticket
                $stmt_stop_work = $pdo->prepare("UPDATE work_logs SET end_time = NOW() WHERE attendance_id = ? AND ticket_id = ? AND end_time IS NULL");
                $stmt_stop_work->execute([$current_attendance_id, $ticket_id]);
            }
            // --- END OF NEW LOGIC ---

            // 1. Update the Job Ticket with notes and set to completed
            $note_to_append = "\n[Tech Report by " . $technician_name . " - " . date('Y-m-d H:i') . "]: " . $notes;
            $stmt_update_ticket = $pdo->prepare("UPDATE job_tickets SET status = 'completed', technician_notes = CONCAT(IFNULL(technician_notes, ''), ?), updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?");
            $stmt_update_ticket->execute([$note_to_append, $ticket_id]);

            // 2. Process materials based on job type
            if ($job_type == 'installation') {
                // Create a new installation record
                $stmt_install = $pdo->prepare("INSERT INTO installations (client_id, technician_id, technician_name, installation_date, notes) SELECT client_id, ?, ?, scheduled_date, ? FROM job_tickets WHERE ticket_id = ?");
                $stmt_install->execute([$technician_id, $technician_name, $notes, $ticket_id]);
                $installation_id = $pdo->lastInsertId();

                // Link installation record back to the ticket
                $stmt_link = $pdo->prepare("UPDATE job_tickets SET installation_id = ? WHERE ticket_id = ?");
                $stmt_link->execute([$installation_id, $ticket_id]);
                
                $log_table = 'installation_materials';
                $id_column = 'installation_id';
                $id_value = $installation_id;

            } else { // It's a repair
                $log_table = 'repair_materials';
                $id_column = 'ticket_id';
                $id_value = $ticket_id;
            }

            // 3. Log materials used for either job type
            foreach ($materials as $index => $material_id) {
                if (empty($material_id)) continue;

                $is_serialized_stmt = $pdo->prepare("SELECT is_serialized FROM materials WHERE material_id = ?");
                $is_serialized_stmt->execute([$material_id]);
                $is_serialized = $is_serialized_stmt->fetchColumn();

                if ($is_serialized) {
                    $inventory_id = $inventory_ids_used[$index] ?? null;
                    if (!$inventory_id) continue;
                    
                    $stmt_use = $pdo->prepare("UPDATE inventory SET status = 'used' WHERE inventory_id = ? AND status = 'available'");
                    $stmt_use->execute([$inventory_id]);
                    if($stmt_use->rowCount() > 0){
                        $stmt_log = $pdo->prepare("INSERT INTO $log_table ($id_column, material_id, inventory_id, quantity_used) VALUES (?, ?, ?, 1)");
                        $stmt_log->execute([$id_value, $material_id, $inventory_id]);
                    }
                } else {
                    $quantity_used = $quantities_used[$index] ?? 0;
                    if ($quantity_used <= 0) continue;
                    
                    $stmt_find_inv = $pdo->prepare("SELECT inventory_id FROM inventory WHERE material_id = ? AND serial_number IS NULL LIMIT 1");
                    $stmt_find_inv->execute([$material_id]);
                    $inventory_id = $stmt_find_inv->fetchColumn();

                    if($inventory_id){
                        $stmt_update_qty = $pdo->prepare("UPDATE inventory SET quantity = quantity - ? WHERE inventory_id = ?");
                        $stmt_update_qty->execute([$quantity_used, $inventory_id]);

                        $stmt_log = $pdo->prepare("INSERT INTO $log_table ($id_column, material_id, inventory_id, quantity_used) VALUES (?, ?, ?, ?)");
                        $stmt_log->execute([$id_value, $material_id, $inventory_id, $quantity_used]);
                    }
                }
            }

            $pdo->commit();
            $message = "Job Ticket #$ticket_id has been successfully completed and materials logged!";
            $message_type = 'success';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $message = "Error completing job: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// --- Data Fetching for Form ---
$stmt_tickets = $pdo->prepare("
    SELECT DISTINCT jt.ticket_id, jt.job_type, c.name AS client_name, c.address 
    FROM job_tickets jt 
    JOIN clients c ON jt.client_id = c.client_id 
    LEFT JOIN ticket_technicians tt ON jt.ticket_id = tt.ticket_id 
    WHERE (jt.assigned_to_user_id = ? OR tt.user_id = ?) 
    AND jt.status = 'in progress'
    ORDER BY jt.scheduled_date ASC
");
$stmt_tickets->execute([$technician_id, $technician_id]);
$open_tickets = $stmt_tickets->fetchAll(PDO::FETCH_ASSOC);

$materials = $pdo->query("SELECT material_id, name, is_serialized FROM materials ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$serialized_items = $pdo->query("SELECT i.inventory_id, i.serial_number, m.material_id, m.name FROM inventory i JOIN materials m ON i.material_id = m.material_id WHERE i.status = 'available' AND m.is_serialized = 1 ORDER BY m.name, i.serial_number")->fetchAll(PDO::FETCH_ASSOC);

t_sims_display_page_header($page_title);
?>
<style> .material-entry { border: 1px solid #e0e0e0; border-radius: 10px; padding: 15px; margin-bottom: 15px; background-color: #fdfdfd; } </style>
<?php
t_sims_display_sidebar('Close A Ticket');
t_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Log Completed Work</h5></div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" id="job_type" name="job_type" value="">

                    <div class="mb-3">
                        <label for="ticket_select" class="form-label">Select Job Ticket to Complete*</label>
                        <select class="form-select" id="ticket_select" name="selected_ticket_id" required>
                            <option value="" disabled selected>-- Choose an in-progress ticket --</option>
                            <?php if (empty($open_tickets)): ?>
                                <option value="" disabled>You have no jobs currently in progress.</option>
                            <?php else: ?>
                                <?php foreach ($open_tickets as $ticket): ?>
                                    <option value="<?php echo $ticket['ticket_id']; ?>" data-job-type="<?php echo $ticket['job_type']; ?>">
                                        #<?php echo $ticket['ticket_id']; ?> - <?php echo htmlspecialchars($ticket['client_name']); ?> (<?php echo ucfirst($ticket['job_type']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="technician_notes" class="form-label">Technician Report / Notes*</label>
                        <textarea class="form-control" id="technician_notes" name="technician_notes" rows="4" placeholder="Describe the work you performed, issues found, resolutions, etc." required></textarea>
                    </div>

                    <hr>
                    <h5 class="mb-3">Log Materials Used</h5>
                    <div id="materials_container"></div>
                    <button type="button" class="btn btn-secondary mb-4" id="add_material_btn">Add Material</button>

                    <button type="submit" class="btn btn-success w-100">Complete Job & Submit Report</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php t_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ticketSelect = document.getElementById('ticket_select');
    const jobTypeInput = document.getElementById('job_type');

    ticketSelect.addEventListener('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        jobTypeInput.value = selectedOption.dataset.jobType || '';
    });

    const materialsContainer = document.getElementById('materials_container');
    document.getElementById('add_material_btn').addEventListener('click', function() {
        const materialItemDiv = document.createElement('div');
        materialItemDiv.className = 'material-entry';
        materialItemDiv.innerHTML = `
            <div class="d-flex justify-content-end mb-2"><button type="button" class="btn-close remove-material-btn"></button></div>
            <div class="mb-3"><label class="form-label">Material Type:</label><select class="form-select material-type-select" name="material_id[]" required><option value="">-- Select --</option><?php foreach($materials as $mat) echo "<option value='{$mat['material_id']}' data-is-serialized='{$mat['is_serialized']}'>".htmlspecialchars($mat['name'])."</option>"; ?></select></div>
            <div class="material-specific-fields"></div>`;
        materialsContainer.appendChild(materialItemDiv);
    });

    materialsContainer.addEventListener('click', e => {
        if (e.target.classList.contains('remove-material-btn')) e.target.closest('.material-entry').remove();
    });

    materialsContainer.addEventListener('change', e => {
        if (e.target.classList.contains('material-type-select')) {
            const specificFieldsContainer = e.target.closest('.material-entry').querySelector('.material-specific-fields');
            const selectedOption = e.target.options[e.target.selectedIndex];
            const isSerialized = selectedOption.dataset.isSerialized === '1';
            
            if (isSerialized) {
                specificFieldsContainer.innerHTML = `<div class="mb-3"><label class="form-label">Serial Number:</label><select class="form-select" name="inventory_id[]" required><option value="">-- Select Serial --</option><?php foreach($serialized_items as $item) echo "<option value='{$item['inventory_id']}'>".htmlspecialchars($item['serial_number'])." (".htmlspecialchars($item['name']).")</option>"; ?></select></div>`;
            } else {
                specificFieldsContainer.innerHTML = `<div class="mb-3"><label class="form-label">Quantity Used:</label><input type="number" class="form-control" name="quantity_used[]" min="1" value="1" required></div>`;
            }
        }
    });
});
</script>
