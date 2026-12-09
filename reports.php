<?php
require_once 'config.php';
requireLogin();
if ($_SESSION['role_id'] == 1) { header('Location: dashboard.php'); exit; }

$month = $_GET['month'] ?? date('Y-m');
$startDate = $month . '-01';
$endDate   = date('Y-m-t', strtotime($startDate));

// Revenue from transactions
$revenue = $conn->query("SELECT COALESCE(SUM(total_price),0) as t FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1")->fetch_assoc()['t'];

// Expenses from supplier invoices
$expenses = $conn->query("SELECT COALESCE(SUM(total_amount),0) as t FROM supplier_invoice WHERE invoice_date BETWEEN '$startDate' AND '$endDate'")->fetch_assoc()['t'];

$netProfit = $revenue - $expenses;

// Daily breakdown
$daily = $conn->query("SELECT DATE(transaction_date) as day, COUNT(*) as txns, SUM(total_price) as rev FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1 GROUP BY day ORDER BY day");

//Monthly breakdown
$monthly = $conn->query("SELECT DATE_FORMAT(transaction_date, '%Y-%m') as month, COUNT(*) as txns, SUM(total_price) as rev FROM transactions WHERE status_id=1 GROUP BY month ORDER BY month DESC");

//Annual breakdown
$annual = $conn->query("SELECT DATE_FORMAT(transaction_date, '%Y') as year, COUNT(*) as txns, SUM(total_price) as rev FROM transactions WHERE status_id=1 GROUP BY year ORDER BY year DESC");
// Top items
$topItems = $conn->query("SELECT oi.item_name, SUM(oi.quantity) as total_sold, SUM(oi.subtotal) as revenue FROM order_items oi JOIN transactions t ON oi.transaction_number=t.transaction_number WHERE DATE(t.transaction_date) BETWEEN '$startDate' AND '$endDate' AND t.status_id=1 GROUP BY oi.item_name ORDER BY total_sold DESC LIMIT 8");

// Payment method split
$payBreak = $conn->query("SELECT payment_type, COUNT(*) as cnt, SUM(total_price) as total FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1 GROUP BY payment_type");

