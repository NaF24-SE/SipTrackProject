<?php
require_once 'config.php';
requireLogin();
if ($_SESSION['role_id'] == 1) { header('Location:dashboard.php'); exit; }

$msg = $err = '';

// Add/Update stock
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $id    = strtoupper(trim($_POST['ingredient_id']));
            $name  = trim($_POST['ingredient_name']);
            $qty   = (float)$_POST['remaining_qty'];
            $unit  = $_POST['unit'];
            $thresh= (float)$_POST['safety_threshold'];
            $cost  = (float)$_POST['supplier_unit_cost'];

            $stmt = $conn->prepare("INSERT INTO inventory_stock (ingredient_id, ingredient_name, remaining_qty, unit, safety_threshold, supplier_unit_cost) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param('ssdsdd', $id, $name, $qty, $unit, $thresh, $cost);
            if ($stmt->execute()) $msg = "Ingredient added successfully.";
            else $err = "Failed to add: " . $conn->error;

        } elseif ($action === 'update') {
            $id    = $_POST['ingredient_id'];
            $qty   = (float)$_POST['remaining_qty'];
            $thresh= (float)$_POST['safety_threshold'];
            $cost  = (float)$_POST['supplier_unit_cost'];

            $stmt = $conn->prepare("UPDATE inventory_stock SET remaining_qty=?, safety_threshold=?, supplier_unit_cost=? WHERE ingredient_id=?");
            $stmt->bind_param('ddds', $qty, $thresh, $cost, $id);
            if ($stmt->execute()) $msg = "Ingredient updated.";
            else $err = "Update failed.";

        } elseif ($action === 'restock') {
            $id   = $_POST['ingredient_id'];
            $add  = (float)$_POST['add_qty'];
            $ref  = trim($_POST['invoice_ref']);
            $conn->query("UPDATE inventory_stock SET remaining_qty = remaining_qty + $add, last_invoice_ref='".addslashes($ref)."' WHERE ingredient_id='".addslashes($id)."'");
            $msg = "Stock restocked successfully.";
        }
    }
}

$stock = $conn->query("SELECT * FROM inventory_stock ORDER BY ingredient_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header flex-between">
            <div>
                <h1>Inventory Stock</h1>
                <p>Monitor and manage ingredient levels in real time.</p>
            </div>
            <button class="btn btn-gold" onclick="document.getElementById('addModal').classList.remove('hidden')">+ Add Ingredient</button>
        </div>

        <?php if ($msg): ?><div class="alert alert-success">✅ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>ID</th><th>Ingredient</th><th>Remaining</th><th>Unit</th><th>Safety Threshold</th><th>Unit Cost (RM)</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php while ($item = $stock->fetch_assoc()):
                    $low = $item['remaining_qty'] <= $item['safety_threshold'];
                ?>
                <tr>
                    <td><code><?= $item['ingredient_id'] ?></code></td>
                    <td><strong><?= htmlspecialchars($item['ingredient_name']) ?></strong></td>
                    <td class="<?= $low ? 'stock-low' : 'stock-ok' ?>"><?= number_format($item['remaining_qty'],1) ?></td>
                    <td><?= $item['unit'] ?></td>
                    <td><?= number_format($item['safety_threshold'],1) ?></td>
                    <td><?= number_format($item['supplier_unit_cost'],4) ?></td>
                    <td>
                        <?php if ($low): ?>
                        <span class="badge badge-red">⚠️ Low</span>
                        <?php else: ?>
                        <span class="badge badge-green">OK</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>
        </div>
                           

<!-- Add Modal -->
<div class="modal-overlay hidden" id="addModal">
    <div class="modal">
        <button class="modal-close" onclick="document.getElementById('addModal').classList.add('hidden')">×</button>
        <h2>Add Ingredient</h2>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-group"><label>Ingredient ID (e.g. ING010)</label><input type="text" name="ingredient_id" required></div>
            <div class="form-group"><label>Name</label><input type="text" name="ingredient_name" required></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group"><label>Quantity</label><input type="number" name="remaining_qty" step="0.1" required></div>
                <div class="form-group"><label>Unit</label>
                    <select name="unit"><option>ml</option><option>g</option><option>pcs</option></select>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                <div class="form-group"><label>Safety Threshold</label><input type="number" name="safety_threshold" step="0.1" required></div>
                <div class="form-group"><label>Unit Cost (RM)</label><input type="number" name="supplier_unit_cost" step="0.001" value="0"></div>
            </div>
            <button type="submit" class="btn btn-gold w-full">Add Ingredient</button>
        </form>
    </div>
</div>

</body>
</html>
