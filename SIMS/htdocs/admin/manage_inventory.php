<?php
// Use the admin template and allow both 'admin' and 'customercare' roles
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db(['admin', 'customercare']);
$current_role = $_SESSION['role']; // Store role for easy access

$page_title = "Manage Inventory";
$message = '';
$message_type = '';

// --- Handle ALL form submissions for both roles ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    try {
        // --- Action: Add/Edit a Material Type ---
        if ($action == 'manage_material') {
            $material_id = $_POST['material_id'] ?? null;
            $name = trim($_POST['name']);
            $description = trim($_POST['description']);
            $is_serialized = isset($_POST['is_serialized']) ? 1 : 0;
            
            if (empty($material_id)) {
                // ADD NEW
                $pdo->beginTransaction();
                $serial_number = trim($_POST['serial_number'] ?? '');

                $stmt = $pdo->prepare("INSERT INTO materials (name, description, is_serialized) VALUES (?, ?, ?)");
                $stmt->execute([$name, $description, $is_serialized]);
                $new_material_id = $pdo->lastInsertId();

                if ($is_serialized && !empty($serial_number)) {
                    $stmt_inv = $pdo->prepare("INSERT INTO inventory (material_id, serial_number, quantity, status, purchase_date) VALUES (?, ?, 1, 'available', CURDATE())");
                    $stmt_inv->execute([$new_material_id, $serial_number]);
                    $message = "Material type and initial inventory item added successfully!";
                } else {
                    $message = "Material type added successfully!";
                }
                $pdo->commit();
                $message_type = 'success';

            } else {
                // UPDATE EXISTING
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("UPDATE materials SET name = ?, description = ?, is_serialized = ? WHERE material_id = ?");
                $stmt->execute([$name, $description, $is_serialized, $material_id]);
                $message = "Material type updated successfully!";

                if ($is_serialized && !empty($_POST['serial_number_add'])) {
                    $new_serial = trim($_POST['serial_number_add']);
                    $stmt_inv = $pdo->prepare("INSERT INTO inventory (material_id, serial_number, quantity, status, purchase_date) VALUES (?, ?, 1, 'available', CURDATE())");
                    $stmt_inv->execute([$material_id, $new_serial]);
                    $message .= " New item ($new_serial) added to inventory.";
                }
                elseif (!$is_serialized && isset($_POST['adjustment_quantity']) && is_numeric($_POST['adjustment_quantity']) && $_POST['adjustment_quantity'] != 0) {
                    $adjustment = (int)$_POST['adjustment_quantity'];
                    $notes = trim($_POST['adjustment_notes']);
                    
                    $stmt_find = $pdo->prepare("SELECT inventory_id, quantity, notes FROM inventory WHERE material_id = ? AND serial_number IS NULL LIMIT 1");
                    $stmt_find->execute([$material_id]);
                    $inventory_item = $stmt_find->fetch();

                    if ($inventory_item) {
                        $new_quantity = $inventory_item['quantity'] + $adjustment;
                        $new_notes = $inventory_item['notes'] . "\nAdjustment (" . ($adjustment > 0 ? '+' : '') . $adjustment . "): " . $notes . " on " . date('Y-m-d');
                        $stmt_update = $pdo->prepare("UPDATE inventory SET quantity = ?, notes = ? WHERE inventory_id = ?");
                        $stmt_update->execute([$new_quantity, $new_notes, $inventory_item['inventory_id']]);
                        $message .= " Quantity adjusted by $adjustment.";
                    } else {
                        $new_notes = "Initial Stock (" . ($adjustment > 0 ? '+' : '') . $adjustment . "): " . $notes . " on " . date('Y-m-d');
                        $stmt_create = $pdo->prepare("INSERT INTO inventory (material_id, quantity, notes, purchase_date, status) VALUES (?, ?, ?, CURDATE(), 'available')");
                        $stmt_create->execute([$material_id, $adjustment, $new_notes]);
                        $message .= " New inventory entry created with quantity $adjustment.";
                    }
                }
                $pdo->commit();
                $message_type = 'success';
            }
        }
        // --- Action: Process a Returned Item ---
        elseif ($action == 'process_return') {
            $inventory_id_return = $_POST['inventory_id_return'];
            $return_notes = trim($_POST['return_notes']);

            if (empty($inventory_id_return)) {
                throw new Exception("An item must be selected to process a return.");
            }

            $stmt = $pdo->prepare("UPDATE inventory SET status = 'defective', notes = CONCAT(IFNULL(notes, ''), ?) WHERE inventory_id = ?");
            $note_to_append = "\n[Return - " . date('Y-m-d H:i') . "]: " . $return_notes;
            $stmt->execute([$note_to_append, $inventory_id_return]);

            if ($stmt->rowCount() > 0) {
                $message = "Item has been marked as defective.";
                $message_type = 'success';
            } else {
                $message = "Error: Could not find the selected inventory item.";
                $message_type = 'warning';
            }
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = "Error: " . $e->getMessage();
        $message_type = 'danger';
        if ($e instanceof PDOException && $e->getCode() == 23000) {
            $message = "Error: A material type or serial number with this name/value already exists.";
        }
    }
}

