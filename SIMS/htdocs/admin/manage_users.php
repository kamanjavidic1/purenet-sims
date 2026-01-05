<?php
// =============================================================================
// A-SIMS: Enhanced User & HR Management
// =============================================================================
// This page allows admins to manage user accounts with comprehensive HR details,
// including contact information, employment status, and document uploads.
// =============================================================================

require_once 'admin_template.php';
$pdo = a_sims_start_session_and_connect_db();

$page_title = "Manage Users";
$message = '';
$message_type = '';

// Define the upload directory for profile pictures and IDs
define('UPLOAD_DIR_PROFILES', '../uploads/profiles/');
define('UPLOAD_DIR_IDS', '../uploads/ids/');

// Ensure upload directories exist and are writable
if (!is_dir(UPLOAD_DIR_PROFILES)) mkdir(UPLOAD_DIR_PROFILES, 0755, true);
if (!is_dir(UPLOAD_DIR_IDS)) mkdir(UPLOAD_DIR_IDS, 0755, true);

// --- Handle form submissions for adding/editing users ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'manage_user') {
    $user_id = $_POST['user_id'] ?? null;
    
    // Collect all form data
    $username = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $status = $_POST['status'];
    $employment_date = $_POST['employment_date'] ?: null;
    $emergency_contact_name = trim($_POST['emergency_contact_name']);
    $emergency_contact_phone = trim($_POST['emergency_contact_phone']);
    $password = $_POST['password'];

    try {
        $params = [
            ':username' => $username,
            ':full_name' => $full_name,
            ':phone' => $phone,
            ':email' => $email,
            ':role' => $role,
            ':status' => $status,
            ':employment_date' => $employment_date,
            ':emergency_contact_name' => $emergency_contact_name,
            ':emergency_contact_phone' => $emergency_contact_phone,
        ];

        // --- Handle File Uploads ---
        $profile_pic_path = $_POST['existing_profile_pic'] ?? null;
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == UPLOAD_ERR_OK) {
            $tmp_name = $_FILES['profile_picture']['tmp_name'];
            $new_filename = "user_" . ($user_id ?: 'new') . "_" . time() . "_" . basename($_FILES['profile_picture']['name']);
            move_uploaded_file($tmp_name, UPLOAD_DIR_PROFILES . $new_filename);
            $profile_pic_path = UPLOAD_DIR_PROFILES . $new_filename;
        }

        $id_doc_path = $_POST['existing_id_doc'] ?? null;
        if (isset($_FILES['id_document']) && $_FILES['id_document']['error'] == UPLOAD_ERR_OK) {
            $tmp_name = $_FILES['id_document']['tmp_name'];
            $new_filename = "id_" . ($user_id ?: 'new') . "_" . time() . "_" . basename($_FILES['id_document']['name']);
            move_uploaded_file($tmp_name, UPLOAD_DIR_IDS . $new_filename);
            $id_doc_path = UPLOAD_DIR_IDS . $new_filename;
        }
        
        $params[':profile_picture_path'] = $profile_pic_path;
        $params[':id_document_path'] = $id_doc_path;

        if (empty($user_id)) {
            // Add new user
            if (empty($password)) throw new Exception("Password is required for new users.");
            
            $params[':password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (username, password_hash, full_name, phone, email, role, status, employment_date, emergency_contact_name, emergency_contact_phone, profile_picture_path, id_document_path) 
                    VALUES (:username, :password_hash, :full_name, :phone, :email, :role, :status, :employment_date, :emergency_contact_name, :emergency_contact_phone, :profile_picture_path, :id_document_path)";
            $message = "User added successfully!";
        } else {
            // Update existing user
            $params[':user_id'] = $user_id;
            if (!empty($password)) {
                $params[':password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                $sql = "UPDATE users SET username = :username, full_name = :full_name, phone = :phone, email = :email, role = :role, status = :status, employment_date = :employment_date, emergency_contact_name = :emergency_contact_name, emergency_contact_phone = :emergency_contact_phone, password_hash = :password_hash, profile_picture_path = :profile_picture_path, id_document_path = :id_document_path WHERE user_id = :user_id";
                $message = "User updated successfully (with new password).";
            } else {
                $sql = "UPDATE users SET username = :username, full_name = :full_name, phone = :phone, email = :email, role = :role, status = :status, employment_date = :employment_date, emergency_contact_name = :emergency_contact_name, emergency_contact_phone = :emergency_contact_phone, profile_picture_path = :profile_picture_path, id_document_path = :id_document_path WHERE user_id = :user_id";
                $message = "User updated successfully (password unchanged).";
            }
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $message_type = 'success';

    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'danger';
    }
}

// Handle user deletion
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if ($_GET['id'] == $_SESSION['user_id']) {
        $message = "Error: You cannot delete your own account.";
        $message_type = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->execute([$_GET['id']]);
            $message = "User deleted successfully.";
            $message_type = 'success';
        } catch (PDOException $e) {
            $message = "Error deleting user. They may be assigned to job tickets.";
            $message_type = 'danger';
        }
    }
}

