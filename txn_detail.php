<?php
require_once 'config.php';
requireLogin();
header('Content-Type: application/json');

$txn = $_GET['txn'] ?? '';
if (!$txn) { echo json_encode(['error'=>'No TXN']); exit; }

$t = $conn->query("SELECT t.*, u.name as barista FROM transactions t JOIN users u ON t.user_id=u.user_id WHERE t.transaction_number='".addslashes($txn)."'")->fetch_assoc();
if (!$t) { echo json_encode(['error'=>'Not found']); exit; }

$items = $conn->query("SELECT * FROM order_items WHERE transaction_number='".addslashes($txn)."'")->fetch_all(MYSQLI_ASSOC);

echo json_encode([
    'txn'     => $t['transaction_number'],
    'barista' => $t['barista'],
    'date'    => date('d/m/Y h:i A', strtotime($t['transaction_date'])),
    'total'   => $t['total_price'],
    'payment' => $t['payment_type'],
    'items'   => $items
]);
