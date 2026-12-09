<?php
require_once 'config.php';
requireLogin();

$role = $_SESSION['role_id'];

// Today's stats
$today = date('Y-m-d');

$rev = $conn->query("SELECT COALESCE(SUM(total_price),0) as total FROM transactions WHERE DATE(transaction_date)='$today' AND status_id=1")->fetch_assoc()['total'];
$txnCount = $conn->query("SELECT COUNT(*) as c FROM transactions WHERE DATE(transaction_date)='$today' AND status_id=1")->fetch_assoc()['c'];
$lowStock = $conn->query("SELECT COUNT(*) as c FROM inventory_stock WHERE remaining_qty <= safety_threshold")->fetch_assoc()['c'];
$totalItems = $conn->query("SELECT COUNT(*) as c FROM menu_items WHERE is_available=1")->fetch_assoc()['c'];

// Monthly revenue (only for Manager/Owner)
$month = date('Y-m');
$monthRev = $conn->query("SELECT COALESCE(SUM(total_price),0) as total FROM transactions WHERE DATE_FORMAT(transaction_date,'%Y-%m')='$month' AND status_id=1")->fetch_assoc()['total'];

// Recent transactions
$recent = $conn->query("SELECT t.*, u.name as barista FROM transactions t JOIN users u ON t.user_id=u.user_id ORDER BY t.transaction_date DESC LIMIT 8");

// Low stock items (only for Manager/Owner)
$lowItems = $conn->query("SELECT * FROM inventory_stock WHERE remaining_qty <= safety_threshold ORDER BY remaining_qty ASC LIMIT 5");

// 7-day chart data
$chartData = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $r = $conn->query("SELECT COALESCE(SUM(total_price),0) as total FROM transactions WHERE DATE(transaction_date)='$d' AND status_id=1")->fetch_assoc()['total'];
    $chartData[] = ['date' => date('D', strtotime($d)), 'revenue' => (float)$r];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Good <?= date('H') < 12 ? 'Morning' : (date('H') < 17 ? 'Afternoon' : 'Evening') ?>, <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?> ☕</h1>
            <p><?= date('l, d F Y') ?> — Here's what's happening today.</p>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <!-- Today's Revenue — visible to ALL roles -->
            <div class="stat-card">
                <div class="stat-label">Today's Revenue</div>
                <div class="stat-value">RM <?= number_format($rev, 2) ?></div>
                <div class="stat-sub"><?= $txnCount ?> transactions today</div>
            </div>

            <!-- Monthly Revenue — HIDDEN for Barista (role 1) -->
            <?php if ($role == 2 || $role == 3): ?>
            <div class="stat-card green">
                <div class="stat-label">Monthly Revenue</div>
                <div class="stat-value">RM <?= number_format($monthRev, 2) ?></div>
                <div class="stat-sub"><?= date('F Y') ?></div>
            </div>
            <?php endif; ?>

            <!-- Low Stock Alerts — HIDDEN for Barista (role 1) -->
            <?php if ($role == 2 || $role == 3): ?>
            <div class="stat-card <?= $lowStock > 0 ? 'red' : 'green' ?>">
                <div class="stat-label">Low Stock Alerts</div>
                <div class="stat-value"><?= $lowStock ?></div>
                <div class="stat-sub"><?= $lowStock > 0 ? 'Items need restocking' : 'All stock levels OK' ?></div>
            </div>
            <?php endif; ?>

            <!-- Active Menu Items — visible to ALL roles -->
            <div class="stat-card brown">
                <div class="stat-label">Active Menu Items</div>
                <div class="stat-value"><?= $totalItems ?></div>
                <div class="stat-sub">Available today</div>
            </div>
        </div>

        <!-- Low Stock Alert Banner — HIDDEN for Barista (role 1) -->
        <?php if ($lowStock > 0 && ($role == 2 || $role == 3)): ?>
        <div class="alert alert-warning">
            ⚠️ <strong><?= $lowStock ?> ingredient(s)</strong> are below the safety threshold. <a href="inventory.php" style="font-weight:700;text-decoration:underline;">View Inventory →</a>
        </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">

            <!-- 7-Day Chart — visible to ALL roles -->
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Revenue — Last 7 Days</span>
                </div>
                <canvas id="revChart" height="140"></canvas>
            </div>

            <!-- Low Stock Items — HIDDEN for Barista (role 1) -->
            <?php if ($role == 2 || $role == 3): ?>
            <div class="card">
                <div class="card-header">
                    <span class="card-title">⚠️ Low Stock Items</span>
                    <a href="inventory.php" class="btn btn-sm btn-outline">View All</a>
                </div>
                <?php if ($lowItems->num_rows == 0): ?>
                    <p style="color:var(--green-ok);text-align:center;padding:20px;">✅ All stock levels are healthy!</p>
                <?php else: ?>
                <div class="table-wrap">
                <table>
                    <thead><tr><th>Ingredient</th><th>Remaining</th><th>Threshold</th></tr></thead>
                    <tbody>
                    <?php while ($item = $lowItems->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($item['ingredient_name']) ?></td>
                        <td class="stock-low"><?= number_format($item['remaining_qty'],1) ?> <?= $item['unit'] ?></td>
                        <td><?= number_format($item['safety_threshold'],1) ?> <?= $item['unit'] ?></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Recent Transactions — visible to ALL roles -->
        <div class="card">
            <div class="card-header">
                <span class="card-title">Recent Transactions</span>
                <a href="transactions.php" class="btn btn-sm btn-outline">View All</a>
            </div>
            <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>TXN #</th><th>Barista</th><th>Amount</th><th>Payment</th><th>Time</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php if ($recent->num_rows == 0): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--text-light);padding:24px;">No transactions yet today.</td></tr>
                <?php else: ?>
                <?php while ($t = $recent->fetch_assoc()): ?>
                <tr>
                    <td><strong><?= $t['transaction_number'] ?></strong></td>
                    <td><?= htmlspecialchars($t['barista']) ?></td>
                    <td>RM <?= number_format($t['total_price'], 2) ?></td>
                    <td><?= $t['payment_type'] ?></td>
                    <td><?= date('h:i A', strtotime($t['transaction_date'])) ?></td>
                    <td><span class="badge badge-green">Completed</span></td>
                </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const chartData = <?= json_encode($chartData) ?>;
const ctx = document.getElementById('revChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: chartData.map(d => d.date),
        datasets: [{
            label: 'Revenue (RM)',
            data: chartData.map(d => d.revenue),
            backgroundColor: '#C8973A',
            borderRadius: 6,
            borderSkipped: false,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { callback: v => 'RM ' + v }
            }
        }
    }
});
</script>
</body>
</html>
