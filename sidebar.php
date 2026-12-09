<?php
requireLogin();
$role = $_SESSION['role_id'];
$name = $_SESSION['name'];
$initial = strtoupper(substr($name, 0, 1));
$roleName = ['1'=>'Barista','2'=>'Manager','3'=>'Owner'][$role] ?? 'User';

$current = basename($_SERVER['PHP_SELF']);
?>
<div class="sidebar">
    <div class="sidebar-brand">
        <h2>Sip<span>Track</span></h2>
        <p>Caffeine & Calories</p>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Main</div>
        <a href="dashboard.php" class="nav-item <?= $current=='dashboard.php'?'active':'' ?>">
            <span class="icon">📊</span> Dashboard
        </a>

        <!-- POS — Barista only -->
        <?php if ($role == 1): ?>
        <div class="nav-section-label">Operations</div>
        <a href="pos.php" class="nav-item <?= $current=='pos.php'?'active':'' ?>">
            <span class="icon">🛒</span> Point of Sale
        </a>
        <?php endif; ?>

        <!-- Management — Manager & Owner only -->
        <?php if ($role == 2 || $role == 3): ?>
        <div class="nav-section-label">Management</div>
        <a href="purchase_orders.php" class="nav-item <?= $current=='purchase_orders.php'?'active':'' ?>">
            <span class="icon">🧾</span> Purchase Orders
        </a>
        <a href="inventory.php" class="nav-item <?= $current=='inventory.php'?'active':'' ?>">
            <span class="icon">📦</span> Inventory
        </a>
        <a href="menu.php" class="nav-item <?= $current=='menu.php'?'active':'' ?>">
            <span class="icon">☕</span> Menu & Recipes
        </a>
        <a href="suppliers.php" class="nav-item <?= $current=='suppliers.php'?'active':'' ?>">
            <span class="icon">🚚</span> Supplier Invoices
        </a>
        <?php endif; ?>

        <div class="nav-section-label">Reports</div>
        <a href="transactions.php" class="nav-item <?= $current=='transactions.php'?'active':'' ?>">
            <span class="icon">🧾</span> Transactions
        </a>
        <?php if ( $role == 3): ?>
        <a href="reports.php" class="nav-item <?= $current=='reports.php'?'active':'' ?>">
            <span class="icon">📈</span> Financial Reports
        </a>
        <?php endif; ?>

        <!-- Manage Users REMOVED for ALL roles (Manager & Owner) -->

    </nav>

    <div class="sidebar-user">
        <div class="sidebar-user-info">
            <div class="user-avatar"><?= $initial ?></div>
            <div class="user-meta">
                <div class="name"><?= htmlspecialchars($name) ?></div>
                <div class="role-badge"><?= $roleName ?></div>
            </div>
        </div>
        <form method="POST" action="logout.php">
            <button type="submit" class="logout-btn">⏻ Sign Out</button>
        </form>
    </div>
</div>