// --- Data Fetching ---
$active_tab = $_GET['tab'] ?? 'stock'; // Default to stock tab

// Fetch data for editing a material type
$material_to_edit = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM materials WHERE material_id = ?");
    $stmt->execute([$_GET['id']]);
    $material_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    $active_tab = 'types'; // Switch to the types tab when editing
}

// Fetch all inventory items for the "Inventory Stock" tab
$sql_inventory = "SELECT i.inventory_id, i.serial_number, i.quantity, i.status, i.purchase_date, i.notes, m.name as material_name, m.is_serialized FROM inventory i JOIN materials m ON i.material_id = m.material_id ORDER BY m.name, i.serial_number";
$stmt_inventory = $pdo->prepare($sql_inventory);
$stmt_inventory->execute();
$inventory_items = $stmt_inventory->fetchAll(PDO::FETCH_ASSOC);

// Fetch all material types for the "Manage Types" tab
$stmt_materials = $pdo->prepare("SELECT m.*, SUM(i.quantity) as total_quantity FROM materials m LEFT JOIN inventory i ON m.material_id = i.material_id GROUP BY m.material_id ORDER BY m.name ASC");
$stmt_materials->execute();
$materials = $stmt_materials->fetchAll(PDO::FETCH_ASSOC);

// Fetch data for return forms
$stmt_returnable = $pdo->query("SELECT i.inventory_id, i.serial_number, m.material_id FROM inventory i JOIN materials m ON i.material_id = m.material_id WHERE i.serial_number IS NOT NULL AND i.status IN ('available', 'used') ORDER BY i.serial_number");
$returnable_items_raw = $stmt_returnable->fetchAll(PDO::FETCH_ASSOC);
$returnable_items_grouped = [];
foreach ($returnable_items_raw as $item) {
    $returnable_items_grouped[$item['material_id']][] = $item;
}
$stmt_serialized_types = $pdo->query("SELECT material_id, name FROM materials WHERE is_serialized = 1 ORDER BY name");
$serialized_material_types = $stmt_serialized_types->fetchAll(PDO::FETCH_ASSOC);


