<?php
// =============================================================================
// A-SIMS: Payroll & Productivity Report
// =============================================================================
// This page provides a detailed report for a selected date range, calculating
// total hours, overtime, and productivity for each technician. It includes
// an export-to-CSV functionality for payroll processing.
// =============================================================================

require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "Payroll & Productivity Report";

// --- Date Filtering ---
// Default to the current month
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

$report_data = [];

// --- Run report only if dates are present ---
if (isset($_GET['start_date']) && isset($_GET['end_date'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT
                u.user_id,
                u.username,
                -- Sum of all hours clocked in during the period
                SUM(a.total_hours) AS total_clocked_hours,
                -- Sum of productive hours from all work logs in the period
                (SELECT SUM(TIMESTAMPDIFF(SECOND, wl.start_time, COALESCE(wl.end_time, wl.start_time))) / 3600
                 FROM work_logs wl
                 JOIN attendance att ON wl.attendance_id = att.attendance_id
                 WHERE att.user_id = u.user_id AND DATE(att.clock_in_time) BETWEEN :start_date AND :end_date) AS total_productive_hours,
                -- Sum of regular hours, capped at 8 per day
                SUM(LEAST(a.total_hours, 8)) AS total_regular_hours,
                -- Sum of overtime hours, anything above 8 per day
                SUM(GREATEST(0, a.total_hours - 8)) AS total_overtime_hours
            FROM users u
            JOIN attendance a ON u.user_id = a.user_id
            WHERE u.role = 'technician' AND DATE(a.clock_in_time) BETWEEN :start_date AND :end_date
            GROUP BY u.user_id, u.username
            ORDER BY u.username ASC
        ");
        $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $message = "Database Error: " . $e->getMessage();
        $message_type = 'danger';
    }
}

a_sims_display_page_header($page_title);
?>
<style>
    .report-table th { font-weight: 600; }
    .productivity-bar-container {
        width: 120px;
        background-color: #e9ecef;
        border-radius: .375rem;
    }
    .productivity-bar {
        height: 1.25rem;
        line-height: 1.25rem;
        text-align: center;
        color: white;
        font-size: 0.8em;
        font-weight: bold;
        border-radius: .375rem;
    }
    .ot-hours {
        font-weight: bold;
        color: #e74a3b; /* Danger color for emphasis */
    }
</style>
<?php
a_sims_display_sidebar('HR & Attendance', 'Payroll Report');
a_sims_display_main_content_start($page_title);
?>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
<?php endif; ?>

<!-- Filter Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header"><h6 class="m-0 font-weight-bold text-primary">Filter Report</h6></div>
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="start_date" class="form-label">Start Date</label>
                <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
            </div>
            <div class="col-md-4">
                <label for="end_date" class="form-label">End Date</label>
                <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Generate Report</button>
            </div>
        </form>
    </div>
</div>

<!-- Report Results Card -->
<?php if (!empty($report_data)): ?>
<div class="card shadow-sm">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">Report for <?php echo date("M d, Y", strtotime($start_date)); ?> to <?php echo date("M d, Y", strtotime($end_date)); ?></h6>
        <button id="exportCsvBtn" class="btn btn-sm btn-success"><i class="fas fa-file-csv me-2"></i>Export to CSV</button>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered report-table" id="reportTable" width="100%" cellspacing="0">
                <thead>
                    <tr>
                        <th>Technician</th>
                        <th class="text-center">Total Hours</th>
                        <th class="text-center">Regular Hours</th>
                        <th class="text-center">Overtime Hours</th>
                        <th class="text-center">Productive Hours</th>
                        <th class="text-center">Productivity %</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report_data as $row):
                        $total_hours = $row['total_clocked_hours'] ?? 0;
                        $productive_hours = $row['total_productive_hours'] ?? 0;
                        $productivity_percentage = ($total_hours > 0) ? ($productive_hours / $total_hours) * 100 : 0;
                        $productivity_percentage = min(100, $productivity_percentage); // Cap at 100%
                        
                        $bar_color_class = 'bg-success';
                        if ($productivity_percentage < 75) $bar_color_class = 'bg-warning text-dark';
                        if ($productivity_percentage < 50) $bar_color_class = 'bg-danger';
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['username']); ?></td>
                        <td class="text-center"><?php echo number_format($total_hours, 2); ?></td>
                        <td class="text-center"><?php echo number_format($row['total_regular_hours'], 2); ?></td>
                        <td class="text-center ot-hours"><?php echo number_format($row['total_overtime_hours'], 2); ?></td>
                        <td class="text-center"><?php echo number_format($productive_hours, 2); ?></td>
                        <td class="text-center">
                            <div class="progress productivity-bar-container mx-auto">
                                <div class="progress-bar <?php echo $bar_color_class; ?> productivity-bar" role="progressbar" style="width: <?php echo $productivity_percentage; ?>%;" title="<?php echo number_format($productivity_percentage, 1); ?>% Productive">
                                    <?php echo round($productivity_percentage); ?>%
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php elseif (isset($_GET['start_date'])): ?>
    <div class="alert alert-info text-center">No attendance data found for the selected period.</div>
<?php endif; ?>

<?php a_sims_display_page_footer(); ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const exportBtn = document.getElementById('exportCsvBtn');
    if (!exportBtn) return;

    exportBtn.addEventListener('click', function() {
        const table = document.getElementById('reportTable');
        let csv = [];
        // Get headers
        const headers = [];
        table.querySelectorAll('thead th').forEach(header => {
            headers.push(`"${header.innerText.replace(/"/g, '""')}"`);
        });
        csv.push(headers.join(','));

        // Get rows
        table.querySelectorAll('tbody tr').forEach(row => {
            const rowData = [];
            row.querySelectorAll('td').forEach(cell => {
                // For the productivity cell, just grab the percentage from the title attr
                const progressDiv = cell.querySelector('.progress');
                if (progressDiv) {
                    rowData.push(`"${progressDiv.querySelector('.progress-bar').title}"`);
                } else {
                    rowData.push(`"${cell.innerText.replace(/"/g, '""')}"`);
                }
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
});
</script>
