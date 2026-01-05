<?php
require_once 'tech_template.php';
$pdo = t_sims_start_session_and_connect_db();

$page_title = "Technician Dashboard";
$technician_id = $_SESSION['user_id'];
$message = '';

// --- Data Fetching & Time Logic---
$assigned_tickets_count = 0;
$completed_today_count = 0;
$upcoming_tickets = [];
$pending_tickets = [];
$inprogress_tickets = [];
$has_approved_overtime = false;

// --- Time-based logic for Clock-In Button ---
$now = new DateTime();
$startTime = new DateTime('today 08:00');
$endTime = new DateTime('today 09:30');
$dayOfWeek = $now->format('N');
$isWorkday = ($dayOfWeek >= 1 && $dayOfWeek <= 6);
$isClockInWindow = ($now >= $startTime && $now <= $endTime);
$canClockInForNormalShift = ($isClockInWindow && $isWorkday);

$clockInMessage = '';
if (!$isWorkday) {
    $clockInMessage = 'Normal shift clock-in is only available on workdays (Mon-Sat).';
} elseif ($now < $startTime) {
    $clockInMessage = 'Normal shift clock-in opens at 8:00 AM.';
} elseif ($now > $endTime) {
    $clockInMessage = 'Normal clock-in window has closed. Please contact your manager to report your late arrival.';
}

// --- Fetch Current Attendance & Work Status ---
$attendance_status = 'clocked_out';
$current_attendance_id = null;
$active_work_log = null; 

