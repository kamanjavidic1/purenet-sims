<?php
// This file acts as a template for all admin pages.
// It includes the header, sidebar, and footer.

function a_sims_start_session_and_connect_db($allowed_roles = ['admin']) {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // Check if user is logged in and their role is in the allowed list
    if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], $allowed_roles)) {
        // Redirect to their own dashboard if they don't have access, or login if not logged in at all
        if (isset($_SESSION['role'])) {
            $dashboard_map = [
                'admin' => 'admin_dashboard.php',
                'customercare' => '../custcare/custcare_dashboard.php',
                'technician' => '../tech/tech_dashboard.php'
            ];
            $redirect_url = $dashboard_map[$_SESSION['role']] ?? '../index.php';
            header('Location: ' . $redirect_url); 
        } else {
            header('Location: ../index.php');
        }
        exit();
    }
    
    require_once '../db_connect.php';
    return $pdo;
}

function a_sims_display_page_header($page_title) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - SIMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root { --bs-primary-rgb: 78, 115, 223; }
        body { display: flex; min-height: 100vh; background-color: #f4f6f9; font-family: 'Nunito', sans-serif; }
        .sidebar { width: 260px; position: fixed; height: 100%; z-index: 1030; transition: margin-left 0.3s ease-in-out; color: white; }
        .sidebar-admin { background: linear-gradient(180deg, #005f9a 0%, #00a859 100%); }
        .sidebar-customercare { background: linear-gradient(180deg, #6f42c1 0%, #d63384 100%); }
        .sidebar-header { padding: 20px; text-align: center; background: rgba(0,0,0,0.2); }
        .sidebar-header img { max-width: 150px; border-radius: 8px; border: 3px solid rgba(255,255,255,0.5); }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); font-weight: 500; padding: 12px 20px; border-left: 3px solid transparent; transition: all 0.2s ease; }
        .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,0.15); border-left-color: #fff; }
        .sidebar .nav-link.active { color: #fff; background: rgba(0,0,0,0.3); font-weight: bold; border-left-color: #f6c23e; }
        .sidebar .nav-link .fa-fw { margin-right: 10px; }
        .sidebar .submenu { padding-left: 1.5rem; background-color: rgba(0,0,0,0.15); }
        .sidebar .submenu .nav-link { font-size: 0.9em; padding-left: 2.5rem; }
        .main-content { margin-left: 260px; padding: 25px; width: calc(100% - 260px); transition: all 0.3s; }
        .top-navbar { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 10px 20px; border-radius: 0.5rem; margin-bottom: 25px; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
        .sidebar-toggler { background: none; border: none; font-size: 1.5rem; color: #5a5c69; }
        .card { border: none; border-radius: .5rem; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
        
        @media (max-width: 992px) {
            .sidebar { margin-left: -260px; }
            .sidebar.active { margin-left: 0; }
            .main-content { margin-left: 0; width: 100%; }
        }
    </style>
</head>
<body>
<?php
}

function a_sims_display_sidebar($active_page = 'Dashboard', $active_subpage = '', $role = 'admin') {
    $sidebar_class = 'sidebar-admin';
    $header_title = 'Admin Panel';
    $nav_links = [];

    if ($role == 'customercare') {
        $sidebar_class = 'sidebar-customercare';
        $header_title = 'Customer Care';
        $nav_links = [
            'Dashboard' => ['url' => '../custcare/custcare_dashboard.php', 'icon' => 'fa-dashboard'],
            'Create Job Ticket' => ['url' => 'create_job_ticket.php', 'icon' => 'fa-ticket'],
            'Manage Clients' => ['url' => 'manage_clients.php', 'icon' => 'fa-users'],
            'Inventory' => ['url' => 'manage_inventory.php', 'icon' => 'fa-box'],
        ];
    } else { // Default to admin
        $nav_links = [
            'Dashboard' => ['url' => 'admin_dashboard.php', 'icon' => 'fa-dashboard'],
            'Clients' => ['url' => 'manage_clients.php', 'icon' => 'fa-users'],
            'Job Tickets' => ['icon' => 'fa-ticket', 'submenu' => ['Manage Tickets' => 'manage_job_tickets.php', 'Create New Ticket' => 'create_job_ticket.php', 'All Installations' => 'view_all_installations.php']],
            'Inventory' => ['url' => 'manage_inventory.php', 'icon' => 'fa-box'],
            'Vehicles' => ['url' => 'manage_vehicles.php', 'icon' => 'fa-car'],
            'Accounting' => ['url' => 'accounting_dashboard.php', 'icon' => 'fa-calculator'],
            'Users' => ['url' => 'manage_users.php', 'icon' => 'fa-user-cog'],
            'HR & Attendance' => ['url' => 'hr_dashboard.php', 'icon' => 'fa-user-clock'], // <-- NEW LINK ADDED HERE
            'Analytics' => ['url' => 'analytics.php', 'icon' => 'fa-chart-line']
        ];
    }
?>
<div class="sidebar d-flex flex-column flex-shrink-0 <?php echo $sidebar_class; ?>" id="sidebar">
    <div class="sidebar-header">
        <img src="../purenetlogo.jpeg" alt="Logo">
        <h5 class="mt-2 mb-0">PureNet SIMS</h5>
        <small><?php echo $header_title; ?></small>
    </div>
    <ul class="nav nav-pills flex-column mb-auto p-2">
        <?php foreach ($nav_links as $page => $details): ?>
            <?php if (isset($details['submenu'])): ?>
                <li class="nav-item">
                    <a href="#<?php echo str_replace(' ', '', $page); ?>Submenu" data-bs-toggle="collapse" class="nav-link <?php echo ($active_page === $page) ? 'active' : ''; ?>"><i class="fa <?php echo $details['icon']; ?> fa-fw"></i><?php echo $page; ?></a>
                    <ul class="collapse list-unstyled submenu <?php echo ($active_page === $page) ? 'show' : ''; ?>" id="<?php echo str_replace(' ', '', $page); ?>Submenu">
                        <?php foreach ($details['submenu'] as $sub_page => $sub_url): ?>
                            <li><a href="<?php echo $sub_url; ?>" class="nav-link <?php echo ($active_subpage === $sub_page) ? 'active' : ''; ?>"><?php echo $sub_page; ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php else: ?>
                <li class="nav-item"><a href="<?php echo $details['url']; ?>" class="nav-link <?php echo ($active_page === $page) ? 'active' : ''; ?>"><i class="fa <?php echo $details['icon']; ?> fa-fw"></i><?php echo $page; ?></a></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <div class="p-2"><a href="../logout.php" class="nav-link"><i class="fa fa-sign-out-alt fa-fw"></i>Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a></div>
</div>
<?php
}

function a_sims_display_main_content_start($page_title) {
?>
<div class="main-content" id="main-content">
    <div class="top-navbar">
        <button class="sidebar-toggler" id="sidebar-toggler"><i class="fa fa-bars"></i></button>
        <h1 class="h3 mb-0 text-gray-800 d-none d-md-inline"><?php echo htmlspecialchars($page_title); ?></h1>
        <a href="create_job_ticket.php" class="btn btn-primary shadow-sm"><i class="fas fa-plus fa-sm"></i> New Job Ticket</a>
    </div>
    <div class="container-fluid">
<?php
}

function a_sims_display_page_footer() {
?>
    </div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const sidebarToggler = document.getElementById('sidebar-toggler');
    if (sidebarToggler) {
        sidebarToggler.addEventListener('click', () => { sidebar.classList.toggle('active'); });
    }
    let inactivityTimer;
    const resetTimer = () => { clearTimeout(inactivityTimer); inactivityTimer = setTimeout(() => window.location.href = '../logout.php', 900000); };
    window.onload = resetTimer; document.onmousemove = resetTimer; document.onkeypress = resetTimer; document.addEventListener('scroll', resetTimer, true);
});
</script>
</body></html>
<?php
}
?>
