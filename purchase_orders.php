<?php
require_once 'config.php';
requireLogin();
if (!in_array((int)$_SESSION['role_id'], [2, 3], true)) {
    header('Location: dashboard.php'); exit;
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function flashRedirect($type, $msg) {
    $_SESSION['flash'] = [$type, $msg];
    header('Location:purchase_orders.php');
    exit;
}
function audit($conn, $userId, $type, $data) {
    $a = $conn->prepare("INSERT INTO audit_log (user_id, action_type, affected_data) VALUES (?,?,?)");
    $a->bind_param('sss', $userId, $type, $data);
    $a->execute();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $poId   = $_POST['po_id'] ?? '';
    $userId = $_SESSION['user_id'];
    try {
        $conn->begin_transaction();

        $q = $conn->prepare("SELECT po_status FROM purchase_order WHERE po_id = ? FOR UPDATE");
        $q->bind_param('s', $poId);
        $q->execute();
        $po = $q->get_result()->fetch_assoc();
        if (!$po) { throw new Exception('Purchase order not found.'); }
        $status = $po['po_status'];

        if (isset($_POST['approve'])) {
            if ($status !== 'Draft') { throw new Exception('Only a draft can be approved.'); }
            $s = $conn->prepare("UPDATE purchase_order SET po_status='Approved', approved_by=? WHERE po_id=?");
            $s->bind_param('ss', $userId, $poId);
            $s->execute();
            audit($conn, $userId, 'PO Approved', $poId);
            $msg = "$poId approved.";
        }
        elseif (isset($_POST['order'])) {
            if ($status !== 'Approved') { throw new Exception('Only an approved order can be sent to the supplier.'); }
            $s = $conn->prepare("UPDATE purchase_order SET po_status='Ordered' WHERE po_id=?");
            $s->bind_param('s', $poId);
            $s->execute();
            audit($conn, $userId, 'PO Ordered', $poId);
            $msg = "$poId marked as ordered.";
        }
        elseif (isset($_POST['cancel'])) {
            if (!in_array($status, ['Draft', 'Approved', 'Ordered'], true)) { throw new Exception('This order can no longer be cancelled.'); }
            $s = $conn->prepare("UPDATE purchase_order SET po_status='Cancelled' WHERE po_id=?");
            $s->bind_param('s', $poId);
            $s->execute();
            audit($conn, $userId, 'PO Cancelled', $poId);
            $msg = "$poId cancelled.";
        }
        elseif (isset($_POST['receive'])) {
            if ($status !== 'Ordered') { throw new Exception('Only an ordered purchase order can be received.'); }
            $invoice = trim($_POST['invoice_ref'] ?? '');
            if ($invoice === '' || strlen($invoice) > 20) {
                throw new Exception('Enter the supplier invoice number (up to 20 characters).');
            }

            $l = $conn->prepare("SELECT p.po_item_id, p.ingredient_id, i.pack_size
                     FROM po_item p JOIN inventory_stock i ON i.ingredient_id = p.ingredient_id
                     WHERE p.po_id = ? ORDER BY p.ingredient_id");
            $l->bind_param('s', $poId);
            $l->execute();
            $lines = $l->get_result()->fetch_all(MYSQLI_ASSOC);

            $sel     = $conn->prepare("SELECT remaining_qty, supplier_unit_cost FROM inventory_stock WHERE ingredient_id = ? FOR UPDATE");
            $updIng  = $conn->prepare("UPDATE inventory_stock SET remaining_qty = ?, supplier_unit_cost = ?, last_invoice_ref = ? WHERE ingredient_id = ?");
            $updLine = $conn->prepare("UPDATE po_item SET qty_received = ?, unit_cost = ? WHERE po_item_id = ?");
            $invoiceTotal = 0.0;

            foreach ($lines as $ln) {
foreach ($lines as $ln) {
    $id       = (int)$ln['po_item_id'];
    $packSize = max(0.01, (float)$ln['pack_size']);
    $packs    = (int)($_POST['packs'][$id] ?? 0);                    // whole packs delivered
    $packCost = round((float)($_POST['pack_cost'][$id] ?? 0), 2);    // price per pack (RM)
    if ($packs < 0 || $packCost < 0) { throw new Exception('Packs and costs cannot be negative.'); }
    $recv = round($packs * $packSize, 2);                            // stock units (ml / g)
    $cost = round($packCost / $packSize, 4);  }

                $sel->bind_param('s', $ln['ingredient_id']);
                $sel->execute();
                $ing = $sel->get_result()->fetch_assoc();
                $rem = (float)$ing['remaining_qty'];
                $avg = (float)$ing['supplier_unit_cost'];

                // Average cost uses the OLD stock, so it is calculated before adding the delivery
                if ($recv > 0) {
                    $newAvg = round(($rem * $avg + $recv * $cost) / ($rem + $recv), 4);
                    $newRem = $rem + $recv;
                } else {
                    $newAvg = $avg;
                    $newRem = $rem;
                }
                $updIng->bind_param('ddss', $newRem, $newAvg, $invoice, $ln['ingredient_id']);
                $updIng->execute();
                $updLine->bind_param('ddi', $recv, $cost, $id);
                $updLine->execute();
                $invoiceTotal += $recv * $cost;
            }

            $s = $conn->prepare("UPDATE purchase_order SET po_status='Received', received_date=NOW(), invoice_ref=? WHERE po_id=?");
            $s->bind_param('ss', $invoice, $poId);
            $s->execute();

            // Keep the existing expense records (supplier_invoice) in step, so reports still see the cost
            $total = round($invoiceTotal, 2);
            $si = $conn->prepare("INSERT INTO supplier_invoice (invoice_no, supplier_name, invoice_date, total_amount, created_by)
                                  SELECT ?, s.supplier_name, CURDATE(), ?, ? FROM purchase_order o JOIN supplier s ON s.supplier_id = o.supplier_id WHERE o.po_id = ?");
            $si->bind_param('sdss', $invoice, $total, $userId, $poId);
            $si->execute();

            audit($conn, $userId, 'PO Received', "$poId invoice $invoice");
            $msg = "$poId received. Stock and average costs updated.";
        }
        else { throw new Exception('Unknown action.'); }

        $conn->commit();
        flashRedirect('success', $msg);
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        flashRedirect('error', $e->getCode() == 1062 ? 'That invoice number has already been recorded.' : 'Something went wrong. Please try again.');
    } catch (Exception $e) {
        $conn->rollback();
        flashRedirect('error', $e->getMessage());
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pos = $conn->query("SELECT o.*, s.supplier_name, u.name AS creator
                     FROM purchase_order o
                     JOIN supplier s ON s.supplier_id = o.supplier_id
                     JOIN users u ON u.user_id = o.created_by
                     ORDER BY FIELD(o.po_status,'Draft','Approved','Ordered','Received','Cancelled'), o.created_date DESC")->fetch_all(MYSQLI_ASSOC);
$lines = [];
$res = $conn->query("SELECT p.*, i.ingredient_name, i.unit, i.pack_size, i.pack_label FROM po_item p JOIN inventory_stock i ON i.ingredient_id = p.ingredient_id ORDER BY i.ingredient_name");
while ($l = $res->fetch_assoc()) { $lines[$l['po_id']][] = $l; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Orders — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Purchase Orders</h1>
            <p>Restocking drafts are created automatically when an ingredient runs low. Approve, order and receive them here.</p>
        </div>

        <?php if ($flash): ?>
        <div class="alert <?= $flash[0] === 'success' ? 'alert-success' : 'alert-error' ?>"><?= htmlspecialchars($flash[1]) ?></div>
        <?php endif; ?>

        <?php if (!$pos): ?>
        <div class="card"><p style="padding:20px;text-align:center;">No purchase orders yet.</p></div>
        <?php endif; ?>

        <?php foreach ($pos as $o): $st = $o['po_status']; $pl = $lines[$o['po_id']] ?? []; ?>
        <div class="card" style="margin-bottom:18px;">
            <div class="card-header">
                <span class="card-title"><?= $o['po_id'] ?> — <?= htmlspecialchars($o['supplier_name']) ?></span>
                <span class="badge badge-green"><?= $st ?></span>
            </div>
            <p style="font-size:0.85rem;margin:0 0 10px;">
                Created <?= date('d M Y, h:i A', strtotime($o['created_date'])) ?> by <?= htmlspecialchars($o['creator']) ?>
                <?php if ($o['invoice_ref']): ?> · Invoice <?= htmlspecialchars($o['invoice_ref']) ?><?php endif; ?>
            </p>

            <?php if ($st === 'Ordered'): ?>
            <form method="POST">
                <input type="hidden" name="po_id" value="<?= $o['po_id'] ?>">
            <?php endif; ?>

            <div class="table-wrap">
            <table>
                <thead><tr><th>Ingredient</th><th>Ordered</th><th>Unit cost (RM)</th><th>Received</th></tr></thead>
                <tbody>
                <?php foreach ($pl as $x):
    $ps    = max(0.01, (float)$x['pack_size']);
    $fmt   = fn($n) => rtrim(rtrim(number_format($n, 2), '0'), '.');
    $ordPk = $x['qty_ordered'] / $ps;
?>
<tr>
    <td><?= htmlspecialchars($x['ingredient_name']) ?></td>
    <td><?= $fmt($ordPk) ?> × <?= htmlspecialchars($x['pack_label']) ?> (<?= $fmt($x['qty_ordered']) ?> <?= $x['unit'] ?>)</td>
    <?php if ($st === 'Ordered'): ?>
    <td><input type="number" step="0.01" min="0" name="pack_cost[<?= $x['po_item_id'] ?>]" value="<?= number_format($x['unit_cost'] * $ps, 2, '.', '') ?>" style="width:110px;"></td>
    <td><input type="number" step="1" min="0" name="packs[<?= $x['po_item_id'] ?>]" value="<?= (int)round($ordPk) ?>" style="width:90px;"> <?= htmlspecialchars($x['pack_label']) ?>(s)</td>
    <?php else: ?>
    <td><?= number_format($x['unit_cost'] * $ps, 2) ?></td>
    <td><?= $x['qty_received'] !== null ? $fmt($x['qty_received'] / $ps) . ' × ' . htmlspecialchars($x['pack_label']) . ' (' . $fmt($x['qty_received']) . ' ' . $x['unit'] . ')' : '—' ?></td>
    <?php endif; ?>
</tr>
<?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php if ($st === 'Ordered'): ?>
                <div style="display:flex;gap:8px;align-items:center;margin-top:10px;flex-wrap:wrap;">
                    <input type="text" name="invoice_ref" maxlength="20" placeholder="Supplier invoice no." required style="width:190px;">
                    <button type="submit" name="receive" value="1" class="btn btn-gold btn-sm">Receive Delivery</button>
                    <button type="submit" name="cancel" value="1" class="btn btn-outline btn-sm" formnovalidate onclick="return confirm('Cancel this purchase order?');">Cancel</button>
                </div>
            </form>
            <?php elseif (in_array($st, ['Draft', 'Approved'], true)): ?>
            <form method="POST" style="display:flex;gap:8px;margin-top:10px;">
                <input type="hidden" name="po_id" value="<?= $o['po_id'] ?>">
                <?php if ($st === 'Draft'): ?>
                    <button type="submit" name="approve" value="1" class="btn btn-gold btn-sm">Approve</button>
                <?php else: ?>
                    <button type="submit" name="order" value="1" class="btn btn-gold btn-sm">Mark as Ordered</button>
                <?php endif; ?>
                <button type="submit" name="cancel" value="1" class="btn btn-outline btn-sm" onclick="return confirm('Cancel this purchase order?');">Cancel</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </main>
</div>
</body>
</html>