try {
    // Check for an open attendance record
    $stmt_att = $pdo->prepare("SELECT attendance_id FROM attendance WHERE user_id = ? AND clock_out_time IS NULL");
    $stmt_att->execute([$technician_id]);
    $current_attendance = $stmt_att->fetch(PDO::FETCH_ASSOC);

    if ($current_attendance) {
        $current_attendance_id = $current_attendance['attendance_id'];
        $stmt_work = $pdo->prepare("SELECT log_id, ticket_id FROM work_logs WHERE attendance_id = ? AND end_time IS NULL");
        $stmt_work->execute([$current_attendance_id]);
        $active_work_log = $stmt_work->fetch(PDO::FETCH_ASSOC);
        $attendance_status = $active_work_log ? 'working' : 'idle';
    } else {
        // Check for an UNUSED approved overtime request for today
        $stmt_ot_check = $pdo->prepare("SELECT request_id FROM overtime_requests WHERE user_id = ? AND request_date = CURDATE() AND status = 'approved' AND attendance_id IS NULL");
        $stmt_ot_check->execute([$technician_id]);
        if ($stmt_ot_check->fetch()) {
            $has_approved_overtime = true;
        }
    }
    
    // Queries for tickets
    $stmt_assigned = $pdo->prepare("
        SELECT COUNT(DISTINCT jt.ticket_id) 
        FROM job_tickets jt 
        LEFT JOIN ticket_technicians tt ON jt.ticket_id = tt.ticket_id 
        WHERE (jt.assigned_to_user_id = ? OR tt.user_id = ?) 
        AND jt.status IN ('assigned', 'in progress', 'pending')
    ");
    $stmt_assigned->execute([$technician_id, $technician_id]);
    $assigned_tickets_count = $stmt_assigned->fetchColumn();

    $stmt_completed = $pdo->prepare("SELECT COUNT(*) FROM job_tickets WHERE assigned_to_user_id = ? AND status = 'completed' AND DATE(updated_at) = CURDATE()");
    $stmt_completed->execute([$technician_id]);
    $completed_today_count = $stmt_completed->fetchColumn();

    $stmt_upcoming = $pdo->prepare("
        SELECT jt.ticket_id, c.name as client_name, c.address, c.phone, jt.job_type, jt.scheduled_date, jt.status 
        FROM job_tickets jt 
        JOIN clients c ON jt.client_id = c.client_id 
        LEFT JOIN ticket_technicians tt ON jt.ticket_id = tt.ticket_id 
        WHERE (jt.assigned_to_user_id = ? OR tt.user_id = ?) 
        AND jt.status IN ('assigned', 'in progress', 'pending') 
        GROUP BY jt.ticket_id
        ORDER BY jt.scheduled_date ASC 
    ");
    $stmt_upcoming->execute([$technician_id, $technician_id]);
    $upcoming_tickets = $stmt_upcoming->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt_pending = $pdo->prepare("
        SELECT jt.ticket_id, c.name as client_name
        FROM job_tickets jt 
        JOIN clients c ON jt.client_id = c.client_id 
        LEFT JOIN ticket_technicians tt ON jt.ticket_id = tt.ticket_id 
        WHERE (jt.assigned_to_user_id = ? OR tt.user_id = ?) 
        AND jt.status = 'pending' 
        GROUP BY jt.ticket_id
        ORDER BY jt.scheduled_date ASC
    ");
    $stmt_pending->execute([$technician_id, $technician_id]);
    $pending_tickets = $stmt_pending->fetchAll(PDO::FETCH_ASSOC);

    $stmt_inprogress = $pdo->prepare("
        SELECT jt.ticket_id, c.name as client_name
        FROM job_tickets jt 
        JOIN clients c ON jt.client_id = c.client_id 
        LEFT JOIN ticket_technicians tt ON jt.ticket_id = tt.ticket_id 
        WHERE (jt.assigned_to_user_id = ? OR tt.user_id = ?) 
        AND jt.status = 'in progress' 
        GROUP BY jt.ticket_id
        ORDER BY jt.scheduled_date ASC
    ");
    $stmt_inprogress->execute([$technician_id, $technician_id]);
    $inprogress_tickets = $stmt_inprogress->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
}

t_sims_display_page_header($page_title);
?>
<style>
    .kpi-card { text-align: center; border-left-width: 5px; }
    .kpi-card .kpi-value { font-size: 2.5rem; font-weight: 700; }
    .kpi-card .kpi-label { font-weight: 500; text-transform: uppercase; }
    .badge-status { font-size: 0.8em; }
    .status-card .status-icon { font-size: 3rem; }
    .status-card .status-text { font-size: 1.2rem; font-weight: 600; }
    .btn-work { min-width: 120px; }
    .ticket-list-card .list-group-item { display: flex; justify-content: space-between; align-items: center; }
    .badge-pending { background-color: #f6c23e !important; color: #5a5c69 !important; }
    .badge-assigned { background-color: #36b9cc !important; }
    .badge-in-progress { background-color: #4e73df !important; }
</style>
<?php
t_sims_display_sidebar('Dashboard');
t_sims_display_main_content_start($page_title);
?>

<!-- Attendance & Work Status Card -->
<div class="row">
    <div class="col-12 mb-4">
        <div class="card status-card shadow-sm">
            <div class="card-body text-center p-4">
                <div id="status-display">
                    <?php if ($attendance_status == 'clocked_out'): ?>
                        <i class="fas fa-bed text-muted status-icon mb-2"></i>
                        <p class="status-text text-muted mb-3">You are currently Clocked Out.</p>
                        
                        <button id="clock-btn" class="btn btn-lg btn-success" data-action="clock_in" <?php echo !$canClockInForNormalShift ? 'disabled' : ''; ?>>
                            <i class="fas fa-play-circle me-2"></i>Clock In (Normal Shift)
                        </button>
                        
                        <?php if ($has_approved_overtime): ?>
                            <button id="overtime-clock-in-btn" class="btn btn-lg btn-primary" data-action="clock_in" data-notes="APPROVED OVERTIME">
                                <i class="fas fa-check-circle me-2"></i>Clock In (Overtime)
                            </button>
                        <?php else: ?>
                            <button id="overtime-request-btn" class="btn btn-lg btn-warning text-dark" data-bs-toggle="modal" data-bs-target="#overtimeModal">
                                <i class="fas fa-history me-2"></i>Request Overtime
                            </button>
                        <?php endif; ?>

                        <?php if (!empty($clockInMessage)): ?>
                            <p class="text-muted small mt-2"><?php echo $clockInMessage; ?></p>
                        <?php endif; ?>

                    <?php elseif ($attendance_status == 'idle'): ?>
                        <i class="fas fa-coffee text-info status-icon mb-2"></i>
                        <p class="status-text text-info mb-3">You are Clocked In & Idle.</p>
                        <button id="clock-btn-out" class="btn btn-lg btn-danger" data-action="clock_out" data-attendance-id="<?php echo $current_attendance_id; ?>">
                            <i class="fas fa-stop-circle me-2"></i>Clock Out to End Day
                        </button>
                    <?php else: // 'working' ?>
                        <i class="fas fa-cogs text-primary status-icon fa-spin mb-2"></i>
                        <p class="status-text text-primary mb-3">Working on Ticket #<?php echo $active_work_log['ticket_id']; ?></p>
                        <button id="clock-btn-out" class="btn btn-lg btn-danger" disabled title="Stop your active work log before clocking out">
                            <i class="fas fa-stop-circle me-2"></i>Clock Out to End Day
                        </button>
                    <?php endif; ?>
                </div>
                <div id="status-message" class="mt-2"></div>
            </div>
        </div>
    </div>
</div>

<!-- KPI Cards -->
<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card kpi-card border-left-primary h-100">
            <div class="card-body">
                <div class="kpi-value text-primary"><?php echo $assigned_tickets_count; ?></div>
                <div class="kpi-label">Your Open Tickets</div>
            </div>
        </div>
    </div>
    <div class="col-md-6 mb-4">
        <div class="card kpi-card border-left-success h-100">
            <div class="card-body">
                <div class="kpi-value text-success"><?php echo $completed_today_count; ?></div>
                <div class="kpi-label">Jobs Completed Today</div>
            </div>
        </div>
    </div>
</div>

<!-- Main Open Tickets Table -->
<div class="container-fluid px-0 mb-4">
    <div class="card">
        <div class="card-header"><h5 class="mb-0">Your Assigned Open Tickets</h5></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0" id="tickets-table">
                    <thead class="table-light">
                        <tr>
                            <th>Scheduled Date</th>
                            <th>Client</th>
                            <th>Job Type</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($upcoming_tickets)): ?>
                            <tr><td colspan="5" class="text-center p-4">You have no open jobs assigned to you.</td></tr>
                        <?php else: ?>
                            <?php foreach ($upcoming_tickets as $ticket): ?>
                            <tr>
                                <td><?php echo date("M d, Y", strtotime($ticket['scheduled_date'])); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($ticket['client_name']); ?><br>
                                    <small class="text-muted"><?php echo htmlspecialchars($ticket['phone']); ?></small>
                                </td>
                                <td><?php echo ucfirst(htmlspecialchars($ticket['job_type'])); ?></td>
                                <td><span class="badge rounded-pill badge-status badge-<?php echo str_replace(' ', '-', $ticket['status']); ?>"><?php echo ucfirst(htmlspecialchars($ticket['status'])); ?></span></td>
                                <td>
                                    <a href="view_job_ticket.php?id=<?php echo $ticket['ticket_id']; ?>" class="btn btn-sm btn-secondary mb-1">View</a>
                                    <?php if ($attendance_status == 'working' && $active_work_log['ticket_id'] == $ticket['ticket_id']): ?>
                                        <button class="btn btn-sm btn-danger btn-work" data-action="stop_work" data-log-id="<?php echo $active_work_log['log_id']; ?>">
                                            <i class="fas fa-stop me-1"></i>Stop Work
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-primary btn-work" data-action="start_work" data-ticket-id="<?php echo $ticket['ticket_id']; ?>" <?php echo ($attendance_status == 'clocked_out' || $attendance_status == 'working') ? 'disabled' : ''; ?>>
                                            <i class="fas fa-play me-1"></i>Start Work
                                        </button>
                                    <?php endif; ?>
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

<!-- Overtime Justification Modal -->
<div class="modal fade" id="overtimeModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Request Overtime</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p>Your request will be sent to HR for approval. You will be able to clock in once it's approved.</p>
        <form id="overtimeRequestForm">
            <div class="mb-3">
                <label for="overtime_ticket_id" class="form-label">Ticket Requiring Overtime*</label>
                <select class="form-select" id="overtime_ticket_id" name="ticket_id" required>
                    <option value="" disabled selected>-- Select a ticket --</option>
                    <?php foreach($upcoming_tickets as $ticket): ?>
                        <option value="<?php echo $ticket['ticket_id']; ?>">
                            #<?php echo $ticket['ticket_id']; ?> - <?php echo htmlspecialchars($ticket['client_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="submitOvertimeRequestBtn" disabled>Submit Request</button>
      </div>
    </div>
  </div>
</div>

<?php t_sims_display_page_footer(); ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const statusMessage = document.getElementById('status-message');
    const ticketsTable = document.getElementById('tickets-table');

    // --- Geolocation function ---
    function acquireLocation(btn) {
        // This entire function is commented out to suspend the feature.
        /*
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('Geolocation is not supported by your browser.'));
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Getting Location...';
            statusMessage.innerHTML = '<div class="alert alert-info">Please allow location access to proceed.</div>';

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    statusMessage.innerHTML = ''; // Clear status message
                    resolve(position.coords);
                },
                (error) => {
                    let errorMessage = 'An unknown error occurred.';
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            errorMessage = "Location access was denied. You cannot clock in without it.";
                            break;
                        case error.POSITION_UNAVAILABLE:
                            errorMessage = "Location information is unavailable.";
                            break;
                        case error.TIMEOUT:
                            errorMessage = "The request to get user location timed out.";
                            break;
                    }
                    reject(new Error(errorMessage));
                }
            );
        });
        */
       // To re-enable, uncomment the block above and comment out the line below.
       return Promise.resolve(null); // Immediately resolve without getting location.
    }


    // --- All Clock In/Out and Work Buttons ---
    document.body.addEventListener('click', async function(e) {
        const btn = e.target.closest('#clock-btn, #overtime-clock-in-btn, #clock-btn-out');
        if (btn) {
            const action = btn.dataset.action;
            const notes = btn.dataset.notes || null;
            const attendanceId = btn.dataset.attendanceId || null;
            
            const formData = new FormData();
            formData.append('action', action);
            if (notes) formData.append('notes', notes);
            if (attendanceId) formData.append('attendance_id', attendanceId);

            try {
                // If clocking in, attempt to get location first (currently suspended)
                if (action === 'clock_in') {
                    // Geofence feature suspended by commenting out the location acquisition
                    /*
                    const coords = await acquireLocation(btn);
                    formData.append('latitude', coords.latitude);
                    formData.append('longitude', coords.longitude);
                    */
                }

                const response = await fetch('attendance_handler.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (!response.ok) { throw new Error(result.message); }
                window.location.reload();
            } catch (error) {
                statusMessage.innerHTML = `<div class="alert alert-danger">${error.message}</div>`;
                // Re-enable the button on failure
                btn.disabled = false;
                if (action === 'clock_in') {
                     btn.innerHTML = '<i class="fas fa-play-circle me-2"></i>Clock In (Normal Shift)';
                }
            }
        }
    });

    // --- Overtime Request Submission ---
    const submitOvertimeRequestBtn = document.getElementById('submitOvertimeRequestBtn');
    const overtimeTicketSelect = document.getElementById('overtime_ticket_id');

    if(overtimeTicketSelect) {
        overtimeTicketSelect.addEventListener('change', function() {
            submitOvertimeRequestBtn.disabled = !this.value;
        });
    }

    if(submitOvertimeRequestBtn) {
        submitOvertimeRequestBtn.addEventListener('click', async function() {
            const ticketId = overtimeTicketSelect.value;
            const selectedText = overtimeTicketSelect.options[overtimeTicketSelect.selectedIndex].text;
            const reason = `Overtime for ticket: ${selectedText}`;

            const formData = new FormData();
            formData.append('action', 'request_overtime');
            formData.append('reason', reason);
            formData.append('ticket_id', ticketId);

            try {
                const response = await fetch('attendance_handler.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (!response.ok) { throw new Error(result.message); }
                
                const modalInstance = bootstrap.Modal.getInstance(document.getElementById('overtimeModal'));
                modalInstance.hide();
                statusMessage.innerHTML = `<div class="alert alert-success">Your overtime request has been submitted for approval.</div>`;
                document.getElementById('overtime-request-btn').disabled = true;

            } catch (error) {
                const modalBody = document.getElementById('overtimeModal').querySelector('.modal-body');
                const existingAlert = modalBody.querySelector('.alert');
                if(existingAlert) existingAlert.remove();
                modalBody.insertAdjacentHTML('afterbegin', `<div class="alert alert-danger">${error.message}</div>`);
            }
        });
    }

    // --- Work Log Start/Stop Handler ---
    if(ticketsTable) {
        ticketsTable.addEventListener('click', async function(e) {
            if (e.target && (e.target.matches('.btn-work') || e.target.closest('.btn-work'))) {
                const workBtn = e.target.closest('.btn-work');
                const action = workBtn.dataset.action;
                const ticketId = workBtn.dataset.ticketId;
                const logId = workBtn.dataset.logId;
                const attendanceId = document.querySelector('[data-attendance-id]')?.dataset.attendanceId;

                const formData = new FormData();
                formData.append('action', action);
                if (ticketId) formData.append('ticket_id', ticketId);
                if (logId) formData.append('log_id', logId);
                if (attendanceId) formData.append('attendance_id', attendanceId);

                try {
                    const response = await fetch('attendance_handler.php', { method: 'POST', body: formData });
                    const result = await response.json();
                    if (!response.ok) { throw new Error(result.message); }
                    window.location.reload();
                } catch (error) {
                    statusMessage.innerHTML = `<div class="alert alert-danger">${error.message}</div>`;
                }
            }
        });
    }
});
</script>