a_sims_display_page_header($page_title);
?>
<!-- Barcode Scanner Library -->
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<style>
    .table-container { max-height: 65vh; overflow-y: auto; }
    .sortable-header { cursor: pointer; position: relative; }
    .sortable-header::after { font-family: "Font Awesome 6 Free"; font-weight: 900; content: "\f0dc"; position: absolute; right: 8px; top: 50%; transform: translateY(-50%); color: #ddd; font-size: 0.9em; }
    .sortable-header.asc::after { content: "\f0de"; color: #0d6efd; }
    .sortable-header.desc::after { content: "\f0dd"; color: #0d6efd; }
    #qr-reader { width: 100%; border: 1px solid #dee2e6; border-radius: .375rem; }
    .badge-status { font-size: 0.85em; padding: 0.4em 0.7em; border-radius: 0.25rem; color: #fff; }
    .badge-available { background-color: #1cc88a; }
    .badge-used { background-color: #4e73df; }
    .badge-defective { background-color: #e74a3b; }
    .badge-returned { background-color: #f6c23e; color: #5a5c69; }
</style>
<?php
// Pass the current role to the sidebar function to display the correct links
a_sims_display_sidebar('Inventory', '', $current_role);
a_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" id="inventoryTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo ($active_tab == 'stock') ? 'active' : ''; ?>" id="stock-tab" data-bs-toggle="tab" data-bs-target="#stock-pane" type="button" role="tab">Inventory Stock</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo ($active_tab == 'types') ? 'active' : ''; ?>" id="types-tab" data-bs-toggle="tab" data-bs-target="#types-pane" type="button" role="tab">Manage Types & Returns</button>
            </li>
        </ul>
    </div>
    <div class="card-body">
        <div class="tab-content" id="inventoryTabContent">
            <!-- Inventory Stock Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'stock') ? 'show active' : ''; ?>" id="stock-pane" role="tabpanel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">All Inventory Items</h5>
                    <input type="text" id="inventorySearch" class="form-control form-control-sm w-25" placeholder="Filter items...">
                </div>
                <div class="table-responsive table-container">
                    <table class="table table-hover table-striped" id="inventoryTable">
                        <thead class="table-light" style="position: sticky; top: 0;">
                            <tr><th>Material Name</th><th>Serial Number</th><th>Quantity</th><th>Status</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_items as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['material_name']); ?></td>
                                <td><?php echo htmlspecialchars($item['serial_number'] ?? 'N/A (Bulk)'); ?></td>
                                <td><?php echo htmlspecialchars($item['quantity']); ?></td>
                                <td><span class="badge badge-status badge-<?php echo str_replace(' ', '-', $item['status']); ?>"><?php echo ucfirst(htmlspecialchars($item['status'])); ?></span></td>
                                <td><button class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#detailsModal" data-item-details='<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>'>View</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Manage Types & Returns Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'types') ? 'show active' : ''; ?>" id="types-pane" role="tabpanel">
                <div class="row">
                    <div class="col-xl-8 mb-4 mb-xl-0">
                        <div class="card h-100">
                           <div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Material Types</h5><input type="text" id="materialSearch" class="form-control form-control-sm w-50" placeholder="Filter types..."></div>
                           <div class="card-body p-0"><div class="table-container">
                               <table class="table table-hover mb-0" id="materialsTable">
                                   <thead class="table-light" style="position: sticky; top: 0;"><tr><th class="sortable-header" data-column-index="0">Name</th><th class="sortable-header" data-column-index="1">Description</th><th class="sortable-header" data-column-index="2">Serialized</th><th class="sortable-header" data-column-index="3">Stock</th><th>Actions</th></tr></thead>
                                   <tbody>
                                       <?php foreach ($materials as $material): ?>
                                       <tr>
                                           <td><?php echo htmlspecialchars($material['name']); ?></td>
                                           <td><?php echo htmlspecialchars($material['description']); ?></td>
                                           <td><?php echo $material['is_serialized'] ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>'; ?></td>
                                           <td><?php echo (int)$material['total_quantity']; ?></td>
                                           <td><a href="?action=edit&id=<?php echo $material['material_id']; ?>#material-form" class="btn btn-sm btn-warning"><i class="fa fa-edit"></i></a> <a href="?action=delete&id=<?php echo $material['material_id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?');"><i class="fa fa-trash"></i></a></td>
                                       </tr>
                                       <?php endforeach; ?>
                                   </tbody>
                               </table>
                           </div></div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="card mb-4" id="material-form">
                            <div class="card-header"><h5 class="mb-0"><?php echo $material_to_edit ? 'Edit Material Type' : 'Add New Material Type'; ?></h5></div>
                            <div class="card-body">
                                <form action="manage_inventory.php?tab=types" method="POST">
                                    <input type="hidden" name="action" value="manage_material">
                                    <input type="hidden" name="material_id" value="<?php echo $material_to_edit['material_id'] ?? ''; ?>">
                                    <h6>Material Details</h6>
                                    <div class="mb-3"><label for="name" class="form-label">Name <span class="text-danger">*</span></label><input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($material_to_edit['name'] ?? ''); ?>" required></div>
                                    <div class="mb-3"><label for="description" class="form-label">Description</label><textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($material_to_edit['description'] ?? ''); ?></textarea></div>
                                    <div class="mb-3 form-check"><input type="checkbox" class="form-check-input" id="is_serialized" name="is_serialized" value="1" <?php echo ($material_to_edit['is_serialized'] ?? 0) ? 'checked' : ''; ?>><label class="form-check-label" for="is_serialized">Serialized Item</label></div>
                                    <hr><h6>Inventory Management</h6>
                                    <div id="new_material_serial_section" class="mb-3"><label for="serial_number" class="form-label">First Item's Serial</label><div class="input-group"><input type="text" class="form-control" id="serial_number" name="serial_number" placeholder="Scan or enter..."><button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#scannerModal" data-input-target="serial_number"><i class="fa fa-camera"></i></button></div></div>
                                    <div id="edit_serial_section" class="mb-3"><label for="serial_number_add" class="form-label">Add New Item to Stock</label><div class="input-group"><input type="text" class="form-control" id="serial_number_add" name="serial_number_add" placeholder="Scan or enter new serial..."><button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#scannerModal" data-input-target="serial_number_add"><i class="fa fa-camera"></i></button></div></div>
                                    <div id="edit_quantity_section" class="mb-3"><label for="adjustment_quantity" class="form-label">Adjust Quantity</label><input type="number" class="form-control" id="adjustment_quantity" name="adjustment_quantity" placeholder="e.g., 10 or -5"><label for="adjustment_notes" class="form-label mt-2">Reason</label><input type="text" class="form-control" id="adjustment_notes" name="adjustment_notes" placeholder="e.g., New stock arrival"></div>
                                    <div class="d-grid gap-2 mt-4"><button type="submit" class="btn btn-primary"><?php echo $material_to_edit ? 'Update' : 'Add Material'; ?></button><?php if ($material_to_edit): ?><a href="manage_inventory.php?tab=types" class="btn btn-secondary">Cancel Edit</a><?php endif; ?></div>
                                </form>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header"><h5 class="mb-0">Process Routers Return</h5></div>
                            <div class="card-body">
                                <form action="manage_inventory.php?tab=types" method="POST">
                                    <input type="hidden" name="action" value="process_return">
                                    <div class="mb-3"><label for="material_type_return" class="form-label">Select Router Type <span class="text-danger">*</span></label><select class="form-select" id="material_type_return" name="material_type_return" required><option value="" disabled selected>Select Router Model...</option><?php foreach ($serialized_material_types as $type): ?><option value="<?php echo $type['material_id']; ?>"><?php echo htmlspecialchars($type['name']); ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label for="inventory_id_return" class="form-label">Select Serial Number <span class="text-danger">*</span></label><select class="form-select" id="inventory_id_return" name="inventory_id_return" required disabled><option value="" disabled selected>First select a material type...</option></select></div>
                                    <div class="mb-3"><label for="return_notes" class="form-label">Reason for Return</label><textarea class="form-control" id="return_notes" name="return_notes" rows="2" placeholder="e.g., Faulty, damaged..." required></textarea></div>
                                    <div class="d-grid"><button type="submit" class="btn btn-danger">Mark as Defective</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->
<div class="modal fade" id="detailsModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Inventory Item Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row"><div class="col-md-6"><p><strong>Material:</strong> <span id="modal_material_name"></span></p><p><strong>Serial Number:</strong> <span id="modal_serial_number"></span></p></div><div class="col-md-6"><p><strong>Quantity:</strong> <span id="modal_quantity"></span></p><p><strong>Status:</strong> <span id="modal_status"></span></p><p><strong>Purchase Date:</strong> <span id="modal_purchase_date"></span></p></div></div><hr><h5>Item Notes & History</h5><div id="modal_notes" class="bg-light p-3 rounded" style="white-space: pre-wrap; max-height: 300px; overflow-y: auto;"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div>
<div class="modal fade" id="scannerModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Scan Barcode / QR Code</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div id="qr-reader"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div>

<?php a_sims_display_page_footer(); ?>
<script>
const returnableItemsByMaterial = <?php echo json_encode($returnable_items_grouped); ?>;
document.addEventListener('DOMContentLoaded', function() {
    // --- Dependent Dropdowns for Item Return ---
    const materialTypeReturn = document.getElementById('material_type_return');
    const inventoryIdReturn = document.getElementById('inventory_id_return');
    materialTypeReturn.addEventListener('change', function() {
        const selectedMaterialId = this.value;
        inventoryIdReturn.innerHTML = '<option value="" disabled selected>Choose a serial number...</option>';
        if (selectedMaterialId && returnableItemsByMaterial[selectedMaterialId]) {
            inventoryIdReturn.disabled = false;
            returnableItemsByMaterial[selectedMaterialId].forEach(item => {
                const option = document.createElement('option');
                option.value = item.inventory_id;
                option.textContent = item.serial_number;
                inventoryIdReturn.appendChild(option);
            });
        } else {
            inventoryIdReturn.disabled = true;
        }
    });

    // --- Inventory Management Sections Toggle ---
    const isSerializedCheckbox = document.getElementById('is_serialized');
    const newMaterialSerialSection = document.getElementById('new_material_serial_section');
    const editSerialSection = document.getElementById('edit_serial_section');
    const editQuantitySection = document.getElementById('edit_quantity_section');
    const isEditing = !!document.querySelector('input[name="material_id"]').value;
    function toggleInventorySections() {
        const isSerialized = isSerializedCheckbox.checked;
        if (isEditing) {
            newMaterialSerialSection.style.display = 'none';
            editSerialSection.style.display = isSerialized ? 'block' : 'none';
            editQuantitySection.style.display = isSerialized ? 'none' : 'block';
        } else {
            newMaterialSerialSection.style.display = isSerialized ? 'block' : 'none';
            editSerialSection.style.display = 'none';
            editQuantitySection.style.display = 'none';
        }
    }
    isSerializedCheckbox.addEventListener('change', toggleInventorySections);
    toggleInventorySections();

    // --- Barcode Scanner Logic ---
    const scannerModal = document.getElementById('scannerModal');
    let html5QrCode; let activeInputTargetId;
    scannerModal.addEventListener('show.bs.modal', e => activeInputTargetId = e.relatedTarget.getAttribute('data-input-target'));
    scannerModal.addEventListener('shown.bs.modal', () => {
        html5QrCode = new Html5Qrcode("qr-reader");
        html5QrCode.start({ facingMode: "environment" }, { fps: 10, qrbox: { width: 250, height: 250 } }, (decodedText, decodedResult) => {
            if (activeInputTargetId) document.getElementById(activeInputTargetId).value = decodedText;
            html5QrCode.stop(); bootstrap.Modal.getInstance(scannerModal).hide();
        }).catch(err => console.error("Scanner start failed.", err));
    });
    scannerModal.addEventListener('hidden.bs.modal', () => {
        if (html5QrCode && html5QrCode.isScanning) html5QrCode.stop().catch(err => console.error("Scanner stop failed.", err));
    });

    // --- Live Filtering ---
    document.getElementById('inventorySearch').addEventListener('keyup', e => {
        const searchTerm = e.target.value.toLowerCase();
        document.querySelectorAll('#inventoryTable tbody tr').forEach(row => { row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none'; });
    });
    document.getElementById('materialSearch').addEventListener('keyup', e => {
        const searchTerm = e.target.value.toLowerCase();
        document.querySelectorAll('#materialsTable tbody tr').forEach(row => { row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none'; });
    });

    // --- Details Modal ---
    const detailsModal = document.getElementById('detailsModal');
    if(detailsModal) {
        detailsModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const details = JSON.parse(button.getAttribute('data-item-details'));
            const statusBadge = `<span class="badge badge-status badge-${details.status.replace(' ', '-')}">${details.status}</span>`;
            detailsModal.querySelector('#modal_material_name').textContent = details.material_name;
            detailsModal.querySelector('#modal_serial_number').textContent = details.serial_number || 'N/A (Bulk Item)';
            detailsModal.querySelector('#modal_quantity').textContent = details.quantity;
            detailsModal.querySelector('#modal_status').innerHTML = statusBadge;
            detailsModal.querySelector('#modal_purchase_date').textContent = details.purchase_date ? new Date(details.purchase_date).toLocaleDateString() : 'N/A';
            detailsModal.querySelector('#modal_notes').textContent = details.notes || 'No notes for this item.';
        });
    }
});
</script>

