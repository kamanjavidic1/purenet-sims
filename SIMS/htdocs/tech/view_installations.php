<?php
require_once 'tech_template.php';
$pdo = t_sims_start_session_and_connect_db();

$page_title = "My Work History";
$technician_id = $_SESSION['user_id'];
$technician_name = $_SESSION['username'];

// --- Date Filtering ---
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$active_tab = $_GET['tab'] ?? 'installations';

// --- Data Fetching ---
$installations = [];
$repairs = [];
try {
    // Fetch completed installations
    $sql_inst = "SELECT i.installation_id, i.installation_date, c.name AS client_name FROM installations i JOIN clients c ON i.client_id = c.client_id WHERE (i.technician_id = ? OR i.technician_name = ?) AND i.installation_date BETWEEN ? AND ? ORDER BY i.installation_date DESC";
    $stmt_inst = $pdo->prepare($sql_inst);
    $stmt_inst->execute([$technician_id, $technician_name, $start_date, $end_date]);
    $installations = $stmt_inst->fetchAll(PDO::FETCH_ASSOC);

    // Fetch completed repairs
    $sql_rep = "SELECT jt.ticket_id, jt.updated_at as completion_date, c.name as client_name, jt.description FROM job_tickets jt JOIN clients c ON jt.client_id = c.client_id WHERE jt.assigned_to_user_id = ? AND jt.job_type = 'repair' AND jt.status = 'completed' AND DATE(jt.updated_at) BETWEEN ? AND ? ORDER BY jt.updated_at DESC";
    $stmt_rep = $pdo->prepare($sql_rep);
    $stmt_rep->execute([$technician_id, $start_date, $end_date]);
    $repairs = $stmt_rep->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

t_sims_display_page_header($page_title);
?>
<style>
    .table-container { max-height: 60vh; overflow-y: auto; }
</style>
<?php
t_sims_display_sidebar('View Past Work');
t_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card d-flex flex-column" style="height: calc(100vh - 120px);">
    <div class="card-header">
        <div class="row align-items-center">
            <div class="col-md-4"><h5 class="mb-0">Work History</h5></div>
            <div class="col-md-8">
                <form method="GET" action="" class="row g-2 justify-content-end align-items-center">
                    <div class="col-auto"><label class="form-label">Filter by Date:</label></div>
                    <div class="col-auto"><input type="date" name="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($start_date); ?>"></div>
                    <div class="col-auto">to</div>
                    <div class="col-auto"><input type="date" name="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($end_date); ?>"></div>
                    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Filter</button></div>
                </form>
            </div>
        </div>
    </div>
    <div class="card-body">
        <ul class="nav nav-tabs" id="workHistoryTab" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'installations') ? 'active' : ''; ?>" id="installations-tab" data-bs-toggle="tab" data-bs-target="#installations-pane" type="button">Completed Installations</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'repairs') ? 'active' : ''; ?>" id="repairs-tab" data-bs-toggle="tab" data-bs-target="#repairs-pane" type="button">Completed Repairs</button></li>
        </ul>
        <div class="tab-content pt-3" id="workHistoryTabContent">
            <!-- Installations Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'installations') ? 'show active' : ''; ?>" id="installations-pane" role="tabpanel">
                <input type="text" class="form-control form-control-sm mb-2 w-25" placeholder="Search installations..." onkeyup="filterTable(this, 'installationsTable')">
                <div class="table-responsive table-container">
                    <table class="table table-hover table-striped mb-0" id="installationsTable">
                        <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Date</th><th>Client</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($installations as $inst): ?>
                            <tr>
                                <td><?php echo date("M d, Y", strtotime($inst['installation_date'])); ?></td>
                                <td><?php echo htmlspecialchars($inst['client_name']); ?></td>
                                <td><button class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#detailsModal" data-id="<?php echo $inst['installation_id']; ?>" data-type="installation" data-title="<?php echo htmlspecialchars($inst['client_name']); ?>">View Details</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Repairs Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'repairs') ? 'show active' : ''; ?>" id="repairs-pane" role="tabpanel">
                <input type="text" class="form-control form-control-sm mb-2 w-25" placeholder="Search repairs..." onkeyup="filterTable(this, 'repairsTable')">
                <div class="table-responsive table-container">
                    <table class="table table-hover table-striped mb-0" id="repairsTable">
                        <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Date</th><th>Client</th><th>Description</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($repairs as $rep): ?>
                            <tr>
                                <td><?php echo date("M d, Y", strtotime($rep['completion_date'])); ?></td>
                                <td><?php echo htmlspecialchars($rep['client_name']); ?></td>
                                <td><?php echo htmlspecialchars($rep['description']); ?></td>
                                <td><button class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#detailsModal" data-id="<?php echo $rep['ticket_id']; ?>" data-type="repair" data-title="<?php echo htmlspecialchars($rep['client_name']); ?>">View Details</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="detailsModalLabel">Details for </h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p><strong>Materials Used:</strong></p><div id="materialsList" class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Material</th><th>Serial Number</th><th>Quantity</th></tr></thead><tbody></tbody></table></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div>

<?php t_sims_display_page_footer(); ?>
<script>
function filterTable(input, tableId) {
    const searchTerm = input.value.toLowerCase();
    document.querySelectorAll(`#${tableId} tbody tr`).forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none';
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const detailsModal = document.getElementById('detailsModal');
    if(detailsModal) {
        detailsModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const recordId = button.getAttribute('data-id');
            const recordType = button.getAttribute('data-type');
            const recordTitle = button.getAttribute('data-title');
            const modalTitle = detailsModal.querySelector('.modal-title');
            const materialsListBody = detailsModal.querySelector('#materialsList tbody');

            modalTitle.textContent = `Details for ${recordTitle}`;
            materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center"><div class="spinner-border spinner-border-sm"></div></td></tr>';

            const endpoint = recordType === 'installation' ? 'fetch_tech_installation_details.php' : 'fetch_tech_repair_details.php';
            
            fetch(`${endpoint}?id=${recordId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.materials.length > 0) {
                        let tableContent = '';
                        data.materials.forEach(mat => {
                            tableContent += `<tr><td>${mat.material_name || ''}</td><td>${mat.serial_number || 'N/A'}</td><td>${mat.quantity_used}</td></tr>`;
                        });
                        materialsListBody.innerHTML = tableContent;
                    } else {
                        materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center">No materials were recorded.</td></tr>';
                    }
                })
                .catch(error => {
                    console.error('Error fetching details:', error);
                    materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center text-danger">Failed to load details.</td></tr>';
                });
        });
    }
});
</script>
