<?php
// =============================================================================
// A-SIMS: HR Command Center
// =============================================================================
// This strategic dashboard provides a visual, at-a-glance overview of
// key HR metrics, workforce status, and actionable tasks. It replaces the
// previous tabbed view with a modern, widget-based interface.
// =============================================================================

require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "HR Command Center";
$today_str = date('Y-m-d');
$current_month_start = date('Y-m-01');
$current_month_end = date('Y-m-t');

// --- Date Filtering for Reports ---
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// --- Week selection for the timesheet ---
$selected_week = $_GET['week'] ?? date('Y-\WW'); 
list($year, $week_num) = sscanf($selected_week, '%d-W%d');
$week_start_date = new DateTime();
$week_start_date->setISODate($year, $week_num);
$week_start_str = $week_start_date->format('Y-m-d');
$week_end_str = date('Y-m-d', strtotime($week_start_str . ' +6 days'));


// --- Initialize Data Arrays ---
$pending_overtime_requests = [];
$payroll_report_data = [];
$live_roster_data = [];
$weekly_timesheet_data = [];
$daily_productivity_data = [];
$team_status_data = ['working' => 0, 'idle' => 0, 'clocked_out' => 0];
$technician_workflows = []; // For the new timeline chart

try {
    // =========================================================================
    // KPI & CHART QUERIES
    // =========================================================================
    $stmt_headcount = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active' AND role = 'technician'");
    $kpi_total_headcount = $stmt_headcount->fetchColumn();

    $stmt_pending_ot = $pdo->prepare("
        SELECT o.request_id, u.username, o.request_date, o.reason, t.ticket_id
        FROM overtime_requests o
        JOIN users u ON o.user_id = u.user_id
        LEFT JOIN job_tickets t ON o.ticket_id = t.ticket_id
        WHERE o.status = 'pending' ORDER BY o.created_at ASC
    ");
    $stmt_pending_ot->execute();
    $pending_overtime_requests = $stmt_pending_ot->fetchAll(PDO::FETCH_ASSOC);
    $kpi_pending_approvals = count($pending_overtime_requests);

    $stmt_monthly_ot = $pdo->prepare("
        SELECT SUM(GREATEST(0, a.total_hours - 8)) 
        FROM attendance a
        WHERE a.clock_in_time BETWEEN :start_date AND :end_date AND a.overtime_status = 'approved'
    ");
    $stmt_monthly_ot->execute([':start_date' => $current_month_start, ':end_date' => $current_month_end . ' 23:59:59']);
    $kpi_monthly_overtime = $stmt_monthly_ot->fetchColumn() ?? 0;

    $stmt_on_duty = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM attendance WHERE DATE(clock_in_time) = :today");
    $stmt_on_duty->execute([':today' => $today_str]);
    $kpi_on_duty_today = $stmt_on_duty->fetchColumn();
    $kpi_attendance_rate = ($kpi_total_headcount > 0) ? ($kpi_on_duty_today / $kpi_total_headcount) * 100 : 0;

    $stmt_team_status = $pdo->prepare("
        SELECT 
            (SELECT COUNT(*) FROM work_logs wl JOIN attendance a ON wl.attendance_id = a.attendance_id WHERE a.user_id = u.user_id AND wl.end_time IS NULL AND DATE(a.clock_in_time) = :today) > 0 AS is_working,
            (SELECT COUNT(*) FROM attendance a WHERE a.user_id = u.user_id AND a.clock_out_time IS NULL AND DATE(a.clock_in_time) = :today) > 0 AS is_on_duty
        FROM users u WHERE u.status = 'active' AND u.role = 'technician'
    ");
    $stmt_team_status->execute([':today' => $today_str]);
    $all_technicians = $stmt_team_status->fetchAll(PDO::FETCH_ASSOC);

    $team_status_data['clocked_out'] = count($all_technicians);
    foreach ($all_technicians as $tech) {
        if ($tech['is_on_duty']) {
            $team_status_data['clocked_out']--;
            if ($tech['is_working']) { $team_status_data['working']++; } else { $team_status_data['idle']++; }
        }
    }

    // =========================================================================
    // LIVE TEAM ROSTER QUERY
    // =========================================================================
    $stmt_roster = $pdo->prepare("
        SELECT
            u.user_id, u.username, a.clock_in_time, a.clock_out_time,
            (SELECT wl.ticket_id FROM work_logs wl WHERE wl.attendance_id = a.attendance_id AND wl.end_time IS NULL LIMIT 1) as active_ticket_id
        FROM users u
        LEFT JOIN (
            SELECT * FROM attendance WHERE attendance_id IN (
                SELECT MAX(attendance_id) FROM attendance WHERE DATE(clock_in_time) = :today GROUP BY user_id
            )
        ) a ON u.user_id = a.user_id
        WHERE u.role = 'technician' AND u.status = 'active'
        ORDER BY a.clock_in_time IS NULL ASC, a.clock_out_time IS NOT NULL ASC, a.clock_in_time DESC
    ");
    $stmt_roster->execute([':today' => $today_str]);
    $live_roster_data = $stmt_roster->fetchAll(PDO::FETCH_ASSOC);

    // =========================================================================
    // WEEKLY TIMESHEET QUERY & DATA PROCESSING
    // =========================================================================
    $stmt_weekly_register = $pdo->prepare("
        SELECT
            u.username,
            DATE(a.clock_in_time) as work_date,
            SUM(TIMESTAMPDIFF(SECOND, a.clock_in_time, COALESCE(a.clock_out_time, NOW())) / 3600) AS total_hours
        FROM attendance a
        JOIN users u ON a.user_id = u.user_id
        WHERE DATE(a.clock_in_time) BETWEEN :week_start AND :week_end
        GROUP BY u.username, work_date
    ");
    $stmt_weekly_register->execute([':week_start' => $week_start_str, ':week_end' => $week_end_str]);
    $raw_weekly_data = $stmt_weekly_register->fetchAll(PDO::FETCH_ASSOC);

    $processed_data = [];
    foreach ($raw_weekly_data as $record) {
        $username = $record['username'];
        if (!isset($processed_data[$username])) {
            $processed_data[$username] = ['days' => array_fill(0, 7, null), 'total_reg' => 0, 'total_ot' => 0, 'total_week' => 0];
        }
        $day_index = date('N', strtotime($record['work_date'])) - 1;
        $total_hours = $record['total_hours'];
        $reg_hours = min($total_hours, 8);
        $ot_hours = max(0, $total_hours - 8);
        $processed_data[$username]['days'][$day_index] = ['reg' => $reg_hours, 'ot' => $ot_hours, 'total' => $total_hours];
        $processed_data[$username]['total_reg'] += $reg_hours;
        $processed_data[$username]['total_ot'] += $ot_hours;
        $processed_data[$username]['total_week'] += $total_hours;
    }
    $weekly_timesheet_data = $processed_data;

    // =========================================================================
    // NEW: DAILY PRODUCTIVITY QUERY
    // =========================================================================
    $stmt_productivity = $pdo->prepare("
        SELECT
            u.username,
            SUM(TIMESTAMPDIFF(SECOND, a.clock_in_time, COALESCE(a.clock_out_time, NOW())) / 3600) AS total_clocked_hours,
            (
                SELECT SUM(TIMESTAMPDIFF(SECOND, wl.start_time, COALESCE(wl.end_time, NOW()))) / 3600
                FROM work_logs wl
                JOIN attendance att ON wl.attendance_id = att.attendance_id
                WHERE att.user_id = u.user_id AND DATE(att.clock_in_time) = :today
            ) AS total_productive_hours
        FROM users u
        JOIN attendance a ON u.user_id = a.user_id
        WHERE u.role = 'technician' AND u.status = 'active' AND DATE(a.clock_in_time) = :today
        GROUP BY u.user_id, u.username
        ORDER BY u.username
    ");
    $stmt_productivity->execute([':today' => $today_str]);
    $daily_productivity_data = $stmt_productivity->fetchAll(PDO::FETCH_ASSOC);
    
    // =========================================================================
    // NEW: TECHNICIAN WORKFLOW TIMELINE QUERY
    // =========================================================================
    $workflow_date = $_GET['workflow_date'] ?? date('Y-m-d'); // Allow date selection via GET parameter

    $stmt_workflow = $pdo->prepare("
        SELECT
            u.user_id, u.username,
            a.attendance_id, a.clock_in_time, a.clock_out_time,
            wl.ticket_id, wl.start_time, wl.end_time
        FROM users u
        JOIN attendance a ON u.user_id = a.user_id
        LEFT JOIN work_logs wl ON a.attendance_id = wl.attendance_id
        WHERE u.role = 'technician' AND u.status = 'active' AND DATE(a.clock_in_time) = :workflow_date
        ORDER BY u.username, a.clock_in_time, wl.start_time
    ");
    $stmt_workflow->execute([':workflow_date' => $workflow_date]);
    $raw_workflow_data = $stmt_workflow->fetchAll(PDO::FETCH_ASSOC);

    // Process the raw data into a structured array suitable for the chart
    foreach ($raw_workflow_data as $row) {
        $username = $row['username'];
        // Initialize technician array if it's the first time we see them
        if (!isset($technician_workflows[$username])) {
            $technician_workflows[$username] = [
                'clock_in' => $row['clock_in_time'],
                'clock_out' => $row['clock_out_time'],
                'work_logs' => []
            ];
        }
        // Add work logs if they exist for this attendance record
        if ($row['ticket_id']) {
            $technician_workflows[$username]['work_logs'][] = [
                'ticket_id' => $row['ticket_id'],
                'start' => $row['start_time'],
                'end' => $row['end_time']
            ];
        }
    }


    // =========================================================================
    // PAYROLL REPORT QUERY (PRESERVED)
    // =========================================================================
    if (isset($_GET['start_date']) && isset($_GET['end_date'])) {
        $stmt_payroll = $pdo->prepare("
            SELECT u.user_id, u.username, SUM(a.total_hours) AS total_clocked_hours,
                   (SELECT SUM(TIMESTAMPDIFF(SECOND, wl.start_time, COALESCE(wl.end_time, wl.start_time))) / 3600 FROM work_logs wl JOIN attendance att ON wl.attendance_id = att.attendance_id WHERE att.user_id = u.user_id AND DATE(att.clock_in_time) BETWEEN :start_date AND :end_date) AS total_productive_hours,
                   SUM(LEAST(a.total_hours, 8)) AS total_regular_hours,
                   SUM(GREATEST(0, a.total_hours - 8)) AS total_overtime_hours
            FROM users u JOIN attendance a ON u.user_id = a.user_id
            WHERE u.role = 'technician' AND DATE(a.clock_in_time) BETWEEN :start_date AND :end_date
            GROUP BY u.user_id, u.username ORDER BY u.username ASC
        ");
        $stmt_payroll->execute([':start_date' => $start_date, ':end_date' => $end_date]);
        $payroll_report_data = $stmt_payroll->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $message = "Database Error: " . $e->getMessage();
    $message_type = 'danger';
}

a_sims_display_page_header($page_title);
?>
<!-- Include Chart.js and NEW ApexCharts from a CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<style>
    .kpi-card { border-left: 5px solid; transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out; }
    .kpi-card:hover { transform: translateY(-5px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,.15)!important; }
    .kpi-icon { font-size: 2.5rem; color: rgba(0,0,0,0.15); }
    .chart-container { position: relative; height: 300px; width: 100%; }
    .task-list .list-group-item { border-left: 5px solid #6c757d; }
    .task-list .list-group-item.task-overtime { border-color: #fd7e14; }
    .report-table th, .roster-table th, .attendance-table th, .productivity-table th { font-weight: 600; white-space: nowrap; }
    .attendance-table td { text-align: center; }
    .attendance-table td:first-child { text-align: left; }
    .productivity-bar-container { width: 100%; min-width: 100px; background-color: #e9ecef; border-radius: .375rem; }
    .productivity-bar { height: 1.25rem; line-height: 1.25rem; text-align: center; color: white; font-size: 0.8em; font-weight: bold; border-radius: .375rem; }
</style>

<?php
a_sims_display_sidebar('HR Command Center');
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

<!-- KPI Row -->
<div class="row mb-4">
    <div class="col-xl col-md-6 mb-4"><div class="card shadow-sm h-100 py-2 kpi-card border-primary"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Technician Headcount</div><div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo $kpi_total_headcount; ?></div></div><div class="col-auto kpi-icon"><i class="fas fa-users"></i></div></div></div></div></div>
    <div class="col-xl col-md-6 mb-4"><div class="card shadow-sm h-100 py-2 kpi-card border-success"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-success text-uppercase mb-1">Today's Attendance</div><div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo round($kpi_attendance_rate, 1); ?>%</div></div><div class="col-auto kpi-icon"><i class="fas fa-user-check"></i></div></div></div></div></div>
    <div class="col-xl col-md-6 mb-4"><div class="card shadow-sm h-100 py-2 kpi-card border-info"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-info text-uppercase mb-1">On Duty Now</div><div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo $kpi_on_duty_today; ?></div></div><div class="col-auto kpi-icon"><i class="fas fa-briefcase"></i></div></div></div></div></div>
    <div class="col-xl col-md-6 mb-4"><div class="card shadow-sm h-100 py-2 kpi-card border-warning"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Monthly Overtime (Hrs)</div><div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo number_format($kpi_monthly_overtime, 2); ?></div></div><div class="col-auto kpi-icon"><i class="fas fa-clock"></i></div></div></div></div></div>
    <div class="col-xl col-md-6 mb-4"><div class="card shadow-sm h-100 py-2 kpi-card border-danger"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Pending Approvals</div><div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo $kpi_pending_approvals; ?></div></div><div class="col-auto kpi-icon"><i class="fas fa-exclamation-triangle"></i></div></div></div></div></div>
</div>

<!-- Live Team Roster Table -->
<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-info">Live Team Roster (<?php echo date("F d, Y"); ?>)</h6></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover roster-table" width="100%" cellspacing="0">
                <thead><tr><th>Technician</th><th>Status</th><th>Clock In Time</th><th>Details</th></tr></thead>
                <tbody>
                    <?php
                    $startOfWorkDay = new DateTime(date('Y-m-d') . ' 08:30:00');
                    $endOfWorkDay = new DateTime(date('Y-m-d') . ' 17:00:00');
                    $now = new DateTime();
                    foreach ($live_roster_data as $tech):
                        $status_html = ''; $details = '-';
                        if (is_null($tech['clock_in_time'])) {
                            if ($now > $startOfWorkDay && $now < $endOfWorkDay) {
                                $status_html = '<span class="badge bg-danger">Absent</span>'; $details = 'No attendance record for today.';
                            } else {
                                $status_html = '<span class="badge bg-secondary">Clocked Out</span>'; $details = 'Shift has not started or has ended.';
                            }
                        } elseif (!is_null($tech['clock_out_time'])) {
                            $status_html = '<span class="badge bg-secondary">Clocked Out</span>'; $details = 'Clocked out at ' . date("g:i A", strtotime($tech['clock_out_time']));
                        } else {
                            $clock_in_dt = new DateTime($tech['clock_in_time']);
                            $is_late = $clock_in_dt > $startOfWorkDay;
                            if (!is_null($tech['active_ticket_id'])) {
                                $status_html = '<span class="badge bg-primary">Working</span>'; $details = 'On Ticket #' . htmlspecialchars($tech['active_ticket_id']);
                            } elseif ($now > $endOfWorkDay) {
                                $status_html = '<span class="badge bg-warning text-dark">Overtime</span>'; $details = 'Working past 5:00 PM';
                            } else {
                                $status_html = '<span class="badge bg-info">Idle</span>'; $details = 'Available for new tasks';
                            }
                            if ($is_late) { $status_html .= ' <span class="badge bg-danger ms-1">Late</span>'; }
                        }
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($tech['username']); ?></strong></td>
                        <td><?php echo $status_html; ?></td>
                        <td><?php echo $tech['clock_in_time'] ? date("g:i A", strtotime($tech['clock_in_time'])) : '-'; ?></td>
                        <td><?php echo $details; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- NEW: Technician Daily Workflow Timeline -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">Technician Daily Workflow</h6>
        <form method="GET" action="#workflow-timeline" class="d-inline-flex align-items-center" id="workflow-date-form">
            <label for="workflow_date_filter" class="me-2 mb-0">Select Date:</label>
            <input type="date" class="form-control form-control-sm" style="width: 160px;" id="workflow_date_filter" name="workflow_date" value="<?php echo htmlspecialchars($workflow_date); ?>" onchange="document.getElementById('workflow-date-form').submit()">
        </form>
    </div>
    <div class="card-body" id="workflow-timeline">
        <div id="technicianWorkflowChart"></div>
    </div>
</div>


<!-- Weekly Timesheet -->
<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">Weekly Timesheet</h6>
        <form method="GET" action="#weekly-timesheet" class="d-inline-flex align-items-center" id="week-form">
            <label for="week_filter" class="me-2 mb-0">Select Week:</label>
            <input type="week" class="form-control form-control-sm" style="width: 200px;" id="week_filter" name="week" value="<?php echo htmlspecialchars($selected_week); ?>" onchange="document.getElementById('week-form').submit()">
        </form>
    </div>
    <div class="card-body" id="weekly-timesheet">
        <div class="table-responsive">
            <table class="table table-bordered attendance-table" width="100%" cellspacing="0">
                <thead>
                    <tr>
                        <th rowspan="2" class="align-middle">Technician</th>
                        <?php for ($i = 0; $i < 7; $i++): ?><th class="text-center"><?php echo date('D', strtotime($week_start_str . " +$i day")); ?><br><small><?php echo date('M j', strtotime($week_start_str . " +$i day")); ?></small></th><?php endfor; ?>
                        <th colspan="3" class="text-center">Weekly Totals</th>
                    </tr>
                    <tr>
                        <?php for ($i = 0; $i < 7; $i++): ?><th class="text-center">Hrs</th><?php endfor; ?>
                        <th class="text-center">Regular</th><th class="text-center">Overtime</th><th class="text-center">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($weekly_timesheet_data)): ?>
                        <tr><td colspan="11" class="text-center text-muted">No attendance records for this week.</td></tr>
                    <?php else: ?>
                        <?php foreach ($weekly_timesheet_data as $username => $data): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($username); ?></strong></td>
                            <?php foreach ($data['days'] as $day): ?>
                                <?php if (is_null($day)): ?><td class="text-muted">-</td>
                                <?php else: ?><td data-bs-toggle="tooltip" title="Reg: <?php echo number_format($day['reg'], 2); ?> | OT: <?php echo number_format($day['ot'], 2); ?>"><?php echo number_format($day['total'], 2); ?></td><?php endif; ?>
                            <?php endforeach; ?>
                            <td><?php echo number_format($data['total_reg'], 2); ?></td>
                            <td class="text-danger font-weight-bold"><?php echo number_format($data['total_ot'], 2); ?></td>
                            <td class="font-weight-bold"><?php echo number_format($data['total_week'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<!-- Main Content Row -->
<div class="row">
    <div class="col-lg-6">
        <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-success">Live Team Status</h6></div><div class="card-body"><div class="chart-container"><canvas id="teamStatusChart"></canvas></div></div></div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-dark">My Tasks / Approvals</h6></div>
            <div class="card-body task-list" style="max-height: 350px; overflow-y: auto;">
                <?php if (empty($pending_overtime_requests)): ?>
                    <div class="text-center text-muted p-3"><i class="fas fa-check-circle fa-2x mb-2"></i><br>No pending tasks. Great job!</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($pending_overtime_requests as $request): ?>
                        <li class="list-group-item task-overtime">
                            <div class="d-flex w-100 justify-content-between"><h6 class="mb-1">Overtime: <?php echo htmlspecialchars($request['username']); ?></h6><small><?php echo date("M j", strtotime($request['request_date'])); ?></small></div>
                            <p class="mb-1 small">Reason: <?php echo htmlspecialchars($request['reason']); ?><?php if ($request['ticket_id']) echo " (Ticket: #" . htmlspecialchars($request['ticket_id']) . ")"; ?></p>
                            <form action="overtime_approval_handler.php" method="POST" class="d-inline mt-2">
                                <input type="hidden" name="request_id" value="<?php echo $request['request_id']; ?>"><button type="submit" name="decision" value="approved" class="btn btn-sm btn-success"><i class="fas fa-check"></i> Approve</button><button type="submit" name="decision" value="denied" class="btn btn-sm btn-danger"><i class="fas fa-times"></i> Deny</button>
                            </form>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <!-- NEW: Today's Productivity Card -->
        <div class="card shadow mb-4">
            <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-dark">Today's Technician Productivity</h6></div>
            <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                <table class="table table-sm productivity-table">
                    <thead><tr><th>Technician</th><th class="text-center">Productive</th><th class="text-center">Idle</th><th>Productivity</th></tr></thead>
                    <tbody>
                        <?php if (empty($daily_productivity_data)): ?>
                            <tr><td colspan="4" class="text-center text-muted">No on-duty technicians yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($daily_productivity_data as $tech):
                                $productive_hours = $tech['total_productive_hours'] ?? 0;
                                $idle_hours = $tech['total_clocked_hours'] - $productive_hours;
                                $productivity_percentage = ($tech['total_clocked_hours'] > 0) ? ($productive_hours / $tech['total_clocked_hours']) * 100 : 0;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($tech['username']); ?></td>
                                <td class="text-center text-success"><?php echo number_format($productive_hours, 2); ?>h</td>
                                <td class="text-center text-warning"><?php echo number_format($idle_hours, 2); ?>h</td>
                                <td>
                                    <div class="progress productivity-bar-container" title="<?php echo number_format($productivity_percentage, 1); ?>%">
                                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $productivity_percentage; ?>%;"></div>
                                    </div>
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

<!-- Collapsible Payroll Report Card -->
<div class="card shadow mb-4">
    <a href="#payrollReportCard" class="d-block card-header py-3" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="payrollReportCard">
        <h6 class="m-0 font-weight-bold text-primary">Payroll & Productivity Report</h6>
    </a>
    <div class="collapse" id="payrollReportCard">
        <div class="card-body">
            <div class="card border-0 mb-4"><div class="card-body bg-light">
                <form method="GET" action="?#payrollReportCard" class="row g-3 align-items-end">
                    <div class="col-md-4"><label for="start_date" class="form-label">Start Date</label><input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>"></div>
                    <div class="col-md-4"><label for="end_date" class="form-label">End Date</label><input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>"></div>
                    <div class="col-md-4"><button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Generate Report</button></div>
                </form>
            </div></div>
            <?php if (!empty($payroll_report_data)): ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="m-0 font-weight-bold text-secondary">Report for <?php echo date("M d, Y", strtotime($start_date)); ?> to <?php echo date("M d, Y", strtotime($end_date)); ?></h6>
                <button id="exportCsvBtn" class="btn btn-sm btn-success"><i class="fas fa-file-csv me-2"></i>Export to CSV</button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered report-table" id="reportTable" width="100%" cellspacing="0">
                    <thead><tr><th>Technician</th><th class="text-center">Total Hours</th><th class="text-center">Regular Hours</th><th class="text-center">Overtime Hours</th><th class="text-center">Productive Hours</th><th class="text-center">Productivity %</th></tr></thead>
                    <tbody>
                        <?php foreach ($payroll_report_data as $row):
                            $total_hours = $row['total_clocked_hours'] ?? 0;
                            $productive_hours = $row['total_productive_hours'] ?? 0;
                            $productivity_percentage = ($total_hours > 0) ? ($productive_hours / $total_hours) * 100 : 0;
                            $productivity_percentage = min(100, $productivity_percentage);
                            $bar_color_class = 'bg-success';
                            if ($productivity_percentage < 75) $bar_color_class = 'bg-warning text-dark';
                            if ($productivity_percentage < 50) $bar_color_class = 'bg-danger';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['username']); ?></td>
                            <td class="text-center"><?php echo number_format($total_hours, 2); ?></td>
                            <td class="text-center"><?php echo number_format($row['total_regular_hours'], 2); ?></td>
                            <td class="text-center text-danger font-weight-bold"><?php echo number_format($row['total_overtime_hours'], 2); ?></td>
                            <td class="text-center"><?php echo number_format($productive_hours, 2); ?></td>
                            <td class="text-center">
                                <div class="progress productivity-bar-container mx-auto">
                                    <div class="progress-bar <?php echo $bar_color_class; ?> productivity-bar" role="progressbar" style="width: <?php echo $productivity_percentage; ?>%;" title="<?php echo number_format($productivity_percentage, 1); ?>% Productive"><?php echo round($productivity_percentage); ?>%</div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php elseif (isset($_GET['start_date'])): ?>
                <div class="alert alert-info text-center">No attendance data found for the selected period.</div>
            <?php else: ?>
                <div class="alert alert-secondary text-center">Please select a date range and click "Generate Report" to view payroll data.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Enable Bootstrap tooltips for the timesheet
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    })

    // Chart.js implementation for Live Team Status
    const chartColors = {
        blue: 'rgba(54, 162, 235, 1)', green: 'rgba(40, 167, 69, 1)', grey: 'rgba(108, 117, 125, 1)',
        red: 'rgba(220, 53, 69, 1)', blue_bg: 'rgba(54, 162, 235, 0.2)', red_bg: 'rgba(220, 53, 69, 0.2)',
    };
    const teamStatusCtx = document.getElementById('teamStatusChart').getContext('2d');
    new Chart(teamStatusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Working', 'Idle', 'Clocked Out'],
            datasets: [{ data: <?php echo json_encode(array_values($team_status_data)); ?>, backgroundColor: [chartColors.blue, chartColors.green, chartColors.grey], hoverOffset: 4 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } } }
    });

    // --- NEW: ApexCharts Timeline Implementation ---
    const workflowData = <?php echo json_encode($technician_workflows); ?>;
    const workflowChartEl = document.getElementById('technicianWorkflowChart');

    if (workflowChartEl && Object.keys(workflowData).length > 0) {
        const series = [];

        for (const username in workflowData) {
            const techData = workflowData[username];
            const techSeriesData = [];
            
            const now = new Date().getTime();
            const clockInTime = new Date(techData.clock_in).getTime();
            const clockOutTime = techData.clock_out ? new Date(techData.clock_out).getTime() : now;
            
            // Define the end of the regular workday (5 PM) for the specific day
            const clockInDate = new Date(techData.clock_in);
            const endOfDayTimestamp = new Date(clockInDate.getFullYear(), clockInDate.getMonth(), clockInDate.getDate(), 17, 0, 0).getTime();

            let lastEventTime = clockInTime;

            techData.work_logs.sort((a, b) => new Date(a.start) - new Date(b.start));

            // Helper function to process and split segments for overtime
            const processSegment = (segment) => {
                const { x, y, fillColor, taskName } = segment;
                const [start, end] = y;

                // Case 1: Segment is entirely before 5 PM (regular time)
                if (end <= endOfDayTimestamp) {
                    techSeriesData.push(segment);
                    return;
                }
                // Case 2: Segment is entirely after 5 PM (overtime)
                if (start >= endOfDayTimestamp) {
                    techSeriesData.push({ ...segment, fillColor: '#fd7e14', taskName: taskName + ' (OT)' });
                    return;
                }
                // Case 3: Segment spans across 5 PM and needs to be split
                if (start < endOfDayTimestamp && end > endOfDayTimestamp) {
                    // Regular part
                    techSeriesData.push({ x, y: [start, endOfDayTimestamp], fillColor, taskName });
                    // Overtime part
                    techSeriesData.push({ x, y: [endOfDayTimestamp, end], fillColor: '#fd7e14', taskName: taskName + ' (OT)' });
                }
            };

            // Process work logs
            techData.work_logs.forEach(log => {
                const logStart = new Date(log.start).getTime();
                const logEnd = log.end ? new Date(log.end).getTime() : now;

                // Process idle time gap before this log
                if (logStart > lastEventTime) {
                    processSegment({ x: username, y: [lastEventTime, logStart], fillColor: '#adb5bd', taskName: 'Idle' });
                }
                
                // Process the work log itself
                processSegment({ x: username, y: [logStart, logEnd], fillColor: '#0d6efd', taskName: 'Ticket #' + log.ticket_id });
                
                lastEventTime = logEnd;
            });
            
            // Process final idle time until clock-out
            if (clockOutTime > lastEventTime) {
                processSegment({ x: username, y: [lastEventTime, clockOutTime], fillColor: '#adb5bd', taskName: 'Idle' });
            }
            
            // Handle case where tech clocked in but has no work logs
            if (techData.work_logs.length === 0 && techData.clock_in) {
                 processSegment({ x: username, y: [clockInTime, clockOutTime], fillColor: '#adb5bd', taskName: 'Idle' });
            }

            series.push({ name: username, data: techSeriesData });
        }

        const options = {
            series: series,
            chart: {
                height: 80 + (series.length * 40),
                type: 'rangeBar',
                toolbar: { show: true, tools: { download: true, selection: true, zoom: true, zoomin: true, zoomout: true, pan: true } }
            },
            plotOptions: {
                bar: {
                    horizontal: true,
                    barHeight: '80%',
                    rangeBarGroupRows: true
                }
            },
            colors: ['#0d6efd', '#adb5bd', '#fd7e14'], // Blue, Grey, Orange
            fill: {
                type: 'solid'
            },
            xaxis: {
                type: 'datetime',
                labels: { datetimeUTC: false, format: 'HH:mm' },
                // NEW: Add crosshairs for hover functionality
                crosshairs: {
                    show: true,
                    width: 1,
                    position: 'back',
                    opacity: 0.9,
                    stroke: {
                        color: '#b6b6b6',
                        width: 1,
                        dashArray: 3,
                    },
                },
                tooltip: {
                    enabled: true,
                    formatter: function (val) {
                        return new Date(val).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                    }
                }
            },
            yaxis: {
                show: true
            },
            legend: {
                show: false
            },
            tooltip: {
                x: { format: 'HH:mm' },
                custom: function({series, seriesIndex, dataPointIndex, w}) {
                    const taskName = w.globals.initialSeries[seriesIndex].data[dataPointIndex].taskName;
                    const from = new Date(w.globals.series[seriesIndex][dataPointIndex][0]).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                    const to = new Date(w.globals.series[seriesIndex][dataPointIndex][1]).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                    return `<div class="p-2"><strong>${taskName}</strong><br>
                            <span>${from} - ${to}</span></div>`;
                }
            }
        };

        const chart = new ApexCharts(workflowChartEl, options);
        chart.render();
    } else if(workflowChartEl) {
        // Display a message if no data is found for the selected date
        const formattedDate = new Date('<?php echo $workflow_date; ?>T00:00:00').toLocaleTimeString('en-CA');
        workflowChartEl.innerHTML = `<div class="alert alert-secondary text-center">No technician attendance data found for ${formattedDate}.</div>`;
    }
    
    // Preserved CSV export script
    const exportBtn = document.getElementById('exportCsvBtn');
    if (exportBtn) {
        exportBtn.addEventListener('click', function() {
            const table = document.getElementById('reportTable');
            let csv = [];
            let headers = [];
            table.querySelectorAll('thead th').forEach(header => headers.push(`"${header.innerText.replace(/"/g, '""')}"`));
            csv.push(headers.join(','));
            table.querySelectorAll('tbody tr').forEach(row => {
                const rowData = [];
                row.querySelectorAll('td').forEach(cell => {
                    const progressDiv = cell.querySelector('.progress');
                    if (progressDiv) { rowData.push(`"${progressDiv.querySelector('.progress-bar').title}"`);
                    } else { rowData.push(`"${cell.innerText.replace(/"/g, '""')}"`); }
                });
                csv.push(rowData.join(','));
            });
            const csvContent = "data:text/csv;charset=utf-8," + csv.join('\\n');
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "payroll_report_<?php echo $start_date; ?>_to_<?php echo $end_date; ?>.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });
    }
});
</script>
