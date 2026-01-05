<?php
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "All Installations";

// --- Date Filtering ---
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// --- Data Fetching ---
$installations = [];
try {
    $sql = "SELECT 
                i.installation_id,
                i.installation_date,
                i.notes,
                c.name AS client_name,
                u.username AS technician_name
            FROM installations i
            JOIN clients c ON i.client_id = c.client_id
            LEFT JOIN users u ON i.technician_id = u.user_id
            WHERE i.installation_date BETWEEN ? AND ?
            ORDER BY i.installation_date DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$start_date, $end_date]);
    $installations = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

a_sims_display_page_header($page_title);
?>
<style>
    .table-container { max-height: 70vh; overflow-y: auto; }
    .sortable-header { cursor: pointer; position: relative; }
    .sortable-header::after { font-family: "Font Awesome 6 Free"; font-weight: 900; content: "\f0dc"; position: absolute; right: 8px; top: 50%; transform: translateY(-50%); color: #ddd; font-size: 0.9em; }
    .sortable-header.asc::after { content: "\f0de"; color: #0d6efd; }
    .sortable-header.desc::after { content: "\f0dd"; color: #0d6efd; }
</style>
<?php
a_sims_display_sidebar('All Installations'); // Or another appropriate sidebar item
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<div class="card d-flex flex-column" style="height: calc(100vh - 120px);">
    <div class="card-header">
        <div class="row align-items-center">
            <div class="col-md-4"><h5 class="mb-0">Installation History</h5></div>
            <div class="col-md-8">
                <form method="GET" action="" class="row g-2 justify-content-end align-items-center">
                    <div class="col-auto"><label class="form-label">Filter by Date:</label></div>
                    <div class="col-auto"><input type="date" name="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($start_date); ?>"></div>
                    <div class="col-auto">to</div>
                    <div class="col-auto"><input type="date" name="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($end_date); ?>"></div>
                    <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Filter</button></div>
                    <div class="col-auto"><input type="text" id="installationSearch" class="form-control form-control-sm" placeholder="Search..."></div>
                </form>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive table-container">
            <table class="table table-hover table-striped mb-0" id="installationsTable">
                <thead class="table-light" style="position: sticky; top: 0;">
                    <tr>
                        <th class="sortable-header" data-column-index="0">Date</th>
                        <th class="sortable-header" data-column-index="1">Client</th>
                        <th class="sortable-header" data-column-index="2">Technician</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($installations)): ?>
                        <tr><td colspan="4" class="text-center">No installations found for the selected period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($installations as $inst): ?>
                        <tr>
                            <td><?php echo date("M d, Y", strtotime($inst['installation_date'])); ?></td>
                            <td><?php echo htmlspecialchars($inst['client_name']); ?></td>
                            <td><?php echo htmlspecialchars($inst['technician_name'] ?? 'N/A'); ?></td>
                            <td>
                                <button class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#detailsModal" 
                                        data-installation-id="<?php echo $inst['installation_id']; ?>"
                                        data-client-name="<?php echo htmlspecialchars($inst['client_name']); ?>"
                                        title="View Materials Used">
                                    <i class="fa fa-eye"></i> View Details
                                </button>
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
<div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="detailsModalLabel">Installation Details for </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><strong>Materials Used:</strong></p>
        <div id="materialsList" class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead><tr><th>Material</th><th>Serial Number</th><th>Quantity</th></tr></thead>
                <tbody><tr><td colspan="3" class="text-center">Loading...</td></tr></tbody>
            </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Live Filtering ---
    document.getElementById('installationSearch').addEventListener('keyup', e => {
        const searchTerm = e.target.value.toLowerCase();
        document.querySelectorAll('#installationsTable tbody tr').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none';
        });
    });

    // --- Table Sorting ---
    document.querySelectorAll('.sortable-header').forEach(header => {
        header.addEventListener('click', function() {
            const table = this.closest('table'), tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            const colIndex = this.dataset.columnIndex, isAsc = this.classList.contains('asc');
            document.querySelectorAll('.sortable-header').forEach(h => h.classList.remove('asc', 'desc'));
            this.classList.toggle('asc', !isAsc); this.classList.toggle('desc', isAsc);
            rows.sort((a, b) => {
                const valA = a.cells[colIndex].textContent.trim().toLowerCase();
                const valB = b.cells[colIndex].textContent.trim().toLowerCase();
                if (valA < valB) return isAsc ? 1 : -1; if (valA > valB) return isAsc ? -1 : 1; return 0;
            });
            rows.forEach(row => tbody.appendChild(row));
        });
    });

    // --- Details Modal AJAX ---
    const detailsModal = document.getElementById('detailsModal');
    if(detailsModal) {
        detailsModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const installationId = button.getAttribute('data-installation-id');
            const clientName = button.getAttribute('data-client-name');
            const modalTitle = detailsModal.querySelector('.modal-title');
            const materialsListBody = detailsModal.querySelector('#materialsList tbody');

            modalTitle.textContent = `Installation Details for ${clientName}`;
            materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center"><div class="spinner-border spinner-border-sm" role="status"><span class="visually-hidden">Loading...</span></div></td></tr>';

            fetch(`fetch_installation_details.php?id=${installationId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.materials.length > 0) {
                        let tableContent = '';
                        data.materials.forEach(mat => {
                            tableContent += `<tr>
                                <td>${mat.material_name}</td>
                                <td>${mat.serial_number || 'N/A'}</td>
                                <td>${mat.quantity_used}</td>
                            </tr>`;
                        });
                        materialsListBody.innerHTML = tableContent;
                    } else {
                        materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center">No materials were recorded for this installation.</td></tr>';
                    }
                })
                .catch(error => {
                    console.error('Error fetching installation details:', error);
                    materialsListBody.innerHTML = '<tr><td colspan="3" class="text-center text-danger">Failed to load details.</td></tr>';
                });
        });
    }
});
</script>
