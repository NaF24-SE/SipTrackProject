<?php
require_once 'config.php';
requireRole(2); // Manager only

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $uid   = 'USR' . str_pad(rand(100000,999999), 9, '0', STR_PAD_LEFT);
        $name  = trim($_POST['name']);
        $email = trim($_POST['email']);
        $pass  = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $role  = (int)$_POST['role_id'];
        $phone = trim($_POST['phone'] ?? '');

        $stmt = $conn->prepare("INSERT INTO users (user_id, name, email, password, phone_number, role_id) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param('sssssi', $uid, $name, $email, $pass, $phone, $role);
        if ($stmt->execute()) $msg = "User added successfully.";
        else $err = "Failed: " . $conn->error;
    }
}

$users = $conn->query("SELECT u.*, r.role_name FROM users u JOIN user_role r ON u.role_id=r.role_id ORDER BY u.role_id, u.name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users — SipTrack</title>
    <link rel="stylesheet" href="/siptrack/css/style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header flex-between">
            <div><h1>Manage Users</h1><p>System user accounts and roles.</p></div>
            <button class="btn btn-gold" onclick="document.getElementById('addModal').classList.remove('hidden')">+ Add User</button>
        </div>

        <?php if ($msg): ?><div class="alert alert-success">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-error">⚠️ <?= $err ?></div><?php endif; ?>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead><tr><th>User ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Registered</th></tr></thead>
                <tbody>
                <?php while ($u = $users->fetch_assoc()): ?>
                <tr>
                    <td><code><?= $u['user_id'] ?></code></td>
                    <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                    <td><?= htmlspecialchars($u['email']) ?></td>
                    <td><?= htmlspecialchars($u['phone_number'] ?? '-') ?></td>
                    <td>
                        <?php $badge = ['1'=>'badge-brown','2'=>'badge-yellow','3'=>'badge-green'][$u['role_id']] ?? 'badge-brown'; ?>
                        <span class="badge <?= $badge ?>"><?= $u['role_name'] ?></span>
                    </td>
                    <td><?= date('d/m/Y', strtotime($u['registration_date'])) ?></td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>

<div class="modal-overlay hidden" id="addModal">
    <div class="modal">
        <button class="modal-close" onclick="document.getElementById('addModal').classList.add('hidden')">×</button>
        <h2>Add New User</h2>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-group"><label>Full Name</label><input type="text" name="name" required></div>
            <div class="form-group"><label>Email</label><input type="email" name="email" required></div>
            <div class="form-group"><label>Phone (optional)</label><input type="text" name="phone"></div>
            <div class="form-group"><label>Password</label><input type="password" name="password" required></div>
            <div class="form-group"><label>Role</label>
                <select name="role_id">
                    <option value="1">Barista</option>
                    <option value="2">Manager</option>
                    <option value="3">Owner</option>
                </select>
            </div>
            <button type="submit" class="btn btn-gold w-full">Create User</button>
        </form>
    </div>
</div>
</body>
</html>
