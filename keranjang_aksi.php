<?php
session_start();
require_once 'koneksi.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'require_login' => true,
        'message' => 'Silakan login terlebih dahulu untuk menggunakan keranjang.'
    ]);
    exit;
}

if (($_SESSION['role'] ?? '') === 'admin') {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'message' => 'Akun Admin tidak menggunakan keranjang pembeli.'
    ]);
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$productId = (int)($_POST['product_id'] ?? 0);
$qty       = max(1, min(99, (int)($_POST['qty'] ?? 1)));

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Produk tidak valid.']);
    exit;
}

// Pastikan produk benar-benar ada di database
$stmtCheck = $conn->prepare("SELECT id, name FROM products WHERE id = ?");
$stmtCheck->bind_param("i", $productId);
$stmtCheck->execute();
$product = $stmtCheck->get_result()->fetch_assoc();
$stmtCheck->close();

if (!$product) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Produk tidak ditemukan.']);
    exit;
}

// Tambah ke keranjang (jika sudah ada, qty bertambah otomatis maksimal 99)
$stmtAdd = $conn->prepare("
    INSERT INTO cart_items (user_id, product_id, qty)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE qty = LEAST(99, qty + VALUES(qty))
");
$stmtAdd->bind_param("iii", $userId, $productId, $qty);
$ok = $stmtAdd->execute();
$stmtAdd->close();

if (!$ok) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Gagal menambahkan ke keranjang.']);
    exit;
}

// Hitung ulang total qty di keranjang untuk update badge
$stmtCount = $conn->prepare("SELECT COALESCE(SUM(qty), 0) AS total_qty FROM cart_items WHERE user_id = ?");
$stmtCount->bind_param("i", $userId);
$stmtCount->execute();
$cartCount = (int)($stmtCount->get_result()->fetch_assoc()['total_qty'] ?? 0);
$stmtCount->close();

echo json_encode([
    'ok'         => true,
    'message'    => $product['name'] . ' ditambahkan ke keranjang.',
    'cart_count' => $cartCount
]);