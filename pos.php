<?php
require_once 'config.php';
requireLogin();
if ($_SESSION['role_id'] != 1) {
    header('Location: dashboard.php'); exit;
}

// Handle checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);  // DB errors now throw exceptions
    $items   = json_decode($_POST['cart_items'], true);
    $payment = $_POST['payment_type'];
    $userId  = $_SESSION['user_id'];

    if (!empty($items)) {
        $conn->begin_transaction();
        try {
            // 1. Rebuild every line from the database (never trust browser prices)
            $lines = [];
            $need  = [];      // ingredient_id => total quantity the whole order needs
            $total = 0;

            foreach ($items as $it) {
                $itemId  = (int)$it['item_id'];
                $qty     = max(1, (int)$it['qty']);
                $size    = ($it['size'] === '16oz') ? '16oz' : '12oz';
                $addOnId = $it['addon_id'] ?? '';

                $m = $conn->query("SELECT item_name, price_12oz, price_16oz FROM menu_items WHERE item_id = $itemId")->fetch_assoc();
                if (!$m) { throw new Exception('A menu item in the cart no longer exists.'); }
                $price = ($size === '12oz') ? (float)$m['price_12oz'] : (float)$m['price_16oz'];

                $addOn = null;
                if ($addOnId !== '') {
                    $s = $conn->prepare("SELECT add_on_id, add_on_name, extra_price, ingredient_id, qty_used FROM add_on WHERE add_on_id = ?");
                    $s->bind_param('s', $addOnId);
                    $s->execute();
                    $addOn = $s->get_result()->fetch_assoc();
                    if (!$addOn) { throw new Exception('An add-on in the cart no longer exists.'); }
                    $price += (float)$addOn['extra_price'];
                    $need[$addOn['ingredient_id']] = ($need[$addOn['ingredient_id']] ?? 0) + $addOn['qty_used'] * $qty;
                }

                $col = ($size === '12oz') ? 'qty_12oz' : 'qty_16oz';   // safe: chosen here, not by the browser
                $rf  = $conn->query("SELECT ingredient_id, $col AS qty FROM recipe_formula WHERE item_id = $itemId");
                while ($r = $rf->fetch_assoc()) {
                    $need[$r['ingredient_id']] = ($need[$r['ingredient_id']] ?? 0) + $r['qty'] * $qty;
                }

                $total  += $price * $qty;
                $lines[] = ['item_id' => $itemId, 'name' => $m['item_name'], 'size' => $size,
                            'price' => $price, 'qty' => $qty, 'addOn' => $addOn];
            }

            // 2. Lock the ingredient rows and check AVAILABLE stock (remaining - reserved)
            ksort($need);   // same lock order every time, avoids deadlocks
            $short = [];
            $chk = $conn->prepare("SELECT ingredient_name, remaining_qty - reserved_qty AS available FROM inventory_stock WHERE ingredient_id = ? FOR UPDATE");
            foreach ($need as $ingId => $qtyNeeded) {
                $chk->bind_param('s', $ingId);
                $chk->execute();
                $row = $chk->get_result()->fetch_assoc();
                if (!$row || (float)$row['available'] < $qtyNeeded) {
                    $short[] = $row['ingredient_name'] ?? $ingId;
                }
            }
            if ($short) { throw new Exception('Insufficient stock for: ' . implode(', ', $short)); }

            // 3. Create the order as Pending (status 2), with a unique number
            do {
                $txnNum = 'TXN' . date('ymd') . str_pad(rand(1,999), 3, '0', STR_PAD_LEFT);
                $dup = $conn->prepare("SELECT 1 FROM transactions WHERE transaction_number = ?");
                $dup->bind_param('s', $txnNum);
                $dup->execute();
                $exists = $dup->get_result()->num_rows > 0;
            } while ($exists);

            $stmt = $conn->prepare("INSERT INTO transactions (transaction_number, user_id, status_id, total_price, payment_type) VALUES (?,?,2,?,?)");
            $stmt->bind_param('ssds', $txnNum, $userId, $total, $payment);
            $stmt->execute();

            // 4. Order lines and their add-ons
            $ins   = $conn->prepare("INSERT INTO order_items (transaction_number, item_id, item_name, cup_size, add_on_selection, unit_price, quantity, subtotal) VALUES (?,?,?,?,?,?,?,?)");
            $insAO = $conn->prepare("INSERT INTO order_item_add_on (order_item_id, add_on_id, quantity, price_charged) VALUES (?,?,?,?)");
            foreach ($lines as $l) {
                $addOnName = $l['addOn']['add_on_name'] ?? 'None';
                $sub = $l['price'] * $l['qty'];
                $ins->bind_param('sisssdid', $txnNum, $l['item_id'], $l['name'], $l['size'], $addOnName, $l['price'], $l['qty'], $sub);
                $ins->execute();
                if ($l['addOn']) {
                    $orderItemId = $ins->insert_id;
                    $aoId    = $l['addOn']['add_on_id'];
                    $aoPrice = (float)$l['addOn']['extra_price'];
                    $insAO->bind_param('isid', $orderItemId, $aoId, $l['qty'], $aoPrice);
                    $insAO->execute();
                }
            }

            // 5. Reserve the stock: one reservation row per ingredient, and raise reserved_qty
            $insRes = $conn->prepare("INSERT INTO stock_reservation (transaction_number, ingredient_id, reserved_qty) VALUES (?,?,?)");
            $updIng = $conn->prepare("UPDATE inventory_stock SET reserved_qty = reserved_qty + ? WHERE ingredient_id = ?");
            foreach ($need as $ingId => $qtyNeeded) {
                $insRes->bind_param('ssd', $txnNum, $ingId, $qtyNeeded);
                $insRes->execute();
                $updIng->bind_param('ds', $qtyNeeded, $ingId);
                $updIng->execute();
            }

            // 6. Pending -> Reserved (status 4)
            $conn->query("UPDATE transactions SET status_id = 4 WHERE transaction_number = '$txnNum'");

            $conn->commit();
          header('Location: orders.php?new=' . urlencode($txnNum));
            exit;
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $error = 'Order failed. Please try again.';
        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();   // e.g. "Insufficient stock for: Full Cream Milk"
        }
    }
}

