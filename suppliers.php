<?php
require_once 'config.php';
requireLogin();
if ($_SESSION['role_id'] == 1) { header('Location:dashboard.php'); exit; }

$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $invNo   = trim($_POST['invoice_no']);
    $supplier= trim($_POST['supplier_name']);
    $date    = $_POST['invoice_date'];
    $total   = (float)$_POST['total_amount'];
    $uid     = $_SESSION['user_id'];

    $stmt = $conn->prepare("INSERT INTO supplier_invoice (invoice_no, supplier_name, invoice_date, total_amount, created_by) VALUES (?,?,?,?,?)");
    $stmt->bind_param('sssds', $invNo, $supplier, $date, $total, $uid);
    if ($stmt->execute()) $msg = "Invoice recorded successfully.";
    else $err = "Failed to add invoice: " . $conn->error;
}

$invoices = $conn->query("SELECT si.*, u.name as created_name FROM supplier_invoice si LEFT JOIN users u ON si.created_by=u.user_id ORDER BY si.invoice_date DESC");
$totalSpend = $conn->query("SELECT COALESCE(SUM(total_amount),0) as t FROM supplier_invoice")->fetch_assoc()['t'];
$monthSpend = $conn->query("SELECT COALESCE(SUM(total_amount),0) as t FROM supplier_invoice WHERE DATE_FORMAT(invoice_date,'%Y-%m')='".date('Y-m')."'")->fetch_assoc()['t'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Invoices — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header flex-between">
            <div>
                <h1>Supplier Invoices</h1>
                <p>Track all raw material delivery costs.</p>
            </div>
            <button class="btn btn-gold" onclick="document.getElementById('addModal').classList.remove('hidden')">+ Record Invoice</button>
        </div>

        <?php if ($msg): ?><div class="alert alert-success">✅ <?= $msg ?></div><?php endif; ?>
        <?php if ($err): ?><div class="alert alert-error">⚠️ <?= $err ?></div><?php endif; ?>

        <div class="stats-grid" style="grid-template-columns:1fr 1fr;">
            <div class="stat-card red">
                <div class="stat-label">Total Expenses (All Time)</div>
                <div class="stat-value">RM <?= number_format($totalSpend,2) ?></div>
            </div>
            <div class="stat-card brown">
                <div class="stat-label">This Month's Expenses</div>
                <div class="stat-value">RM <?= number_format($monthSpend,2) ?></div>
                <div class="stat-sub"><?= date('F Y') ?></div>
            </div>
        </div>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead><tr><th>Invoice No</th><th>Supplier</th><th>Date</th><th>Total (RM)</th><th>Recorded By</th></tr></thead>
                <tbody>
                <?php if ($invoices->num_rows == 0): ?>
                <tr><td colspan="5" style="text-align:center;padding:24px;color:var(--text-light);">No invoices recorded yet.</td></tr>
                <?php else: ?>
                <?php while ($inv = $invoices->fetch_assoc()): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($inv['invoice_no']) ?></strong></td>
                    <td><?= htmlspecialchars($inv['supplier_name']) ?></td>
                    <td><?= date('d/m/Y', strtotime($inv['invoice_date'])) ?></td>
                    <td>RM <?= number_format($inv['total_amount'],2) ?></td>
                    <td><?= htmlspecialchars($inv['created_name'] ?? '-') ?></td>
                </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>

<!-- Add Modal -->
<div class="modal-overlay hidden" id="addModal">
    <div class="modal">
        <button class="modal-close" onclick="document.getElementById('addModal').classList.add('hidden')">×</button>
        <h2>Record Supplier Invoice</h2>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="form-group"><label>Invoice Number</label><input type="text" name="invoice_no" placeholder="INV-2026-001" required></div>
            <div class="form-group"><label>Supplier Name</label><input type="text" name="supplier_name" required></div>
            <div class="form-group"><label>Invoice Date</label><input type="date" name="invoice_date" value="<?= date('Y-m-d') ?>" required></div>
            <div class="form-group"><label>Total Amount (RM)</label><input type="number" name="total_amount" step="0.01" required></div>
            <button type="submit" class="btn btn-gold w-full">Save Invoice</button>
        </form>
    </div>
</div>
</body>
</html>
