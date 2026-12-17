<?php
/**
 * File beli.php
 * Memproses transaksi pembelian via AJAX (JSON response)
 */
session_start();
require_once 'koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Akses ditolak! Anda harus login terlebih dahulu.'
    ]);
    exit;
}

$productId = intval($_POST['product_id'] ?? 0);
$userId    = intval($_SESSION['user_id']);

if ($productId <= 0) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Produk tidak valid.'
    ]);
    exit;
}

$stmt = $conn->prepare("SELECT name, price FROM products WHERE id = ?");
$stmt->bind_param("i", $productId);
$stmt->execute();
$res = $stmt->get_result();

if ($product = $res->fetch_assoc()) {
    $qty        = 1;
    $totalPrice = $product['price'] * $qty;

    $insertStmt = $conn->prepare("INSERT INTO orders (user_id, product_id, qty, total_price) VALUES (?, ?, ?, ?)");
    $insertStmt->bind_param("iiid", $userId, $productId, $qty, $totalPrice);

    if ($insertStmt->execute()) {
        echo json_encode([
            'status'  => 'success',
            'message' => 'Berhasil membeli "' . $product['name'] . '"! Pesanan tercatat.'
        ]);
    } else {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Gagal menyimpan transaksi.'
        ]);
    }
    $insertStmt->close();
} else {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Produk tidak ditemukan.'
    ]);
}
$stmt->close();
?>