// Load menu
$menuItems = $conn->query("SELECT * FROM menu_items WHERE is_available=1 ORDER BY category, item_name");
$menu = [];
while ($m = $menuItems->fetch_assoc()) {
    $menu[$m['category']][] = $m;
}

$addonRows = [];
$res = $conn->query("SELECT add_on_id, add_on_name, extra_price FROM add_on ORDER BY add_on_name");
while ($a = $res->fetch_assoc()) { $addonRows[] = $a; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale — SipTrack</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <h1>Point of Sale</h1>
            <p>Log customer orders and process payments.</p>
        </div>

        <div class="pos-layout">
            <!-- Menu Panel -->
            <div>
                <!-- Category Tabs -->
                <div class="cat-tabs" id="catTabs">
                    <div class="cat-tab active" onclick="filterCat('all',this)">All</div>
                    <?php foreach (array_keys($menu) as $cat): ?>
                    <div class="cat-tab" onclick="filterCat('<?= htmlspecialchars($cat) ?>',this)"><?= htmlspecialchars($cat) ?></div>
                    <?php endforeach; ?>
                </div>

                <div class="menu-grid" id="menuGrid">
                    <?php foreach ($menu as $cat => $items): ?>
                    <?php foreach ($items as $item): ?>
                    <div class="menu-item-card" data-cat="<?= htmlspecialchars($cat) ?>"
                         onclick="openItemModal(<?= $item['item_id'] ?>, '<?= addslashes($item['item_name']) ?>', <?= $item['price_12oz'] ?>, <?= $item['price_16oz'] ?>)">
                        <div class="item-name"><?= htmlspecialchars($item['item_name']) ?></div>
                        <div class="item-price">12oz RM<?= number_format($item['price_12oz'],2) ?> / 16oz RM<?= number_format($item['price_16oz'],2) ?></div>
                        <div style="margin-top:6px;font-size:0.72rem;color:var(--text-light)"><?= $cat ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Cart Panel -->
            <div class="cart-panel">
                <div class="cart-header">🛒 Order Summary <span id="cartCount" style="color:var(--gold);font-size:0.85rem;"></span></div>
                <div class="cart-items" id="cartItems">
                    <p id="cartEmpty" style="color:var(--text-light);font-size:0.85rem;text-align:center;padding:20px;">Add items to start an order</p>
                </div>
                <div class="cart-total">
                    <div class="cart-total-row"><span>Subtotal</span><span id="subtotalVal">RM 0.00</span></div>
                    <div class="cart-total-row grand"><span>TOTAL</span><span id="totalVal">RM 0.00</span></div>
                </div>
                <form method="POST" class="cart-actions" id="checkoutForm">
                    <input type="hidden" name="cart_items" id="cartItemsInput">
                    <input type="hidden" name="total" id="totalInput">
                    <input type="hidden" name="checkout" value="1">
                    <div class="form-group">
                        <label>Payment Method</label>
                        <select name="payment_type" required>
                            <option value="Cash">💵 Cash</option>
                            <option value="QR Code">📱 QR Code</option>
                        </select>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="button" onclick="clearCart()" class="btn btn-outline w-full btn-sm">Clear</button>
                        <button type="submit" class="btn btn-gold w-full" id="checkoutBtn" disabled>Pay</button>
                        
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<!-- Item Modal -->
<div class="modal-overlay hidden" id="itemModal">
    <div class="modal">
        <button class="modal-close" onclick="closeModal()">×</button>
        <h2 id="modalItemName">Item Name</h2>
        <div class="form-group">
            <label>Size</label>
            <select id="sizeSelect">
                <option value="12oz">12oz</option>
                <option value="16oz">16oz</option>
            </select>
        </div>
        <div class="form-group">
            <label>Add-on</label>
           <select id="addonSelect">
    <option value="" data-price="0" data-name="None">None</option>
    <?php foreach ($addonRows as $a): ?>
    <option value="<?= $a['add_on_id'] ?>" data-price="<?= $a['extra_price'] ?>" data-name="<?= htmlspecialchars($a['add_on_name']) ?>">
        <?= htmlspecialchars($a['add_on_name']) ?> (+RM<?= number_format($a['extra_price'], 2) ?>)
    </option>
    <?php endforeach; ?>
</select>
        </div>
        <div class="form-group">
            <label>Quantity</label>
            <input type="number" id="qtyInput" value="1" min="1" max="20">
        </div>
        <p style="font-size:0.9rem;color:var(--text-mid);margin-bottom:14px;">Price: <strong id="modalPrice">RM 0.00</strong></p>
        <button class="btn btn-gold w-full" onclick="addToCart()">Add to Order</button>
    </div>
</div>

<script>
let cart = [];
let currentItem = {};


function filterCat(cat, el) {
    document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
    el.classList.add('active');
    document.querySelectorAll('.menu-item-card').forEach(c => {
        c.style.display = (cat === 'all' || c.dataset.cat === cat) ? '' : 'none';
    });
}

function openItemModal(id, name, p12, p16) {
    currentItem = { id, name, p12: parseFloat(p12), p16: parseFloat(p16) };
    document.getElementById('modalItemName').textContent = name;
    document.getElementById('qtyInput').value = 1;
    document.getElementById('sizeSelect').value = '12oz';
    document.getElementById('addonSelect').value = '';
    updateModalPrice();
    document.getElementById('itemModal').classList.remove('hidden');
}

function closeModal() { document.getElementById('itemModal').classList.add('hidden'); }

function updateModalPrice() {
    const size = document.getElementById('sizeSelect').value;
    const base = size === '12oz' ? currentItem.p12 : currentItem.p16;
    const addon = document.getElementById('addonSelect');
    const ap = parseFloat(addon.options[addon.selectedIndex].dataset.price) || 0;
    const qty = parseInt(document.getElementById('qtyInput').value) || 1;
    document.getElementById('modalPrice').textContent = 'RM ' + ((base + ap) * qty).toFixed(2);
}

document.getElementById('sizeSelect').addEventListener('change', updateModalPrice);
document.getElementById('addonSelect').addEventListener('change', updateModalPrice);
document.getElementById('qtyInput').addEventListener('input', updateModalPrice);

function addToCart() {
const size    = document.getElementById('sizeSelect').value;
const base    = size === '12oz' ? currentItem.p12 : currentItem.p16;
const addonEl = document.getElementById('addonSelect');
const addonId = addonEl.value;                                   // '' means no add-on
const addon   = addonEl.options[addonEl.selectedIndex].dataset.name;   // 'None' or the name
const ap      = parseFloat(addonEl.options[addonEl.selectedIndex].dataset.price) || 0;
const qty     = parseInt(document.getElementById('qtyInput').value) || 1;
const price   = base + ap;

const existing = cart.find(c => c.item_id == currentItem.id && c.size === size && c.addon_id === addonId);
if (existing) {
    existing.qty += qty;
} else {
    cart.push({ item_id: currentItem.id, name: currentItem.name, size, addon, addon_id: addonId, price, qty });
}

    renderCart();
    closeModal();
}

function removeFromCart(idx) {
    cart.splice(idx, 1);
    renderCart();
}

function clearCart() {
    cart = [];
    renderCart();
}

function renderCart() {
    const container = document.getElementById('cartItems');
    const empty     = document.getElementById('cartEmpty');
    const btn       = document.getElementById('checkoutBtn');

    if (cart.length === 0) {
        container.innerHTML = '<p id="cartEmpty" style="color:var(--text-light);font-size:0.85rem;text-align:center;padding:20px;">Add items to start an order</p>';
        btn.disabled = true;
        document.getElementById('subtotalVal').textContent = 'RM 0.00';
        document.getElementById('totalVal').textContent = 'RM 0.00';
        document.getElementById('cartCount').textContent = '';
        return;
    }

    let html = '';
    let total = 0;
    cart.forEach((item, i) => {
        const sub = item.price * item.qty;
        total += sub;
        html += `
        <div class="cart-item">
            <div>
                <div class="cart-item-name">${item.name}</div>
                <div class="cart-item-sub">${item.size} · ${item.addon !== 'None' ? item.addon : 'No add-on'} × ${item.qty}</div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <span style="font-weight:600;">RM${sub.toFixed(2)}</span>
                <button class="cart-item-remove" onclick="removeFromCart(${i})">×</button>
            </div>
        </div>`;
    });

    container.innerHTML = html;
    document.getElementById('subtotalVal').textContent = 'RM ' + total.toFixed(2);
    document.getElementById('totalVal').textContent = 'RM ' + total.toFixed(2);
    document.getElementById('cartCount').textContent = `(${cart.reduce((a,b)=>a+b.qty,0)} items)`;
    document.getElementById('cartItemsInput').value = JSON.stringify(cart);
    document.getElementById('totalInput').value = total.toFixed(2);
    btn.disabled = false;
}
</script>
</body>
</html>
