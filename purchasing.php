<?php
// Feature 2: create draft purchase orders for low-stock ingredients, in WHOLE PACKS.
// Call inside an open database transaction (mysqli strict mode on).
function generateDraftPurchaseOrders(mysqli $conn): array {
    $systemUser = 'USR000000000';
    $created = [];

    $low = $conn->query("
        SELECT i.ingredient_id, i.supplier_id, i.supplier_unit_cost, i.max_stock_level, i.pack_size,
               (i.remaining_qty - i.reserved_qty) AS available
        FROM inventory_stock i
        WHERE i.supplier_id IS NOT NULL
          AND (i.remaining_qty - i.reserved_qty) <= i.safety_threshold
          AND NOT EXISTS (
              SELECT 1 FROM po_item p
              JOIN purchase_order o ON o.po_id = p.po_id
              WHERE p.ingredient_id = i.ingredient_id
                AND o.po_status IN ('Draft','Approved','Ordered'))
        ORDER BY i.supplier_id, i.ingredient_id")->fetch_all(MYSQLI_ASSOC);

    $poBySupplier = [];
    $insPO   = $conn->prepare("INSERT INTO purchase_order (po_id, supplier_id, po_status, created_by) VALUES (?,?, 'Draft', ?)");
    $insItem = $conn->prepare("INSERT INTO po_item (po_id, ingredient_id, qty_ordered, unit_cost) VALUES (?,?,?,?)");

    foreach ($low as $row) {
        $packSize  = max(0.01, (float)$row['pack_size']);
        $shortfall = (float)$row['max_stock_level'] - (float)$row['available'];
        if ($shortfall <= 0) { continue; }

        $packs = (int)ceil(round($shortfall / $packSize, 6));   // whole packs, rounded up
        $qty   = round($packs * $packSize, 2);                  // back to ml / g

        $sid = $row['supplier_id'];
        if (!isset($poBySupplier[$sid])) {                      // one PO per supplier
            $poId = 'PO' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
            $insPO->bind_param('sss', $poId, $sid, $systemUser);
            $insPO->execute();
            $poBySupplier[$sid] = $poId;
            $created[] = $poId;
        }
        $poId = $poBySupplier[$sid];
        $cost = (float)$row['supplier_unit_cost'];
        $insItem->bind_param('ssdd', $poId, $row['ingredient_id'], $qty, $cost);
        $insItem->execute();
    }
    return $created;
}