// Chart data (daily revenue)
$chartDays = []; $chartRev = [];
$conn->query("SELECT DATE(transaction_date) as day, COALESCE(SUM(total_price),0) as rev FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1 GROUP BY day ORDER BY day")->fetch_all(MYSQLI_ASSOC);
$dailyChart = $conn->query("SELECT DATE(transaction_date) as day, COALESCE(SUM(total_price),0) as rev FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1 GROUP BY day ORDER BY day")->fetch_all(MYSQLI_ASSOC);
$annualChart = $conn->query("SELECT DATE_FORMAT(transaction_date, '%Y') as year, COALESCE(SUM(total_price),0) as rev FROM transactions WHERE status_id=1 GROUP BY year ORDER BY year")->fetch_all(MYSQLI_ASSOC);
$monthlyChart = $conn->query("SELECT DATE_FORMAT(transaction_date, '%Y-%m') as month, COALESCE(SUM(total_price),0) as rev FROM transactions WHERE status_id=1 GROUP BY month ORDER BY month")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Reports — SipTrack</title>
    <link rel="stylesheet" href="style.css">
    <style>
    @media print {
        .sidebar, .no-print { display: none !important; }
        .main-content { margin-left: 0 !important; }
    }
    </style>
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header flex-between">
            <div>
                <h1>Financial Reports</h1>
                <p>Audit-ready financial summaries for <?= date('F Y', strtotime($startDate)) ?>.</p>
            </div>
            <div style="display:flex;gap:10px;" class="no-print">
                <form method="GET" style="display:flex;gap:8px;align-items:center;">
                    <input type="month" name="month" value="<?= $month ?>" style="padding:8px 12px;border:1.5px solid var(--cream-dark);border-radius:8px;font-family:inherit;">
                    <button type="submit" class="btn btn-gold">View</button>
                </form>
                <button onclick="window.print()" class="btn btn-outline">🖨️ Print / PDF</button>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="stats-grid">
            <div class="stat-card green">
                <div class="stat-label">Total Revenue</div>
                <div class="stat-value">RM <?= number_format($revenue,2) ?></div>
                <div class="stat-sub">Sales from transactions</div>
            </div>
            <div class="stat-card red">
                <div class="stat-label">Total Expenses</div>
                <div class="stat-value">RM <?= number_format($expenses,2) ?></div>
                <div class="stat-sub">Supplier invoices</div>
            </div>
            <div class="stat-card <?= $netProfit >= 0 ? 'green' : 'red' ?>">
                <div class="stat-label">Net Profit</div>
                <div class="stat-value">RM <?= number_format($netProfit,2) ?></div>
                <div class="stat-sub"><?= $netProfit >= 0 ? '📈 Profit' : '📉 Loss' ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Profit Margin</div>
                <div class="stat-value"><?= $revenue > 0 ? number_format(($netProfit/$revenue)*100,1) : '0' ?>%</div>
                <div class="stat-sub">Net / Revenue</div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1.5fr 1fr;gap:24px;">
            <!-- Revenue Chart -->
            <div class="card">
                <div class="card-header"><span class="card-title">Annual Revenue Trend</span></div>
                <canvas id="annualChart" height="120"></canvas>
            </div>

            <div class="card">
                <div class="card-header"><span class="card-title">Monthly Revenue Trend</span></div>
                <div class="table-wrap">
                <table>
                    <thead><tr><th>Month</th><th>Transactions</th><th>Revenue (RM)</th></tr></thead>
                    <tbody>
                    <?php while ($m = $monthly->fetch_assoc()): ?>
                    <tr>
                        <td><?= date('F Y', strtotime($m['month'].'-01')) ?></td>
                        <td><?= $m['txns'] ?></td>
                        <td>RM <?= number_format($m['rev'],2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><span class="card-title">Daily Revenue Trend</span></div>
                <canvas id="dailyChart" height="120"></canvas>
            </div>

            <!-- Top Items -->
            <div class="card">
                <div class="card-header"><span class="card-title">Top Selling Items</span></div>
                <div class="table-wrap">
                <table>
                    <thead><tr><th>Item</th><th>Sold</th><th>Revenue</th></tr></thead>
                    <tbody>
                    <?php while ($item = $topItems->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($item['item_name']) ?></td>
                        <td><?= $item['total_sold'] ?></td>
                        <td>RM <?= number_format($item['revenue'],2) ?></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <!-- Payment Breakdown -->
        <div class="card">
            <div class="card-header"><span class="card-title">Payment Method Breakdown</span></div>
            <div class="table-wrap">
            <table>
                <thead><tr><th>Payment Method</th><th>Transactions</th><th>Total (RM)</th><th>Share</th></tr></thead>
                <tbody>
                <?php
                $totalTxns = $conn->query("SELECT COUNT(*) as c FROM transactions WHERE DATE(transaction_date) BETWEEN '$startDate' AND '$endDate' AND status_id=1")->fetch_assoc()['c'];
                while ($p = $payBreak->fetch_assoc()): ?>
                <tr>
                    <td><?= $p['payment_type'] ?></td>
                    <td><?= $p['cnt'] ?></td>
                    <td>RM <?= number_format($p['total'],2) ?></td>
                    <td><?= $totalTxns > 0 ? number_format(($p['cnt']/$totalTxns)*100,1) : 0 ?>%</td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>
        </div>

        <!-- Daily Breakdown Table -->
        <div class="card">
            <div class="card-header"><span class="card-title">Daily Breakdown — <?= date('F Y', strtotime($startDate)) ?></span></div>
            <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Transactions</th><th>Revenue (RM)</th></tr></thead>
                <tbody>
                <?php while ($d = $daily->fetch_assoc()): ?>
                <tr>
                    <td><?= date('d/m/Y (l)', strtotime($d['day'])) ?></td>
                    <td><?= $d['txns'] ?></td>
                    <td>RM <?= number_format($d['rev'],2) ?></td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const dc = <?= json_encode($annualChart) ?>;
new Chart(document.getElementById('annualChart').getContext('2d'), {
    type: 'line',
    data: {
        labels: dc.map(d => d.year),
        datasets: [{
            label: 'Revenue (RM)',
            data: dc.map(d => parseFloat(d.rev)),
            borderColor: '#C8973A',
            backgroundColor: 'rgba(200,151,58,0.08)',
            borderWidth: 2,
            pointBackgroundColor: '#C8973A',
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => 'RM' + v } } }
    }
});

const dc_2 = <?= json_encode($dailyChart) ?>;
new Chart(document.getElementById('dailyChart').getContext('2d'), {
    type: 'line',
    data: {
        labels: dc_2.map(d => d.day),
        datasets: [{
            label: 'Revenue (RM)',
            data: dc_2.map(d => parseFloat(d.rev)),
            borderColor: '#C8973A',
            backgroundColor: 'rgba(200,151,58,0.08)',
            borderWidth: 2,
            pointBackgroundColor: '#C8973A',
            tension: 0.3,
            fill: true
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => 'RM' + v } } }
    }
});
</script>
</body>
</html>
