<?php
// This file acts as a template for all customer care pages.

function c_sims_start_session_and_connect_db() {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    // Check if user is logged in and is a customer care agent
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customercare') {
        header('Location: ../index.php');
        exit();
    }
    
    require_once '../db_connect.php';
    return $pdo;
}

function c_sims_display_page_header($page_title) {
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
        body { display: flex; min-height: 100vh; background-color: #f4f6f9; }
        .sidebar { 
            width: 260px; 
            background: linear-gradient(180deg, #6f42c1 0%, #d63384 100%); 
            color: white; 
            position: fixed; 
            height: 100%; 
            z-index: 1000; 
        }
        .sidebar-header { padding: 20px; text-align: center; background: rgba(0,0,0,0.2); }
        .sidebar-header img { max-width: 150px; border-radius: 8px; }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); font-weight: 500; padding: 12px 20px; }
        .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,0.15); }
        .sidebar .nav-link.active { color: #fff; background: rgba(0,0,0,0.3); font-weight: bold; }
        .sidebar .nav-link .fa-fw { margin-right: 10px; }
        .main-content { margin-left: 260px; padding: 25px; width: calc(100% - 260px); }
        .top-navbar { display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 10px 20px; border-radius: 0.5rem; margin-bottom: 25px; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
        .card { border: none; border-radius: .5rem; box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15); }
    </style>
</head>
<body>
<?php
}

function c_sims_display_sidebar($active_page = 'Dashboard') {
    // Added "Manage Job Tickets" to the navigation array
    $nav_links = [
        'Dashboard' => ['url' => 'custcare_dashboard.php', 'icon' => 'fa-dashboard'],
        'Manage Job Tickets' => ['url' => '../admin/manage_job_tickets.php', 'icon' => 'fa-tasks'],
        'Create Job Ticket' => ['url' => '../admin/create_job_ticket.php', 'icon' => 'fa-ticket'],
        'Manage Clients' => ['url' => '../admin/manage_clients.php', 'icon' => 'fa-users'],
        'Inventory' => ['url' => '../admin/manage_inventory.php', 'icon' => 'fa-box'],
    ];
?>
<!-- Sidebar -->
<div class="sidebar d-flex flex-column flex-shrink-0">
    <div class="sidebar-header">
        <img src="../purenetlogo.jpeg" alt="Logo">
        <h5 class="mt-2 mb-0">Customer Care</h5>
    </div>
    <ul class="nav nav-pills flex-column mb-auto p-2">
        <?php foreach ($nav_links as $page => $details): ?>
        <li class="nav-item">
            <a href="<?php echo $details['url']; ?>" class="nav-link <?php echo ($active_page === $page) ? 'active' : ''; ?>">
                <i class="fa <?php echo $details['icon']; ?> fa-fw"></i><?php echo $page; ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
    <div class="p-2">
        <a href="../logout.php" class="nav-link"><i class="fa fa-sign-out-alt fa-fw"></i>Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
    </div>
</div>
<?php
}

function c_sims_display_main_content_start($page_title) {
?>
<!-- Main Content -->
<div class="main-content" id="main-content">
    <div class="top-navbar">
        <h1 class="h3 mb-0 text-gray-800"><?php echo htmlspecialchars($page_title); ?></h1>
        <span class="navbar-text">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
    </div>
    <div class="container-fluid">
<?php
}

function c_sims_display_page_footer() {
?>
    </div> <!-- /.container-fluid -->
</div> <!-- /.main-content -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}
?>
