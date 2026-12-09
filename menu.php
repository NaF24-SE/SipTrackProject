<?php
require_once 'config.php';
requireLogin();
if ($_SESSION['role_id'] == 1) { header('Location:dashboard.php'); exit; }

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        $id  = (int)$_POST['item_id'];
        $val = (int)$_POST['is_available'];
        $conn->query("UPDATE menu_items SET is_available=$val WHERE item_id=$id");
        $msg = "Menu item updated.";
    } elseif ($action === 'add') {
        $name  = trim($_POST['item_name']);
        $p12   = (float)$_POST['price_12oz'];
        $p16   = (float)$_POST['price_16oz'];
        $cat   = trim($_POST['category']);
        $stmt  = $conn->prepare("INSERT INTO menu_items (item_name, price_12oz, price_16oz, category) VALUES (?,?,?,?)");
        $stmt->bind_param('sdds', $name, $p12, $p16, $cat);
        if ($stmt->execute()) $msg = "Menu item added.";
        else $err = "Failed: " . $conn->error;
    }
}

$items = $conn->query("SELECT * FROM menu_items ORDER BY category, item_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header flex-between">
            <div>
                <h1>Menu & Items</h1>
                <p>Manage available menu items and pricing.</p>
            </div>
            <button class="btn btn-gold" onclick="document.getElementById('addModal').classList.remove('hidden')">+ Add Item</button>
        </div>

        <?php if ($msg): ?><div class="alert alert-success">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-error">⚠️ <?= $err ?></div><?php endif; ?>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead><tr><th>Item Name</th><th>Category</th><th>12oz (RM)</th><th>16oz (RM)</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php while ($item = $items->fetch_assoc()): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($item['item_name']) ?></strong></td>
                    <td><span class="badge badge-brown"><?= $item['category'] ?></span></td>
                    <td>RM <?= number_format($item['price_12oz'],2) ?></td>
                    <td>RM <?= number_format($item['price_16oz'],2) ?></td>
                    <td>
                        <?php if ($item['is_available']): ?>
                        <span class="badge badge-green">Available</span>
                        <?php else: ?>
                        <span class="badge badge-red">Unavailable</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="item_id" value="<?= $item['item_id'] ?>">
                            <input type="hidden" name="is_available" value="<?= $item['is_available'] ? 0 : 1 ?>">
                            <button type="submit" class="btn btn-sm <?= $item['is_available'] ? 'btn-outline' : 'btn-green' ?>">
                                <?= $item['is_available'] ? 'Disable' : 'Enable' ?>
                            </button>
                        </form>
                    </td>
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
        <h2>Add Menu Item</h2>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-group"><label>Item Name</label><input type="text" name="item_name" required></div>
            <div class="form-group"><label>Category</label>
                <select name="category">
                    <option>Hot Coffee</option><option>Iced Coffee</option><option>Non-Coffee</option><option>Pastry</option>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group"><label>Price 12oz (RM)</label><input type="number" name="price_12oz" step="0.50" required></div>
                <div class="form-group"><label>Price 16oz (RM)</label><input type="number" name="price_16oz" step="0.50" required></div>
            </div>
            <button type="submit" class="btn btn-gold w-full">Add Item</button>
        </form>
    </div>
</div>
</body>
</html>
