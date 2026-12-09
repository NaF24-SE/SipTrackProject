<?php
require_once 'config.php';
require_once 'purchasing.php';
requireLogin();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);   // DB errors throw exceptions

function redirectWith($type, $msg) {
    $_SESSION['flash'] = [$type, $msg];
    header('Location: orders.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $txn = $_POST['txn'] ?? '';
    try {
        $conn->begin_transaction();

        // Lock the order row so two terminals can't act on it at once
        $q = $conn->prepare("SELECT status_id, total_price FROM transactions WHERE transaction_number = ? FOR UPDATE");
        $q->bind_param('s', $txn);
        $q->execute();
        $order = $q->get_result()->fetch_assoc();
        if (!$order) { throw new Exception('Order not found.'); }
        $status = (int)$order['status_id'];
        $total  = (float)$order['total_price'];

        // ---------- PAY: Reserved -> Paid, and commit the reserved stock ----------
        if (isset($_POST['pay'])) {
            if ($status !== 4) { throw new Exception('This order is not awaiting payment.'); }

            $method = (($_POST['method'] ?? '') === 'QR Code') ? 'QR Code' : 'Cash';
            $ref = null; $change = 0.0;
            if ($method === 'Cash') {
                $paid = round((float)($_POST['amount_paid'] ?? 0), 2);
                if ($paid + 0.001 < $total) {
                    throw new Exception('Cash received is less than the total (RM ' . number_format($total, 2) . ').');
                }
                $change = round($paid - $total, 2);
            } else {
                $ref = trim($_POST['gateway_reference'] ?? '');
                if (!preg_match('/^[A-Za-z0-9]{1,16}$/', $ref)) {
                    throw new Exception('The QR reference must be 1 to 16 letters or numbers.');
                }
                $paid = $total;
            }

            $payId = 'PAY' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 9));   // 12 characters
            $ins = $conn->prepare("INSERT INTO payment (payment_id, transaction_number, payment_method, amount_paid, change_given, gateway_reference) VALUES (?,?,?,?,?,?)");
            $ins->bind_param('sssdds', $payId, $txn, $method, $paid, $change, $ref);
            $ins->execute();

            // Commit the stock: reserved becomes a real deduction
            $r = $conn->prepare("SELECT reservation_id, ingredient_id, reserved_qty FROM stock_reservation WHERE transaction_number = ? AND reservation_status = 'Active' ORDER BY ingredient_id FOR UPDATE");
            $r->bind_param('s', $txn);
            $r->execute();
            $rows = $r->get_result()->fetch_all(MYSQLI_ASSOC);
            if (!$rows) { throw new Exception('No active stock reservation found for this order.'); }

            $upd  = $conn->prepare("UPDATE inventory_stock SET remaining_qty = remaining_qty - ?, reserved_qty = reserved_qty - ? WHERE ingredient_id = ?");
            $mark = $conn->prepare("UPDATE stock_reservation SET reservation_status = 'Committed' WHERE reservation_id = ?");
            foreach ($rows as $x) {
                $upd->bind_param('dds', $x['reserved_qty'], $x['reserved_qty'], $x['ingredient_id']);
                $upd->execute();
                $mark->bind_param('i', $x['reservation_id']);
                $mark->execute();
            }

            $s = $conn->prepare("UPDATE transactions SET status_id = 5, payment_type = ? WHERE transaction_number = ?");
            $s->bind_param('ss', $method, $txn);
            $s->execute();

            // Step 5 (later): check for low stock here and generate a draft purchase order
            $newPOs = generateDraftPurchaseOrders($conn);

$msg = "Payment received for $txn." . ($method === 'Cash' ? ' Change: RM ' . number_format($change, 2) . '.' : '');
if ($newPOs) { $msg .= ' Low stock detected: draft purchase order ' . implode(', ', $newPOs) . ' created.'; }
            $msg = "Payment received for $txn." . ($method === 'Cash' ? ' Change: RM ' . number_format($change, 2) . '.' : '');
        }

        // ---------- ADVANCE: Paid -> Preparing -> Ready -> Completed ----------
        elseif (isset($_POST['advance'])) {
            $next = [5 => 6, 6 => 7, 7 => 1];
            if (!isset($next[$status])) { throw new Exception('This order cannot move forward.'); }
            $s = $conn->prepare("UPDATE transactions SET status_id = ? WHERE transaction_number = ?");
            $s->bind_param('is', $next[$status], $txn);
            $s->execute();
            $msg = "Order $txn updated.";
        }

        // ---------- CANCEL: only before Preparing (Pending, Reserved, Paid) ----------
        elseif (isset($_POST['cancel'])) {
            if (!in_array($status, [2, 4, 5], true)) {
                throw new Exception('Orders can only be cancelled before preparation starts.');
            }
            $r = $conn->prepare("SELECT reservation_id, ingredient_id, reserved_qty, reservation_status FROM stock_reservation WHERE transaction_number = ? AND reservation_status IN ('Active','Committed') ORDER BY ingredient_id FOR UPDATE");
            $r->bind_param('s', $txn);
            $r->execute();
            $rows = $r->get_result()->fetch_all(MYSQLI_ASSOC);

            $release = $conn->prepare("UPDATE inventory_stock SET reserved_qty = reserved_qty - ? WHERE ingredient_id = ?");   // unpaid: just free the hold
            $restore = $conn->prepare("UPDATE inventory_stock SET remaining_qty = remaining_qty + ? WHERE ingredient_id = ?"); // paid: stock was deducted, put it back
            $mark    = $conn->prepare("UPDATE stock_reservation SET reservation_status = 'Released' WHERE reservation_id = ?");
            foreach ($rows as $x) {
                $stmt = ($x['reservation_status'] === 'Active') ? $release : $restore;
                $stmt->bind_param('ds', $x['reserved_qty'], $x['ingredient_id']);
                $stmt->execute();
                $mark->bind_param('i', $x['reservation_id']);
                $mark->execute();
            }
            $s = $conn->prepare("UPDATE transactions SET status_id = 3 WHERE transaction_number = ?");
            $s->bind_param('s', $txn);
            $s->execute();
            $msg = "Order $txn cancelled and its stock released.";
        }
        else { throw new Exception('Unknown action.'); }

        $conn->commit();
        redirectWith('success', $msg);
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        redirectWith('error', 'Something went wrong. Please try again.');
    } catch (Exception $e) {
        $conn->rollback();
        redirectWith('error', $e->getMessage());
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$orders = $conn->query("
    SELECT t.transaction_number, t.total_price, t.payment_type, t.status_id, s.status_name, t.transaction_date,
           GROUP_CONCAT(CONCAT(o.quantity, ' x ', o.item_name, ' (', o.cup_size, ')') SEPARATOR ', ') AS items
    FROM transactions t
    JOIN transaction_status s ON s.status_id = t.status_id
    LEFT JOIN order_items o ON o.transaction_number = t.transaction_number
    WHERE t.status_id IN (4,5,6,7)
    GROUP BY t.transaction_number, t.total_price, t.payment_type, t.status_id, s.status_name, t.transaction_date
    ORDER BY t.transaction_date ASC");
$nextLabel = [5 => 'Start Preparing', 6 => 'Mark Ready', 7 => 'Mark Completed'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Orders — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Active Orders</h1>
            <p>Take payment, update order status, or cancel before preparation starts.</p>
        </div>

        <?php if ($flash): ?>
        <div class="alert <?= $flash[0] === 'success' ? 'alert-success' : 'alert-error' ?>"><?= htmlspecialchars($flash[1]) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="table-wrap">
            <table>
                <thead><tr><th>Order #</th><th>Items</th><th>Total</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php if ($orders->num_rows == 0): ?>
                    <tr><td colspan="5" style="text-align:center;padding:24px;">No active orders.</td></tr>
                <?php else: while ($o = $orders->fetch_assoc()): $st = (int)$o['status_id']; ?>
                <tr>
                    <td><strong><?= $o['transaction_number'] ?></strong><br><small><?= date('h:i A', strtotime($o['transaction_date'])) ?></small></td>
                    <td><?= htmlspecialchars($o['items']) ?></td>
                    <td>RM <?= number_format($o['total_price'], 2) ?></td>
                    <td><span class="badge badge-green"><?= $o['status_name'] ?></span></td>
                    <td>
                    <?php if ($st === 4): ?>
                        <form method="POST" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                            <input type="hidden" name="txn" value="<?= $o['transaction_number'] ?>">
                            <select name="method" onchange="togglePay(this)">
                                <option value="Cash" <?= $o['payment_type'] === 'Cash' ? 'selected' : '' ?>>Cash</option>
                                <option value="QR Code" <?= $o['payment_type'] === 'QR Code' ? 'selected' : '' ?>>QR Code</option>
                            </select>
                            <input class="cash" type="number" step="0.01" min="0" name="amount_paid" placeholder="Cash received" style="width:120px;<?= $o['payment_type'] === 'Cash' ? '' : 'display:none;' ?>">
                            <input class="qr" type="text" name="gateway_reference" maxlength="16" placeholder="QR reference" style="width:140px;<?= $o['payment_type'] === 'Cash' ? 'display:none;' : '' ?>">
                            <button type="submit" name="pay" value="1" class="btn btn-gold btn-sm">Pay</button>
                        </form>
                    <?php elseif (isset($nextLabel[$st])): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="txn" value="<?= $o['transaction_number'] ?>">
                            <button type="submit" name="advance" value="1" class="btn btn-gold btn-sm"><?= $nextLabel[$st] ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if (in_array($st, [4, 5], true)): ?>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Cancel this order and release its stock?');">
                            <input type="hidden" name="txn" value="<?= $o['transaction_number'] ?>">
                            <button type="submit" name="cancel" value="1" class="btn btn-outline btn-sm">Cancel</button>
                        </form>
                    <?php else: ?>
                        <button class="btn btn-outline btn-sm" disabled title="Cannot cancel once preparation has started">Cancel</button>
                    <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </main>
</div>
<script>
function togglePay(sel) {
    const f = sel.closest('form');
    const cash = sel.value === 'Cash';
    f.querySelector('.cash').style.display = cash ? '' : 'none';
    f.querySelector('.qr').style.display   = cash ? 'none' : '';
}
</script>
</body>
</html>