// Fetch user data for editing
$user_to_edit = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
    $stmt->execute([$_GET['id']]);
    $user_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch all users for the list
$stmt = $pdo->prepare("SELECT user_id, username, full_name, role, status, profile_picture_path FROM users ORDER BY username ASC");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

a_sims_display_page_header($page_title);
?>
<style>
    .user-avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
    .badge-role { font-size: 0.8em; }
    .badge-admin { background-color: #e74a3b !important; }
    .badge-technician { background-color: #f6c23e !important; color: #5a5c69 !important; }
    .badge-customercare { background-color: #36b9cc !important; }
    .badge-status-active { background-color: #1cc88a !important; }
    .badge-status-inactive { background-color: #858796 !important; }
    .badge-status-on_leave { background-color: #5a5c69 !important; }
</style>
<?php
a_sims_display_sidebar('Users');
a_sims_display_main_content_start($page_title);
?>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert"><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="row">
    <!-- User List Column -->
    <div class="col-xl-8 mb-4 mb-xl-0">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">System Users</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0" id="usersTable">
                        <thead class="table-light">
                            <tr><th>User</th><th>Role</th><th>Status</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <img src="<?php echo htmlspecialchars($user['profile_picture_path'] ?? '../uploads/profiles/default.png'); ?>" class="user-avatar me-3" alt="Avatar">
                                        <div>
                                            <strong><?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></strong>
                                            <div class="text-muted small"><?php echo htmlspecialchars($user['username']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="align-middle"><span class="badge rounded-pill badge-role badge-<?php echo strtolower($user['role']); ?>"><?php echo ucfirst($user['role']); ?></span></td>
                                <td class="align-middle"><span class="badge rounded-pill badge-status-<?php echo strtolower($user['status']); ?>"><?php echo str_replace('_', ' ', ucfirst($user['status'])); ?></span></td>
                                <td class="align-middle">
                                    <a href="?action=edit&id=<?php echo $user['user_id']; ?>#user-form" class="btn btn-sm btn-warning" title="Edit"><i class="fa fa-edit"></i></a>
                                    <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                    <a href="?action=delete&id=<?php echo $user['user_id']; ?>" class="btn btn-sm btn-danger" title="Delete" onclick="return confirm('Are you sure?');"><i class="fa fa-trash"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit User Form Column -->
    <div class="col-xl-4">
        <div class="card" id="user-form">
            <div class="card-header"><h5 class="mb-0"><?php echo $user_to_edit ? 'Edit User Profile' : 'Add New User'; ?></h5></div>
            <div class="card-body">
                <form action="manage_users.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="manage_user">
                    <input type="hidden" name="user_id" value="<?php echo $user_to_edit['user_id'] ?? ''; ?>">
                    <input type="hidden" name="existing_profile_pic" value="<?php echo $user_to_edit['profile_picture_path'] ?? ''; ?>">
                    <input type="hidden" name="existing_id_doc" value="<?php echo $user_to_edit['id_document_path'] ?? ''; ?>">

                    <h6>Login & Role</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label for="username" class="form-label">Username*</label><input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($user_to_edit['username'] ?? ''); ?>" required></div>
                        <div class="col-md-6 mb-3"><label for="role" class="form-label">Role*</label><select class="form-select" id="role" name="role" required><option value="admin" <?php echo ($user_to_edit['role'] ?? '') == 'admin' ? 'selected' : ''; ?>>Admin</option><option value="technician" <?php echo ($user_to_edit['role'] ?? '') == 'technician' ? 'selected' : ''; ?>>Technician</option><option value="customercare" <?php echo ($user_to_edit['role'] ?? '') == 'customercare' ? 'selected' : ''; ?>>Customer Care</option></select></div>
                    </div>
                    <div class="mb-3"><label for="password" class="form-label"><?php echo $user_to_edit ? 'New Password' : 'Password*'; ?></label><input type="password" class="form-control" id="password" name="password" <?php echo !$user_to_edit ? 'required' : ''; ?>><small class="form-text text-muted"><?php echo $user_to_edit ? 'Leave blank to keep current password.' : ''; ?></small></div>
                    <hr>
                    <h6>Personal & Contact Details</h6>
                    <div class="mb-3"><label for="full_name" class="form-label">Full Name</label><input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user_to_edit['full_name'] ?? ''); ?>"></div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label for="phone" class="form-label">Phone</label><input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user_to_edit['phone'] ?? ''); ?>"></div>
                        <div class="col-md-6 mb-3"><label for="email" class="form-label">Email</label><input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($user_to_edit['email'] ?? ''); ?>"></div>
                    </div>
                    <hr>
                    <h6>HR & Employment Details</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label for="status" class="form-label">Status</label><select class="form-select" id="status" name="status"><option value="active" <?php echo ($user_to_edit['status'] ?? '') == 'active' ? 'selected' : ''; ?>>Active</option><option value="inactive" <?php echo ($user_to_edit['status'] ?? '') == 'inactive' ? 'selected' : ''; ?>>Inactive</option><option value="on_leave" <?php echo ($user_to_edit['status'] ?? '') == 'on_leave' ? 'selected' : ''; ?>>On Leave</option></select></div>
                        <div class="col-md-6 mb-3"><label for="employment_date" class="form-label">Start Date</label><input type="date" class="form-control" id="employment_date" name="employment_date" value="<?php echo htmlspecialchars($user_to_edit['employment_date'] ?? ''); ?>"></div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label for="emergency_contact_name" class="form-label">Emergency Contact</label><input type="text" class="form-control" id="emergency_contact_name" name="emergency_contact_name" value="<?php echo htmlspecialchars($user_to_edit['emergency_contact_name'] ?? ''); ?>"></div>
                        <div class="col-md-6 mb-3"><label for="emergency_contact_phone" class="form-label">Emergency Phone</label><input type="tel" class="form-control" id="emergency_contact_phone" name="emergency_contact_phone" value="<?php echo htmlspecialchars($user_to_edit['emergency_contact_phone'] ?? ''); ?>"></div>
                    </div>
                    <hr>
                    <h6>Documents</h6>
                    <div class="mb-3"><label for="profile_picture" class="form-label">Profile Picture</label><input class="form-control" type="file" id="profile_picture" name="profile_picture"></div>
                    <div class="mb-3"><label for="id_document" class="form-label">ID Document</label><input class="form-control" type="file" id="id_document" name="id_document"></div>
                    
                    <div class="d-grid gap-2 mt-4"><button type="submit" class="btn btn-primary"><?php echo $user_to_edit ? 'Update User Profile' : 'Add User'; ?></button><?php if ($user_to_edit): ?><a href="manage_users.php" class="btn btn-secondary">Cancel Edit</a><?php endif; ?></div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php a_sims_display_page_footer(); ?>
