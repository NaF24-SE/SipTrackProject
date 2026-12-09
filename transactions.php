<?php
require_once 'config.php';
requireLogin();

$where = "1=1";
$params = [];
$types  = '';

// Filters
$filterDate = $_GET['date'] ?? '';
$filterPay  = $_GET['payment'] ?? '';

if ($filterDate) { $where .= " AND DATE(t.transaction_date)='$filterDate'"; }
if ($filterPay)  { $where .= " AND t.payment_type='".addslashes($filterPay)."'"; }

// Baristas only see their own
if ($_SESSION['role_id'] == 1) {
    $uid = $_SESSION['user_id'];
    $where .= " AND t.user_id='$uid'";
}

$txns = $conn->query("SELECT t.*, u.name as barista FROM transactions t JOIN users u ON t.user_id=u.user_id WHERE $where ORDER BY t.transaction_date DESC LIMIT 200");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transactions — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Transactions</h1>
            <p>Complete history of all sales transactions.</p>
        </div>

        <!-- Filters -->
        <div class="card" style="padding:16px 24px;">
            <form method="GET" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
                <div class="form-group" style="margin:0;">
                    <label>Filter by Date</label>
                    <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Payment Method</label>
                    <select name="payment">
                        <option value="">All</option>
                        <option value="Cash" <?= $filterPay=='Cash'?'selected':'' ?>>Cash</option>
                        <option value="QR Code" <?= $filterPay=='QR Code'?'selected':'' ?>>QR Code</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-gold">Filter</button>
                <a href="transactions.php" class="btn btn-outline">Clear</a>
            </form>
        </div>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>TXN #</th><th>Barista</th><th>Total (RM)</th><th>Payment</th><th>Date & Time</th><th>Status</th><th>Detail</th></tr>
                </thead>
                <tbody>
                <?php if ($txns->num_rows == 0): ?>
                <tr><td colspan="7" style="text-align:center;padding:24px;color:var(--text-light);">No transactions found.</td></tr>
                <?php else: ?>
                <?php while ($t = $txns->fetch_assoc()): ?>
                <tr>
                    <td><strong><?= $t['transaction_number'] ?></strong></td>
                    <td><?= htmlspecialchars($t['barista']) ?></td>
                    <td>RM <?= number_format($t['total_price'],2) ?></td>
                    <td><?= $t['payment_type'] ?></td>
                    <td><?= date('d/m/Y h:i A', strtotime($t['transaction_date'])) ?></td>
                    <td><span class="badge badge-green">Completed</span></td>
                    <td>
                        <button class="btn btn-sm btn-outline" onclick="viewDetail('<?= $t['transaction_number'] ?>')">View</button>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>

<!-- Detail Modal -->
<div class="modal-overlay hidden" id="detailModal">
    <div class="modal" style="max-width:520px;">
        <button class="modal-close" onclick="document.getElementById('detailModal').classList.add('hidden')">×</button>
        <h2>Transaction Detail</h2>
        <div id="detailContent" style="margin-top:12px;"></div>
    </div>
</div>

<script>
function viewDetail(txn) {
    fetch('txn_detail.php?txn=' + txn)
        .then(r => r.json())
        .then(data => {
            let html = `<div class="receipt">
                <div class="receipt-header">
                    <h3>SipTrack</h3>
                    <p>Caffeine & Calories</p>
                    <p>${data.date}</p>
                    <p>TXN: ${data.txn}</p>
                </div>
                <div class="receipt-divider"></div>`;
            data.items.forEach(i => {
                html += `<div class="receipt-row"><span>${i.item_name} (${i.cup_size}) x${i.quantity}</span><span>RM${parseFloat(i.subtotal).toFixed(2)}</span></div>`;
                if (i.add_on_selection && i.add_on_selection !== 'None') {
                    html += `<div class="receipt-row" style="color:#888;font-size:0.8rem;"><span>  + ${i.add_on_selection}</span></div>`;
                }
            });
            html += `<div class="receipt-divider"></div>
                <div class="receipt-row receipt-total"><span>TOTAL</span><span>RM${parseFloat(data.total).toFixed(2)}</span></div>
                <div class="receipt-row"><span>Payment</span><span>${data.payment}</span></div>
                <div class="receipt-divider"></div>
                <p style="text-align:center;font-size:0.75rem;margin-top:8px;">Thank you for your purchase!</p>
            </div>`;
            document.getElementById('detailContent').innerHTML = html;
            document.getElementById('detailModal').classList.remove('hidden');
        });
}
</script>
</body>
</html>
