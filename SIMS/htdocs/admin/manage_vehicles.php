<?php
require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "Manage Vehicles";
$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    try {
        if ($action == 'manage_vehicle') {
            $vehicle_id = $_POST['vehicle_id'] ?? null;
            $make = trim($_POST['make']);
            $model = trim($_POST['model']);
            $year = trim($_POST['year']);
            $license_plate = trim($_POST['license_plate']);
            $vin = trim($_POST['vin']);
            $current_mileage = trim($_POST['current_mileage']);
            $acquisition_date = trim($_POST['acquisition_date']);
            $status = trim($_POST['status']);
            $notes = trim($_POST['notes']);

            if (empty($vehicle_id)) {
                $stmt = $pdo->prepare("INSERT INTO vehicles (make, model, year, license_plate, vin, current_mileage, acquisition_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$make, $model, $year, $license_plate, $vin, $current_mileage, $acquisition_date, $status, $notes]);
                $message = "Vehicle added successfully!";
            } else {
                $stmt = $pdo->prepare("UPDATE vehicles SET make = ?, model = ?, year = ?, license_plate = ?, vin = ?, current_mileage = ?, acquisition_date = ?, status = ?, notes = ? WHERE vehicle_id = ?");
                $stmt->execute([$make, $model, $year, $license_plate, $vin, $current_mileage, $acquisition_date, $status, $notes, $vehicle_id]);
                $message = "Vehicle updated successfully!";
            }
            $message_type = 'success';
        } 
        elseif ($action == 'add_fuel_log') {
            $pdo->beginTransaction();

            $vehicle_id = $_POST['vehicle_id'];
            $log_date = $_POST['log_date'];
            $odometer_reading = $_POST['odometer_reading'];
            $fuel_amount_liters = $_POST['fuel_amount_liters'];
            $cost_per_liter = $_POST['cost_per_liter'];
            $total_cost = $fuel_amount_liters * $cost_per_liter;
            $location = trim($_POST['location']);
            $notes = trim($_POST['notes']);
            $debit_account_id = $_POST['debit_account_id'];

            $stmt = $pdo->prepare("INSERT INTO fuel_logs (vehicle_id, log_date, odometer_reading, fuel_amount_liters, cost_per_liter, total_cost, location, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$vehicle_id, $log_date, $odometer_reading, $fuel_amount_liters, $cost_per_liter, $total_cost, $location, $notes]);
            $fuel_log_id = $pdo->lastInsertId();

            $description = "Fuel purchase for vehicle ID $vehicle_id";
            
            $stmt_trans = $pdo->prepare("INSERT INTO transactions (transaction_date, description, amount, debit_account_id, credit_account_id, expense_category_id, related_entity_type, related_entity_id) VALUES (?, ?, ?, ?, 11, 5, 'fuel_log', ?)");
            $stmt_trans->execute([$log_date, $description, $total_cost, $debit_account_id, $fuel_log_id]);
            
            $stmt_update_mileage = $pdo->prepare("UPDATE vehicles SET current_mileage = ? WHERE vehicle_id = ? AND current_mileage < ?");
            $stmt_update_mileage->execute([$odometer_reading, $vehicle_id, $odometer_reading]);

            $pdo->commit();
            $message = "Fuel log and expense transaction created successfully!";
            $message_type = 'success';
        }
        elseif ($action == 'add_maintenance_log') {
            $pdo->beginTransaction();

            $vehicle_id = $_POST['vehicle_id'];
            $maintenance_date = $_POST['maintenance_date'];
            $odometer_reading = $_POST['odometer_reading'];
            $service_type = trim($_POST['service_type']);
            $description = trim($_POST['description']);
            $cost = $_POST['cost'];
            $performed_by = trim($_POST['performed_by']);
            $debit_account_id = $_POST['debit_account_id'];

            $stmt = $pdo->prepare("INSERT INTO maintenance_logs (vehicle_id, maintenance_date, odometer_reading, service_type, description, cost, performed_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$vehicle_id, $maintenance_date, $odometer_reading, $service_type, $description, $cost, $performed_by]);
            $maintenance_log_id = $pdo->lastInsertId();

            $trans_description = "Maintenance: $service_type for vehicle ID $vehicle_id";

            $stmt_trans = $pdo->prepare("INSERT INTO transactions (transaction_date, description, amount, debit_account_id, credit_account_id, expense_category_id, related_entity_type, related_entity_id) VALUES (?, ?, ?, ?, 11, 7, 'maintenance_log', ?)");
            $stmt_trans->execute([$maintenance_date, $trans_description, $cost, $debit_account_id, $maintenance_log_id]);

            $stmt_update_mileage = $pdo->prepare("UPDATE vehicles SET current_mileage = ? WHERE vehicle_id = ? AND current_mileage < ?");
            $stmt_update_mileage->execute([$odometer_reading, $vehicle_id, $odometer_reading]);
            
            $pdo->commit();
            $message = "Maintenance log and expense transaction created successfully!";
            $message_type = 'success';
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = "Error: " . $e->getMessage();
        $message_type = 'danger';
    }
}

// Data Fetching
$active_tab = $_GET['tab'] ?? 'fleet';

$vehicle_to_edit = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM vehicles WHERE vehicle_id = ?");
    $stmt->execute([$_GET['id']]);
    $vehicle_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
    $active_tab = 'fleet';
}

$stmt_vehicles = $pdo->prepare("SELECT * FROM vehicles ORDER BY make, model ASC");
$stmt_vehicles->execute();
$vehicles = $stmt_vehicles->fetchAll(PDO::FETCH_ASSOC);

$stmt_fuel_logs = $pdo->prepare("SELECT f.*, v.license_plate FROM fuel_logs f JOIN vehicles v ON f.vehicle_id = v.vehicle_id ORDER BY f.log_date DESC");
$stmt_fuel_logs->execute();
$fuel_logs = $stmt_fuel_logs->fetchAll(PDO::FETCH_ASSOC);

$stmt_maint_logs = $pdo->prepare("SELECT m.*, v.license_plate FROM maintenance_logs m JOIN vehicles v ON m.vehicle_id = v.vehicle_id ORDER BY m.maintenance_date DESC");
$stmt_maint_logs->execute();
$maintenance_logs = $stmt_maint_logs->fetchAll(PDO::FETCH_ASSOC);

$stmt_asset_accounts = $pdo->query("SELECT account_id, account_name FROM accounts WHERE account_type = 'asset'");
$asset_accounts = $stmt_asset_accounts->fetchAll(PDO::FETCH_ASSOC);

a_sims_display_page_header($page_title);
?>
<style>
    .table-container { max-height: 65vh; overflow-y: auto; }
</style>
<?php
a_sims_display_sidebar('Vehicles');
a_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" id="vehicleTab" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'fleet') ? 'active' : ''; ?>" id="fleet-tab" data-bs-toggle="tab" data-bs-target="#fleet-pane" type="button">Fleet Overview</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'fuel') ? 'active' : ''; ?>" id="fuel-tab" data-bs-toggle="tab" data-bs-target="#fuel-pane" type="button">Fuel Logs</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link <?php echo ($active_tab == 'maintenance') ? 'active' : ''; ?>" id="maintenance-tab" data-bs-toggle="tab" data-bs-target="#maintenance-pane" type="button">Maintenance Logs</button></li>
        </ul>
    </div>
    <div class="card-body">
        <div class="tab-content" id="vehicleTabContent">
            <!-- Fleet Overview Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'fleet') ? 'show active' : ''; ?>" id="fleet-pane" role="tabpanel">
                <div class="row">
                    <div class="col-xl-8 mb-4 mb-xl-0">
                        <div class="card h-100">
                            <div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Fleet</h5><input type="text" id="vehicleSearch" class="form-control form-control-sm w-50" placeholder="Filter by make, model, plate..."></div>
                            <div class="card-body p-0"><div class="table-container">
                                <table class="table table-hover mb-0" id="vehiclesTable">
                                    <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Make</th><th>Model</th><th>License Plate</th><th>Status</th><th>Actions</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($vehicles as $vehicle): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($vehicle['make']); ?></td>
                                            <td><?php echo htmlspecialchars($vehicle['model']); ?></td>
                                            <td><?php echo htmlspecialchars($vehicle['license_plate']); ?></td>
                                            <td><span class="badge bg-<?php echo $vehicle['status'] == 'active' ? 'success' : ($vehicle['status'] == 'in_maintenance' ? 'warning' : 'secondary'); ?>"><?php echo ucfirst(str_replace('_', ' ', $vehicle['status'])); ?></span></td>
                                            <td><a href="?action=edit&id=<?php echo $vehicle['vehicle_id']; ?>#vehicle-form" class="btn btn-sm btn-warning" title="Edit"><i class="fa fa-edit"></i></a> <a href="?action=delete_vehicle&id=<?php echo $vehicle['vehicle_id']; ?>" class="btn btn-sm btn-danger" title="Delete" onclick="return confirm('Are you sure?');"><i class="fa fa-trash"></i></a></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div></div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="card" id="vehicle-form">
                            <div class="card-header"><h5 class="mb-0"><?php echo $vehicle_to_edit ? 'Edit Vehicle' : 'Add New Vehicle'; ?></h5></div>
                            <div class="card-body">
                                <form action="manage_vehicles.php" method="POST">
                                    <input type="hidden" name="action" value="manage_vehicle"><input type="hidden" name="vehicle_id" value="<?php echo $vehicle_to_edit['vehicle_id'] ?? ''; ?>">
                                    <div class="row">
                                        <div class="col-md-6 mb-3"><label for="make" class="form-label">Make*</label><input type="text" class="form-control" id="make" name="make" value="<?php echo htmlspecialchars($vehicle_to_edit['make'] ?? ''); ?>" required></div>
                                        <div class="col-md-6 mb-3"><label for="model" class="form-label">Model*</label><input type="text" class="form-control" id="model" name="model" value="<?php echo htmlspecialchars($vehicle_to_edit['model'] ?? ''); ?>" required></div>
                                    </div>
                                    <div class="mb-3"><label for="license_plate" class="form-label">License Plate*</label><input type="text" class="form-control" id="license_plate" name="license_plate" value="<?php echo htmlspecialchars($vehicle_to_edit['license_plate'] ?? ''); ?>" required></div>
                                    <div class="mb-3"><label for="status" class="form-label">Status</label><select class="form-select" id="status" name="status"><option value="active" <?php echo ($vehicle_to_edit['status'] ?? '') == 'active' ? 'selected' : ''; ?>>Active</option><option value="in_maintenance" <?php echo ($vehicle_to_edit['status'] ?? '') == 'in_maintenance' ? 'selected' : ''; ?>>In Maintenance</option><option value="retired" <?php echo ($vehicle_to_edit['status'] ?? '') == 'retired' ? 'selected' : ''; ?>>Retired</option></select></div>
                                    <div class="d-grid gap-2"><button type="submit" class="btn btn-primary"><?php echo $vehicle_to_edit ? 'Update Vehicle' : 'Add Vehicle'; ?></button><?php if ($vehicle_to_edit): ?><a href="manage_vehicles.php" class="btn btn-secondary">Cancel Edit</a><?php endif; ?></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Fuel Logs Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'fuel') ? 'show active' : ''; ?>" id="fuel-pane" role="tabpanel">
                <div class="row">
                    <div class="col-xl-8 mb-4 mb-xl-0">
                        <div class="card h-100">
                            <div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Fuel Log History</h5><input type="text" id="fuelLogSearch" class="form-control form-control-sm w-50" placeholder="Filter logs..."></div>
                            <div class="card-body p-0"><div class="table-container">
                                <table class="table table-hover mb-0" id="fuelLogsTable">
                                    <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Date</th><th>Vehicle</th><th>Odometer</th><th>Fuel (L)</th><th>Total Cost</th><th>Actions</th></tr></thead>
                                    <tbody><?php foreach ($fuel_logs as $log): ?><tr><td><?php echo date("M d, Y", strtotime($log['log_date'])); ?></td><td><?php echo htmlspecialchars($log['license_plate']); ?></td><td><?php echo htmlspecialchars($log['odometer_reading']); ?></td><td><?php echo htmlspecialchars($log['fuel_amount_liters']); ?></td><td>Ksh <?php echo number_format($log['total_cost'], 2); ?></td><td><a href="?tab=fuel&action=delete_fuel_log&id=<?php echo $log['fuel_log_id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure? This will also delete the associated expense transaction.');"><i class="fa fa-trash"></i></a></td></tr><?php endforeach; ?></tbody>
                                </table>
                            </div></div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="card">
                            <div class="card-header"><h5 class="mb-0">Add Fuel Log</h5></div>
                            <div class="card-body">
                                <form action="manage_vehicles.php?tab=fuel" method="POST" id="fuelLogForm">
                                    <input type="hidden" name="action" value="add_fuel_log">
                                    <div class="mb-3"><label for="fuel_vehicle_id" class="form-label">Vehicle*</label><select class="form-select" id="fuel_vehicle_id" name="vehicle_id" required><option value="" disabled selected>Select Vehicle</option><?php foreach ($vehicles as $vehicle): ?><option value="<?php echo $vehicle['vehicle_id']; ?>"><?php echo htmlspecialchars($vehicle['license_plate']) . ' (' . htmlspecialchars($vehicle['make']) . ' ' . htmlspecialchars($vehicle['model']) . ')'; ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label for="log_date" class="form-label">Date*</label><input type="date" class="form-control" id="log_date" name="log_date" required></div>
                                    <div class="mb-3"><label for="fuel_odometer_reading" class="form-label">Odometer Reading*</label><input type="number" step="0.01" class="form-control" id="fuel_odometer_reading" name="odometer_reading" required></div>
                                    <div class="row"><div class="col-md-6 mb-3"><label for="fuel_amount_liters" class="form-label">Fuel (Liters)*</label><input type="number" step="0.01" class="form-control" id="fuel_amount_liters" name="fuel_amount_liters" required></div><div class="col-md-6 mb-3"><label for="cost_per_liter" class="form-label">Cost/Liter*</label><input type="number" step="0.01" class="form-control" id="cost_per_liter" name="cost_per_liter" required></div></div>
                                    <div class="mb-3"><label for="total_cost" class="form-label">Total Cost</label><input type="text" class="form-control" id="total_cost" name="total_cost" readonly></div>
                                    <div class="mb-3"><label for="debit_account_id_fuel" class="form-label">Payment From (Debit)*</label><select class="form-select" id="debit_account_id_fuel" name="debit_account_id" required><option value="" disabled selected>Select Account</option><?php foreach ($asset_accounts as $account): ?><option value="<?php echo $account['account_id']; ?>"><?php echo htmlspecialchars($account['account_name']); ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label for="location" class="form-label">Location</label><input type="text" class="form-control" id="location" name="location"></div>
                                    <div class="d-grid"><button type="submit" class="btn btn-primary">Add Log</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Maintenance Logs Tab -->
            <div class="tab-pane fade <?php echo ($active_tab == 'maintenance') ? 'show active' : ''; ?>" id="maintenance-pane" role="tabpanel">
                <div class="row">
                    <div class="col-xl-8 mb-4 mb-xl-0">
                        <div class="card h-100">
                            <div class="card-header d-flex justify-content-between align-items-center"><h5 class="mb-0">Maintenance Log History</h5><input type="text" id="maintenanceLogSearch" class="form-control form-control-sm w-50" placeholder="Filter logs..."></div>
                            <div class="card-body p-0"><div class="table-container">
                                <table class="table table-hover mb-0" id="maintenanceLogsTable">
                                    <thead class="table-light" style="position: sticky; top: 0;"><tr><th>Date</th><th>Vehicle</th><th>Service Type</th><th>Cost</th><th>Actions</th></tr></thead>
                                    <tbody><?php foreach ($maintenance_logs as $log): ?><tr><td><?php echo date("M d, Y", strtotime($log['maintenance_date'])); ?></td><td><?php echo htmlspecialchars($log['license_plate']); ?></td><td><?php echo htmlspecialchars($log['service_type']); ?></td><td>Ksh <?php echo number_format($log['cost'], 2); ?></td><td><a href="?tab=maintenance&action=delete_maint_log&id=<?php echo $log['maintenance_id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure? This will also delete the associated expense transaction.');"><i class="fa fa-trash"></i></a></td></tr><?php endforeach; ?></tbody>
                                </table>
                            </div></div>
                        </div>
                    </div>
                    <div class="col-xl-4">
                        <div class="card">
                            <div class="card-header"><h5 class="mb-0">Add Maintenance Log</h5></div>
                            <div class="card-body">
                                <form action="manage_vehicles.php?tab=maintenance" method="POST">
                                    <input type="hidden" name="action" value="add_maintenance_log">
                                    <div class="mb-3"><label for="maint_vehicle_id" class="form-label">Vehicle*</label><select class="form-select" id="maint_vehicle_id" name="vehicle_id" required><option value="" disabled selected>Select Vehicle</option><?php foreach ($vehicles as $vehicle): ?><option value="<?php echo $vehicle['vehicle_id']; ?>"><?php echo htmlspecialchars($vehicle['license_plate']) . ' (' . htmlspecialchars($vehicle['make']) . ' ' . htmlspecialchars($vehicle['model']) . ')'; ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label for="maintenance_date" class="form-label">Date*</label><input type="date" class="form-control" id="maintenance_date" name="maintenance_date" required></div>
                                    <div class="mb-3"><label for="maint_odometer_reading" class="form-label">Odometer Reading*</label><input type="number" step="0.01" class="form-control" id="maint_odometer_reading" name="odometer_reading" required></div>
                                    <div class="mb-3"><label for="service_type" class="form-label">Service Type*</label><input type="text" class="form-control" id="service_type" name="service_type" required></div>
                                    <div class="mb-3"><label for="cost" class="form-label">Cost*</label><input type="number" step="0.01" class="form-control" id="cost" name="cost" required></div>
                                    <div class="mb-3"><label for="debit_account_id_maint" class="form-label">Payment From (Debit)*</label><select class="form-select" id="debit_account_id_maint" name="debit_account_id" required><option value="" disabled selected>Select Account</option><?php foreach ($asset_accounts as $account): ?><option value="<?php echo $account['account_id']; ?>"><?php echo htmlspecialchars($account['account_name']); ?></option><?php endforeach; ?></select></div>
                                    <div class="mb-3"><label for="performed_by" class="form-label">Performed By</label><input type="text" class="form-control" id="performed_by" name="performed_by"></div>
                                    <div class="d-grid"><button type="submit" class="btn btn-primary">Add Log</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-calculate Total Cost
    const fuelAmountInput = document.getElementById('fuel_amount_liters');
    const costPerLiterInput = document.getElementById('cost_per_liter');
    const totalCostInput = document.getElementById('total_cost');
    function calculateTotal() {
        const amount = parseFloat(fuelAmountInput.value) || 0;
        const cost = parseFloat(costPerLiterInput.value) || 0;
        totalCostInput.value = (amount * cost).toFixed(2);
    }
    if(fuelAmountInput) fuelAmountInput.addEventListener('input', calculateTotal);
    if(costPerLiterInput) costPerLiterInput.addEventListener('input', calculateTotal);

    // Live Filtering
    document.getElementById('vehicleSearch').addEventListener('keyup', e => {
        const searchTerm = e.target.value.toLowerCase();
        document.querySelectorAll('#vehiclesTable tbody tr').forEach(row => { row.style.display = row.textContent.toLowerCase().includes(searchTerm) ? '' : 'none'; });
    });
});
</script>
