<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$role   = $_SESSION['role'] ?? 'user';

$allowedTabs = ['profil', 'keranjang', 'riwayat', 'alamat', 'pembayaran'];
$activeTab   = $_GET['tab'] ?? 'profil';
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'profil';
}

$notif = '';
$error = '';

if (isset($_GET['msg'])) {
    $msgMap = [
        'checkout_ok'   => 'Pesanan berhasil dibuat! Silakan cek statusnya di Riwayat Pembelian.',
        'pay_ok'        => 'Pembayaran berhasil dikonfirmasi. Pesanan sedang diproses!',
        'cancel_ok'     => 'Pesanan berhasil dibatalkan.',
        'complete_ok'   => 'Terima kasih! Pesanan ditandai selesai.',
        'rebuy_ok'      => 'Produk ditambahkan kembali ke keranjang.',
        'profile_ok'    => 'Profil berhasil diperbarui.',
        'address_ok'    => 'Alamat pengiriman berhasil disimpan.',
        'address_del'   => 'Alamat berhasil dihapus.',
        'payment_ok'    => 'Metode pembayaran berhasil disimpan.',
        'payment_del'   => 'Metode pembayaran berhasil dihapus.',
        'cart_del'      => 'Produk dihapus dari keranjang.',
    ];
    if (isset($msgMap[$_GET['msg']])) {
        $notif = $msgMap[$_GET['msg']];
    }
}

// =======================
// PROSES SEMUA FORM POST
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. UPDATE BIODATA PROFIL
    if ($action === 'update_profile') {
        $activeTab   = 'profil';
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $phone       = trim($_POST['phone'] ?? '');

        if ($namaLengkap === '') {
            $error = 'Nama lengkap wajib diisi.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid.';
        } else {
            $stmt = $conn->prepare("UPDATE users SET nama_lengkap = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->bind_param("sssi", $namaLengkap, $email, $phone, $userId);
            if ($stmt->execute()) {
                $_SESSION['nama_lengkap'] = $namaLengkap;
                $stmt->close();
                header("Location: profil.php?tab=profil&msg=profile_ok");
                exit;
            }
            $error = 'Gagal memperbarui profil.';
            $stmt->close();
        }
    }

    // 2. TAMBAH ALAMAT BARU
    elseif ($action === 'add_address') {
        $activeTab     = 'alamat';
        $label         = trim($_POST['label'] ?? 'Rumah');
        $recipientName = trim($_POST['recipient_name'] ?? '');
        $phone         = trim($_POST['phone'] ?? '');
        $city          = trim($_POST['city'] ?? '');
        $postalCode    = trim($_POST['postal_code'] ?? '');
        $fullAddress   = trim($_POST['full_address'] ?? '');
        $isDefault     = isset($_POST['is_default']) ? 1 : 0;

        if ($recipientName === '' || $phone === '' || $city === '' || $postalCode === '' || $fullAddress === '') {
            $error = 'Semua kolom alamat wajib diisi.';
        } else {
            $stmtCnt = $conn->prepare("SELECT COUNT(*) AS jml FROM user_addresses WHERE user_id = ?");
            $stmtCnt->bind_param("i", $userId);
            $stmtCnt->execute();
            $cnt = (int)($stmtCnt->get_result()->fetch_assoc()['jml'] ?? 0);
            $stmtCnt->close();

            if ($cnt === 0) {
                $isDefault = 1;
            }
            if ($isDefault === 1) {
                $stmtReset = $conn->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                $stmtReset->bind_param("i", $userId);
                $stmtReset->execute();
                $stmtReset->close();
            }

            $stmt = $conn->prepare("
                INSERT INTO user_addresses (user_id, label, recipient_name, phone, full_address, city, postal_code, is_default)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("issssssi", $userId, $label, $recipientName, $phone, $fullAddress, $city, $postalCode, $isDefault);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: profil.php?tab=alamat&msg=address_ok");
                exit;
            }
            $error = 'Gagal menyimpan alamat baru.';
            $stmt->close();
        }
    }

    // 3. UPDATE ALAMAT
    elseif ($action === 'update_address') {
        $activeTab     = 'alamat';
        $addrId        = (int)($_POST['address_id'] ?? 0);
        $label         = trim($_POST['label'] ?? 'Rumah');
        $recipientName = trim($_POST['recipient_name'] ?? '');
        $phone         = trim($_POST['phone'] ?? '');
        $city          = trim($_POST['city'] ?? '');
        $postalCode    = trim($_POST['postal_code'] ?? '');
        $fullAddress   = trim($_POST['full_address'] ?? '');
        $isDefault     = isset($_POST['is_default']) ? 1 : 0;

        $stmtOwn = $conn->prepare("SELECT id FROM user_addresses WHERE id = ? AND user_id = ?");
        $stmtOwn->bind_param("ii", $addrId, $userId);
        $stmtOwn->execute();
        $owned = $stmtOwn->get_result()->fetch_assoc();
        $stmtOwn->close();

        if (!$owned) {
            $error = 'Alamat tidak ditemukan.';
        } elseif ($recipientName === '' || $phone === '' || $city === '' || $postalCode === '' || $fullAddress === '') {
            $error = 'Semua kolom alamat wajib diisi.';
        } else {
            if ($isDefault === 1) {
                $stmtReset = $conn->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
                $stmtReset->bind_param("i", $userId);
                $stmtReset->execute();
                $stmtReset->close();
            }

            $stmt = $conn->prepare("
                UPDATE user_addresses
                SET label = ?, recipient_name = ?, phone = ?, full_address = ?, city = ?, postal_code = ?, is_default = ?
                WHERE id = ? AND user_id = ?
            ");
            $stmt->bind_param("ssssssiii", $label, $recipientName, $phone, $fullAddress, $city, $postalCode, $isDefault, $addrId, $userId);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: profil.php?tab=alamat&msg=address_ok");
                exit;
            }
            $error = 'Gagal memperbarui alamat.';
            $stmt->close();
        }
    }

    // 4. JADIKAN ALAMAT UTAMA
    elseif ($action === 'set_default_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $stmtOwn = $conn->prepare("SELECT id FROM user_addresses WHERE id = ? AND user_id = ?");
        $stmtOwn->bind_param("ii", $addrId, $userId);
        $stmtOwn->execute();
        $owned = $stmtOwn->get_result()->fetch_assoc();
        $stmtOwn->close();

        if ($owned) {
            $stmtReset = $conn->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?");
            $stmtReset->bind_param("i", $userId);
            $stmtReset->execute();
            $stmtReset->close();

            $stmtSet = $conn->prepare("UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?");
            $stmtSet->bind_param("ii", $addrId, $userId);
            $stmtSet->execute();
            $stmtSet->close();
        }
        header("Location: profil.php?tab=alamat&msg=address_ok");
        exit;
    }

    // 5. HAPUS ALAMAT
    elseif ($action === 'delete_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $stmtDel = $conn->prepare("DELETE FROM user_addresses WHERE id = ? AND user_id = ?");
        $stmtDel->bind_param("ii", $addrId, $userId);
        $stmtDel->execute();
        $stmtDel->close();
        header("Location: profil.php?tab=alamat&msg=address_del");
        exit;
    }

    // 6. TAMBAH METODE PEMBAYARAN
    elseif ($action === 'add_payment') {
        $activeTab     = 'pembayaran';
        $methodType    = $_POST['method_type'] ?? '';
        $allowedTypes  = ['COD', 'Transfer Bank', 'E-Wallet'];
        $provider      = trim($_POST['provider'] ?? '');
        $accountName   = trim($_POST['account_name'] ?? '');
        $accountNumber = trim($_POST['account_number'] ?? '');
        $isDefault     = isset($_POST['is_default']) ? 1 : 0;

        if (!in_array($methodType, $allowedTypes, true)) {
            $error = 'Jenis metode pembayaran tidak valid.';
        } else {
            if ($methodType === 'COD') {
                $provider      = 'Bayar di Tempat (COD)';
                $accountName   = '-';
                $accountNumber = '-';
            } elseif ($provider === '' || $accountName === '' || $accountNumber === '') {
                $error = 'Provider, nama pemilik, dan nomor rekening / HP wajib diisi.';
            }
        }

        if ($error === '') {
            $stmtCnt = $conn->prepare("SELECT COUNT(*) AS jml FROM user_payment_methods WHERE user_id = ?");
            $stmtCnt->bind_param("i", $userId);
            $stmtCnt->execute();
            $cnt = (int)($stmtCnt->get_result()->fetch_assoc()['jml'] ?? 0);
            $stmtCnt->close();

            if ($cnt === 0) {
                $isDefault = 1;
            }
            if ($isDefault === 1) {
                $stmtReset = $conn->prepare("UPDATE user_payment_methods SET is_default = 0 WHERE user_id = ?");
                $stmtReset->bind_param("i", $userId);
                $stmtReset->execute();
                $stmtReset->close();
            }

            $stmt = $conn->prepare("
                INSERT INTO user_payment_methods (user_id, method_type, provider, account_name, account_number, is_default)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("issssi", $userId, $methodType, $provider, $accountName, $accountNumber, $isDefault);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: profil.php?tab=pembayaran&msg=payment_ok");
                exit;
            }
            $error = 'Gagal menyimpan metode pembayaran.';
            $stmt->close();
        }
    }

    // 7. JADIKAN METODE PEMBAYARAN UTAMA
    elseif ($action === 'set_default_payment') {
        $payId = (int)($_POST['payment_id'] ?? 0);
        $stmtOwn = $conn->prepare("SELECT id FROM user_payment_methods WHERE id = ? AND user_id = ?");
        $stmtOwn->bind_param("ii", $payId, $userId);
        $stmtOwn->execute();
        $owned = $stmtOwn->get_result()->fetch_assoc();
        $stmtOwn->close();

        if ($owned) {
            $stmtReset = $conn->prepare("UPDATE user_payment_methods SET is_default = 0 WHERE user_id = ?");
            $stmtReset->bind_param("i", $userId);
            $stmtReset->execute();
            $stmtReset->close();

            $stmtSet = $conn->prepare("UPDATE user_payment_methods SET is_default = 1 WHERE id = ? AND user_id = ?");
            $stmtSet->bind_param("ii", $payId, $userId);
            $stmtSet->execute();
            $stmtSet->close();
        }
        header("Location: profil.php?tab=pembayaran&msg=payment_ok");
        exit;
    }

    // 8. HAPUS METODE PEMBAYARAN
    elseif ($action === 'delete_payment') {
        $payId = (int)($_POST['payment_id'] ?? 0);
        $stmtDel = $conn->prepare("DELETE FROM user_payment_methods WHERE id = ? AND user_id = ?");
        $stmtDel->bind_param("ii", $payId, $userId);
        $stmtDel->execute();
        $stmtDel->close();
        header("Location: profil.php?tab=pembayaran&msg=payment_del");
        exit;
    }

    // 9. UPDATE QTY KERANJANG
    elseif ($action === 'update_cart_qty') {
        $cartId = (int)($_POST['cart_id'] ?? 0);
        $delta  = (int)($_POST['delta'] ?? 0);
        if ($cartId > 0 && $delta !== 0) {
            $stmt = $conn->prepare("
                UPDATE cart_items
                SET qty = LEAST(99, GREATEST(1, qty + ?))
                WHERE id = ? AND user_id = ?
            ");
            $stmt->bind_param("iii", $delta, $cartId, $userId);
            $stmt->execute();
            $stmt->close();
        }
        header("Location: profil.php?tab=keranjang");
        exit;
    }

    // 10. HAPUS ITEM KERANJANG
    elseif ($action === 'delete_cart_item') {
        $cartId = (int)($_POST['cart_id'] ?? 0);
        if ($cartId > 0) {
            $stmt = $conn->prepare("DELETE FROM cart_items WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $cartId, $userId);
            $stmt->execute();
            $stmt->close();
        }
        header("Location: profil.php?tab=keranjang&msg=cart_del");
        exit;
    }

    // 11. CHECKOUT KERANJANG -> ORDERS
    elseif ($action === 'checkout') {
        $activeTab       = 'keranjang';
        $rawCartIds      = $_POST['cart_ids'] ?? [];
        $selectedCartIds = array_values(array_unique(array_filter(array_map('intval', is_array($rawCartIds) ? $rawCartIds : []), fn($v) => $v > 0)));
        $addressId       = (int)($_POST['address_id'] ?? 0);
        $paymentChoice   = trim($_POST['payment_choice'] ?? '');

        if (empty($selectedCartIds)) {
            $error = 'Pilih minimal 1 produk di keranjang untuk checkout.';
        } elseif ($addressId <= 0) {
            $error = 'Pilih atau tambahkan alamat pengiriman terlebih dahulu.';
        } elseif ($paymentChoice === '') {
            $error = 'Pilih metode pembayaran terlebih dahulu.';
        } else {
            // Validasi kepemilikan alamat
            $stmtAddr = $conn->prepare("SELECT * FROM user_addresses WHERE id = ? AND user_id = ?");
            $stmtAddr->bind_param("ii", $addressId, $userId);
            $stmtAddr->execute();
            $addrRow = $stmtAddr->get_result()->fetch_assoc();
            $stmtAddr->close();

            if (!$addrRow) {
                $error = 'Alamat pengiriman tidak valid.';
            } else {
                $shippingText  = $addrRow['label'] . ' | ' . $addrRow['recipient_name'] . ' (' . $addrRow['phone'] . ') - '
                               . $addrRow['full_address'] . ', ' . $addrRow['city'] . ' ' . $addrRow['postal_code'];
                $paymentText   = '';
                $initialStatus = 'Diproses';

                if ($paymentChoice === 'quick:COD') {
                    $paymentText   = 'COD (Bayar di Tempat)';
                    $initialStatus = 'Diproses';
                } elseif (strpos($paymentChoice, 'saved:') === 0) {
                    $payId = (int)substr($paymentChoice, 6);
                    $stmtPay = $conn->prepare("SELECT * FROM user_payment_methods WHERE id = ? AND user_id = ?");
                    $stmtPay->bind_param("ii", $payId, $userId);
                    $stmtPay->execute();
                    $payRow = $stmtPay->get_result()->fetch_assoc();
                    $stmtPay->close();

                    if (!$payRow) {
                        $error = 'Metode pembayaran tidak valid.';
                    } else {
                        if ($payRow['method_type'] === 'COD') {
                            $paymentText   = 'COD (Bayar di Tempat)';
                            $initialStatus = 'Diproses';
                        } else {
                            $paymentText   = $payRow['method_type'] . ' - ' . $payRow['provider'] . ' (' . $payRow['account_number'] . ')';
                            $initialStatus = 'Belum Bayar';
                        }
                    }
                } else {
                    $error = 'Metode pembayaran tidak dikenali.';
                }

                if ($error === '') {
                    $placeholders = implode(',', array_fill(0, count($selectedCartIds), '?'));
                    $types        = 'i' . str_repeat('i', count($selectedCartIds));
                    $params       = array_merge([$userId], $selectedCartIds);

                    $conn->begin_transaction();
                    try {
                        $sqlItems = "
                            SELECT c.id AS cart_id, c.product_id, c.qty, p.price
                            FROM cart_items c
                            JOIN products p ON c.product_id = p.id
                            WHERE c.user_id = ? AND c.id IN ($placeholders)
                        ";
                        $stmtItems = $conn->prepare($sqlItems);
                        $stmtItems->bind_param($types, ...$params);
                        $stmtItems->execute();
                        $chosenItems = $stmtItems->get_result()->fetch_all(MYSQLI_ASSOC);
                        $stmtItems->close();

                        if (empty($chosenItems)) {
                            throw new Exception('Item keranjang tidak ditemukan.');
                        }

                        $orderCode = 'ORD-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

                        $stmtInsert = $conn->prepare("
                            INSERT INTO orders (user_id, product_id, qty, total_price, order_code, payment_method, shipping_address, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        foreach ($chosenItems as $ci) {
                            $prodId     = (int)$ci['product_id'];
                            $qty        = (int)$ci['qty'];
                            $totalPrice = (float)$ci['price'] * $qty;
                            $stmtInsert->bind_param("iiidssss", $userId, $prodId, $qty, $totalPrice, $orderCode, $paymentText, $shippingText, $initialStatus);
                            $stmtInsert->execute();
                        }
                        $stmtInsert->close();

                        $sqlDelCart = "DELETE FROM cart_items WHERE user_id = ? AND id IN ($placeholders)";
                        $stmtDelCart = $conn->prepare($sqlDelCart);
                        $stmtDelCart->bind_param($types, ...$params);
                        $stmtDelCart->execute();
                        $stmtDelCart->close();

                        $conn->commit();
                        header("Location: profil.php?tab=riwayat&msg=checkout_ok");
                        exit;
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = 'Checkout gagal diproses: ' . $e->getMessage();
                    }
                }
            }
        }
    }

    // 12. AKSI PADA RIWAYAT PESANAN (Bayar / Batal / Selesai / Beli Lagi)
    elseif ($action === 'order_action') {
        $orderId   = (int)($_POST['order_id'] ?? 0);
        $orderTask = $_POST['order_task'] ?? '';

        $stmtOrd = $conn->prepare("SELECT id, product_id, status FROM orders WHERE id = ? AND user_id = ?");
        $stmtOrd->bind_param("ii", $orderId, $userId);
        $stmtOrd->execute();
        $ordRow = $stmtOrd->get_result()->fetch_assoc();
        $stmtOrd->close();

        if ($ordRow) {
            $curStatus = $ordRow['status'] ?: 'Diproses';

            if ($orderTask === 'pay' && $curStatus === 'Belum Bayar') {
                $newStatus = 'Diproses';
                $stmtUpd = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? AND user_id = ?");
                $stmtUpd->bind_param("sii", $newStatus, $orderId, $userId);
                $stmtUpd->execute();
                $stmtUpd->close();
                header("Location: profil.php?tab=riwayat&msg=pay_ok");
                exit;
            } elseif ($orderTask === 'cancel' && in_array($curStatus, ['Belum Bayar', 'Diproses'], true)) {
                $newStatus = 'Dibatalkan';
                $stmtUpd = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? AND user_id = ?");
                $stmtUpd->bind_param("sii", $newStatus, $orderId, $userId);
                $stmtUpd->execute();
                $stmtUpd->close();
                header("Location: profil.php?tab=riwayat&msg=cancel_ok");
                exit;
            } elseif ($orderTask === 'complete' && $curStatus === 'Dikirim') {
                $newStatus = 'Selesai';
                $stmtUpd = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? AND user_id = ?");
                $stmtUpd->bind_param("sii", $newStatus, $orderId, $userId);
                $stmtUpd->execute();
                $stmtUpd->close();
                header("Location: profil.php?tab=riwayat&msg=complete_ok");
                exit;
            } elseif ($orderTask === 'rebuy') {
                $prodId = (int)$ordRow['product_id'];
                $stmtRb = $conn->prepare("
                    INSERT INTO cart_items (user_id, product_id, qty)
                    VALUES (?, ?, 1)
                    ON DUPLICATE KEY UPDATE qty = LEAST(99, qty + 1)
                ");
                $stmtRb->bind_param("ii", $userId, $prodId);
                $stmtRb->execute();
                $stmtRb->close();
                header("Location: profil.php?tab=keranjang&msg=rebuy_ok");
                exit;
            }
        }
        header("Location: profil.php?tab=riwayat");
        exit;
    }
}

// =======================
// AMBIL DATA UNTUK TAMPILAN
// =======================
$stmtUser = $conn->prepare("SELECT id, username, nama_lengkap, email, phone, role FROM users WHERE id = ?");
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$userData = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

$displayName = $userData['nama_lengkap'] ?: ($userData['username'] ?? 'User');
$initial     = strtoupper(substr($userData['username'] ?? 'U', 0, 1));

// Data Keranjang
$stmtCart = $conn->prepare("
    SELECT c.id, c.product_id, c.qty, p.name, p.sku, p.series, p.price, p.color_name, p.image_url
    FROM cart_items c
    JOIN products p ON c.product_id = p.id
    WHERE c.user_id = ?
    ORDER BY c.added_at DESC
");
$stmtCart->bind_param("i", $userId);
$stmtCart->execute();
$cartItems = $stmtCart->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtCart->close();

$cartTotalQty = 0;
foreach ($cartItems as $ci) {
    $cartTotalQty += (int)$ci['qty'];
}

// Data Alamat
$stmtAddrList = $conn->prepare("SELECT * FROM user_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC");
$stmtAddrList->bind_param("i", $userId);
$stmtAddrList->execute();
$addresses = $stmtAddrList->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtAddrList->close();

$editAddress = null;
if ($activeTab === 'alamat' && isset($_GET['edit_addr'])) {
    $editAddrId = (int)$_GET['edit_addr'];
    foreach ($addresses as $a) {
        if ((int)$a['id'] === $editAddrId) {
            $editAddress = $a;
            break;
        }
    }
}

// Data Metode Pembayaran
$stmtPayList = $conn->prepare("SELECT * FROM user_payment_methods WHERE user_id = ? ORDER BY is_default DESC, id DESC");
$stmtPayList->bind_param("i", $userId);
$stmtPayList->execute();
$paymentMethods = $stmtPayList->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtPayList->close();

// Data Riwayat Pesanan & Hitung Status
$stmtAllOrd = $conn->prepare("
    SELECT o.id, o.order_code, o.product_id, o.qty, o.total_price, o.payment_method, o.shipping_address, o.status, o.order_date,
           p.name AS product_name, p.sku, p.image_url, p.color_name
    FROM orders o
    JOIN products p ON o.product_id = p.id
    WHERE o.user_id = ?
    ORDER BY o.order_date DESC, o.id DESC
");
$stmtAllOrd->bind_param("i", $userId);
$stmtAllOrd->execute();
$allOrders = $stmtAllOrd->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtAllOrd->close();

$allowedStatuses = ['Semua', 'Belum Bayar', 'Diproses', 'Dikirim', 'Selesai', 'Dibatalkan'];
$statusFilter    = $_GET['status'] ?? 'Semua';
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'Semua';
}

$statusCounts = array_fill_keys($allowedStatuses, 0);
$statusCounts['Semua'] = count($allOrders);
$filteredOrders = [];

foreach ($allOrders as $ord) {
    $st = $ord['status'] ?: 'Diproses';
    if (isset($statusCounts[$st])) {
        $statusCounts[$st]++;
    }
    if ($statusFilter === 'Semua' || $st === $statusFilter) {
        $filteredOrders[] = $ord;
    }
}

function badgeStatusClass($status) {
    switch ($status) {
        case 'Belum Bayar':
            return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800';
        case 'Diproses':
            return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/50 dark:text-blue-300 dark:border-blue-800';
        case 'Dikirim':
            return 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/50 dark:text-purple-300 dark:border-purple-800';
        case 'Selesai':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800';
        case 'Dibatalkan':
            return 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/50 dark:text-red-300 dark:border-red-800';
        default:
            return 'bg-gray-100 text-gray-700 border-gray-200 dark:bg-neutral-800 dark:text-neutral-300 dark:border-neutral-700';
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Saya | OPTIKDAYS</title>
    <script>
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class' }</script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Montserrat:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-gray-50 text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100 min-h-screen flex flex-col transition-colors duration-300">

    <!-- Header -->
    <header class="bg-white/95 dark:bg-neutral-950/95 backdrop-blur-md border-b border-gray-200 dark:border-neutral-800 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="index.php" class="font-heading text-xl font-bold tracking-widest flex items-center gap-2">
                <span>OPTIKDAYS</span>
                <span class="text-[10px] font-normal border border-current px-1.5 py-0.5 tracking-normal">semarang</span>
            </a>

            <div class="flex items-center gap-3 text-xs">
                <a href="index.php" class="hidden sm:inline font-semibold hover:underline">Katalog</a>

                <!-- Minimalist Theme Toggle -->
                <div class="flex items-center">
                    <button id="btnDark" type="button" title="Aktifkan Dark Mode" aria-label="Aktifkan Dark Mode"
                            class="inline-flex dark:hidden items-center justify-center w-8 h-8 rounded-full border border-neutral-200 !bg-transparent !text-neutral-500 !opacity-100 hover:!bg-neutral-100 hover:!text-neutral-900 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"></path>
                        </svg>
                    </button>
                    <button id="btnLight" type="button" title="Aktifkan Light Mode" aria-label="Aktifkan Light Mode"
                            class="hidden dark:inline-flex items-center justify-center w-8 h-8 rounded-full border border-neutral-800 !bg-transparent !text-neutral-400 !opacity-100 hover:!bg-neutral-800 hover:!text-neutral-100 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364-6.364l-1.414 1.414M7.05 16.95l-1.414 1.414m12.728 0l-1.414-1.414M7.05 7.05L5.636 5.636M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
                        </svg>
                    </button>
                </div>

                <!-- Ikon Keranjang -->
                <a href="profil.php?tab=keranjang" title="Keranjang Saya"
                   class="relative inline-flex items-center justify-center w-8 h-8 rounded-full border border-neutral-200 dark:border-neutral-800 text-neutral-600 dark:text-neutral-300 hover:border-black dark:hover:border-white transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m12-9l2 9M9 21a1 1 0 100-2 1 1 0 000 2zm8 0a1 1 0 100-2 1 1 0 000 2z"></path>
                    </svg>
                    <?php if ($cartTotalQty > 0): ?>
                        <span class="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center rounded-full bg-black text-white dark:bg-white dark:text-black text-[10px] font-bold leading-none">
                            <?= $cartTotalQty ?>
                        </span>
                    <?php endif; ?>
                </a>

                <?php if ($role === 'admin'): ?>
                    <a href="admin.php" class="bg-amber-500 text-black font-bold px-3 py-1.5 rounded uppercase tracking-wider hover:bg-amber-400 transition">Admin</a>
                <?php endif; ?>

                <a href="logout.php" class="border border-red-500 text-red-500 hover:bg-red-500 hover:text-white px-3 py-1.5 rounded font-semibold uppercase tracking-wider transition">Logout</a>
            </div>
        </div>
    </header>

    <!-- Main Container Ala Shopee -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex-grow w-full">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Sidebar Menu Kiri -->
            <aside class="lg:col-span-3">
                <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-5 shadow-xs">
                    <!-- Ringkasan User -->
                    <div class="flex items-center gap-3 pb-4 mb-4 border-b border-gray-100 dark:border-neutral-800">
                        <div class="w-12 h-12 rounded-full bg-black text-white dark:bg-white dark:text-black font-heading text-lg font-bold flex items-center justify-center shrink-0">
                            <?= htmlspecialchars($initial) ?>
                        </div>
                        <div class="min-w-0">
                            <p class="font-bold text-sm truncate"><?= htmlspecialchars($displayName) ?></p>
                            <p class="text-[11px] text-gray-500 dark:text-neutral-400 truncate">@<?= htmlspecialchars($userData['username']) ?></p>
                            <span class="inline-block mt-1 text-[10px] font-semibold uppercase tracking-wider bg-gray-100 dark:bg-neutral-800 text-gray-600 dark:text-neutral-300 px-2 py-0.5 rounded">
                                <?= $role === 'admin' ? 'Admin' : 'Member' ?>
                            </span>
                        </div>
                    </div>

                    <!-- Navigasi Tab -->
                    <nav class="flex lg:flex-col gap-1 overflow-x-auto pb-1 lg:pb-0 text-xs font-medium">
                        <?php
                        $menuItems = [
                            'profil' => [
                                'label' => 'Profil Saya',
                                'icon'  => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
                                'badge' => 0,
                            ],
                            'keranjang' => [
                                'label' => 'Keranjang Saya',
                                'icon'  => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m12-9l2 9M9 21a1 1 0 100-2 1 1 0 000 2zm8 0a1 1 0 100-2 1 1 0 000 2z',
                                'badge' => $cartTotalQty,
                            ],
                            'riwayat' => [
                                'label' => 'Riwayat Pembelian',
                                'icon'  => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
                                'badge' => count($allOrders),
                            ],
                            'alamat' => [
                                'label' => 'Alamat Saya',
                                'icon'  => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z M15 11a3 3 0 11-6 0 3 3 0 016 0z',
                                'badge' => count($addresses),
                            ],
                            'pembayaran' => [
                                'label' => 'Metode Pembayaran',
                                'icon'  => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
                                'badge' => count($paymentMethods),
                            ],
                        ];
                        foreach ($menuItems as $key => $m):
                            $isActive = ($activeTab === $key);
                        ?>
                            <a href="profil.php?tab=<?= $key ?>"
                               class="flex items-center justify-between gap-2.5 whitespace-nowrap px-3 py-2.5 rounded-md transition <?= $isActive ? 'bg-black text-white dark:bg-white dark:text-black font-semibold' : 'text-gray-600 dark:text-neutral-300 hover:bg-gray-100 dark:hover:bg-neutral-800' ?>">
                                <span class="flex items-center gap-2.5">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $m['icon'] ?>"></path>
                                    </svg>
                                    <span><?= $m['label'] ?></span>
                                </span>
                                <?php if ($m['badge'] > 0): ?>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full <?= $isActive ? 'bg-white/20 dark:bg-black/15' : 'bg-gray-200 dark:bg-neutral-700 text-gray-700 dark:text-neutral-200' ?>">
                                        <?= $m['badge'] ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
            </aside>

            <!-- Konten Kanan -->
            <section class="lg:col-span-9 space-y-4">
                <?php if ($notif): ?>
                    <div class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-300 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300 px-4 py-3 rounded text-xs font-semibold">
                        <?= htmlspecialchars($notif) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="bg-red-50 dark:bg-red-950/60 border border-red-300 dark:border-red-700 text-red-700 dark:text-red-300 px-4 py-3 rounded text-xs font-semibold">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <!-- ==================== TAB 1: PROFIL SAYA ==================== -->
                <?php if ($activeTab === 'profil'): ?>
                    <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                        <div class="border-b border-gray-100 dark:border-neutral-800 pb-4 mb-6">
                            <h1 class="font-heading text-lg font-bold uppercase tracking-wide">Profil Saya</h1>
                            <p class="text-xs text-gray-500 dark:text-neutral-400 mt-1">Kelola informasi akun Anda untuk kemudahan transaksi di OPTIKDAYS.</p>
                        </div>

                        <!-- Kartu Ringkasan Cepat -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
                            <a href="profil.php?tab=keranjang" class="border border-gray-200 dark:border-neutral-800 rounded-md p-3 hover:border-black dark:hover:border-white transition">
                                <span class="text-[11px] text-gray-500 dark:text-neutral-400 block">Item Keranjang</span>
                                <span class="text-xl font-bold"><?= $cartTotalQty ?></span>
                            </a>
                            <a href="profil.php?tab=riwayat" class="border border-gray-200 dark:border-neutral-800 rounded-md p-3 hover:border-black dark:hover:border-white transition">
                                <span class="text-[11px] text-gray-500 dark:text-neutral-400 block">Total Pesanan</span>
                                <span class="text-xl font-bold"><?= count($allOrders) ?></span>
                            </a>
                            <a href="profil.php?tab=alamat" class="border border-gray-200 dark:border-neutral-800 rounded-md p-3 hover:border-black dark:hover:border-white transition">
                                <span class="text-[11px] text-gray-500 dark:text-neutral-400 block">Alamat Tersimpan</span>
                                <span class="text-xl font-bold"><?= count($addresses) ?></span>
                            </a>
                            <a href="profil.php?tab=pembayaran" class="border border-gray-200 dark:border-neutral-800 rounded-md p-3 hover:border-black dark:hover:border-white transition">
                                <span class="text-[11px] text-gray-500 dark:text-neutral-400 block">Metode Bayar</span>
                                <span class="text-xl font-bold"><?= count($paymentMethods) ?></span>
                            </a>
                        </div>

                        <form method="POST" action="profil.php?tab=profil" class="max-w-lg space-y-4 text-xs">
                            <input type="hidden" name="action" value="update_profile">

                            <div>
                                <label class="block font-semibold text-gray-600 dark:text-neutral-300 mb-1">Username</label>
                                <input type="text" value="<?= htmlspecialchars($userData['username']) ?>" disabled
                                       class="w-full border border-gray-200 dark:border-neutral-800 bg-gray-100 dark:bg-neutral-800/60 text-gray-500 px-3 py-2 rounded">
                            </div>

                            <div>
                                <label class="block font-semibold text-gray-600 dark:text-neutral-300 mb-1">Nama Lengkap</label>
                                <input type="text" name="nama_lengkap" required value="<?= htmlspecialchars($userData['nama_lengkap'] ?? '') ?>"
                                       class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded focus:outline-none focus:border-black dark:focus:border-white">
                            </div>

                            <div>
                                <label class="block font-semibold text-gray-600 dark:text-neutral-300 mb-1">Email</label>
                                <input type="email" name="email" value="<?= htmlspecialchars($userData['email'] ?? '') ?>" placeholder="nama@email.com"
                                       class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded focus:outline-none focus:border-black dark:focus:border-white">
                            </div>

                            <div>
                                <label class="block font-semibold text-gray-600 dark:text-neutral-300 mb-1">Nomor Telepon / WhatsApp</label>
                                <input type="text" name="phone" value="<?= htmlspecialchars($userData['phone'] ?? '') ?>" placeholder="0812xxxxxxxx"
                                       class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded focus:outline-none focus:border-black dark:focus:border-white">
                            </div>

                            <button type="submit" class="bg-black text-white dark:bg-white dark:text-black font-bold uppercase tracking-wider px-6 py-2.5 rounded hover:opacity-80 transition">
                                Simpan Perubahan
                            </button>
                        </form>
                    </div>

                <!-- ==================== TAB 2: KERANJANG SAYA ==================== -->
                <?php elseif ($activeTab === 'keranjang'): ?>
                    <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                        <div class="border-b border-gray-100 dark:border-neutral-800 pb-4 mb-5 flex items-center justify-between gap-2">
                            <div>
                                <h1 class="font-heading text-lg font-bold uppercase tracking-wide">Keranjang Saya</h1>
                                <p class="text-xs text-gray-500 dark:text-neutral-400 mt-1">Pilih produk, alamat pengiriman, lalu metode pembayaran untuk checkout.</p>
                            </div>
                            <a href="index.php#katalog" class="text-xs font-semibold border border-gray-300 dark:border-neutral-700 px-3 py-1.5 rounded hover:border-black dark:hover:border-white transition">
                                + Tambah Produk
                            </a>
                        </div>

                        <?php if (empty($cartItems)): ?>
                            <div class="text-center py-12 border border-dashed border-gray-300 dark:border-neutral-700 rounded-lg">
                                <p class="text-sm text-gray-500 dark:text-neutral-400 mb-4">Keranjang belanja Anda masih kosong.</p>
                                <a href="index.php#katalog" class="inline-block bg-black text-white dark:bg-white dark:text-black text-xs font-bold uppercase tracking-wider px-5 py-2.5 rounded hover:opacity-80 transition">
                                    Jelajahi Katalog
                                </a>
                            </div>
                        <?php else: ?>
                            <!-- Form terpisah untuk aksi qty & hapus (menghindari nested form) -->
                            <form id="cartActionForm" method="POST" action="profil.php?tab=keranjang" class="hidden">
                                <input type="hidden" name="action" id="cartActionType">
                                <input type="hidden" name="cart_id" id="cartActionId">
                                <input type="hidden" name="delta" id="cartActionDelta" value="0">
                            </form>

                            <form method="POST" action="profil.php?tab=keranjang" id="checkoutForm" class="space-y-6">
                                <input type="hidden" name="action" value="checkout">

                                <!-- Pilih Semua -->
                                <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-neutral-800 text-xs">
                                    <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
                                        <input type="checkbox" id="checkAllCart" checked class="w-4 h-4 accent-black dark:accent-white">
                                        <span>Pilih Semua (<?= count($cartItems) ?> produk)</span>
                                    </label>
                                    <span class="text-gray-400">Gratis Ongkir ke seluruh Indonesia</span>
                                </div>

                                <!-- Daftar Item Keranjang -->
                                <div class="divide-y divide-gray-100 dark:divide-neutral-800">
                                    <?php foreach ($cartItems as $ci):
                                        $subtotal = (float)$ci['price'] * (int)$ci['qty'];
                                    ?>
                                    <div class="py-4 flex flex-col sm:flex-row sm:items-center gap-4">
                                        <div class="flex items-center gap-3 flex-1 min-w-0">
                                            <input type="checkbox" name="cart_ids[]" value="<?= $ci['id'] ?>" checked
                                                   data-price="<?= (float)$ci['price'] ?>"
                                                   data-qty="<?= (int)$ci['qty'] ?>"
                                                   class="cart-check w-4 h-4 accent-black dark:accent-white shrink-0">
                                            <img src="<?= htmlspecialchars($ci['image_url']) ?>" alt="<?= htmlspecialchars($ci['name']) ?>"
                                                 class="w-20 h-14 object-cover border border-gray-200 dark:border-neutral-700 rounded bg-gray-100 dark:bg-neutral-800 shrink-0">
                                            <div class="min-w-0">
                                                <p class="font-semibold text-sm truncate"><?= htmlspecialchars($ci['name']) ?></p>
                                                <p class="text-[11px] text-gray-500 dark:text-neutral-400"><?= htmlspecialchars($ci['series']) ?> • <?= htmlspecialchars($ci['color_name']) ?> • <?= htmlspecialchars($ci['sku']) ?></p>
                                                <p class="text-xs font-bold mt-1"><?= formatRupiah($ci['price']) ?></p>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between sm:justify-end gap-4">
                                            <div class="inline-flex items-center border border-gray-300 dark:border-neutral-700 rounded overflow-hidden text-xs">
                                                <button type="button" onclick="updateCartQty(<?= $ci['id'] ?>, -1)"
                                                        class="w-8 h-8 hover:bg-gray-100 dark:hover:bg-neutral-800 font-bold">-</button>
                                                <span class="w-9 text-center font-semibold"><?= (int)$ci['qty'] ?></span>
                                                <button type="button" onclick="updateCartQty(<?= $ci['id'] ?>, 1)"
                                                        class="w-8 h-8 hover:bg-gray-100 dark:hover:bg-neutral-800 font-bold">+</button>
                                            </div>
                                            <div class="text-right min-w-[95px]">
                                                <span class="text-[10px] text-gray-400 block">Subtotal</span>
                                                <span class="text-xs font-bold"><?= formatRupiah($subtotal) ?></span>
                                            </div>
                                            <button type="button" onclick="hapusItemKeranjang(<?= $ci['id'] ?>)"
                                                    class="text-xs text-red-500 hover:underline font-semibold">
                                                Hapus
                                            </button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Pilih Alamat Pengiriman -->
                                <div class="pt-4 border-t border-gray-200 dark:border-neutral-800">
                                    <div class="flex items-center justify-between mb-3">
                                        <h2 class="text-xs font-bold uppercase tracking-wider">1. Alamat Pengiriman</h2>
                                        <a href="profil.php?tab=alamat" class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:underline">Kelola Alamat</a>
                                    </div>

                                    <?php if (empty($addresses)): ?>
                                        <div class="p-4 border border-dashed border-amber-300 dark:border-amber-700 bg-amber-50/50 dark:bg-amber-950/30 rounded text-xs">
                                            Belum ada alamat pengiriman tersimpan.
                                            <a href="profil.php?tab=alamat" class="font-bold underline ml-1">Tambah Alamat Sekarang &rarr;</a>
                                        </div>
                                    <?php else: ?>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                            <?php foreach ($addresses as $idx => $a): ?>
                                                <label class="flex items-start gap-2.5 p-3 border border-gray-200 dark:border-neutral-700 rounded-md cursor-pointer hover:border-black dark:hover:border-white transition">
                                                    <input type="radio" name="address_id" value="<?= $a['id'] ?>"
                                                           <?= ($a['is_default'] == 1 || $idx === 0) ? 'checked' : '' ?>
                                                           class="mt-1 accent-black dark:accent-white">
                                                    <div class="min-w-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="font-bold"><?= htmlspecialchars($a['recipient_name']) ?></span>
                                                            <span class="text-gray-400">(<?= htmlspecialchars($a['phone']) ?>)</span>
                                                            <span class="text-[10px] bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5 rounded"><?= htmlspecialchars($a['label']) ?></span>
                                                            <?php if ($a['is_default']): ?>
                                                                <span class="text-[10px] border border-emerald-500 text-emerald-600 dark:text-emerald-400 px-1.5 py-0.5 rounded font-semibold">Utama</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <p class="text-gray-600 dark:text-neutral-400 mt-1 leading-relaxed">
                                                            <?= htmlspecialchars($a['full_address']) ?>, <?= htmlspecialchars($a['city']) ?> <?= htmlspecialchars($a['postal_code']) ?>
                                                        </p>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Pilih Metode Pembayaran -->
                                <div class="pt-4 border-t border-gray-200 dark:border-neutral-800">
                                    <div class="flex items-center justify-between mb-3">
                                        <h2 class="text-xs font-bold uppercase tracking-wider">2. Metode Pembayaran</h2>
                                        <a href="profil.php?tab=pembayaran" class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:underline">Kelola Metode Pembayaran</a>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                        <?php if (!empty($paymentMethods)): ?>
                                            <?php foreach ($paymentMethods as $idx => $pm): ?>
                                                <label class="flex items-start gap-2.5 p-3 border border-gray-200 dark:border-neutral-700 rounded-md cursor-pointer hover:border-black dark:hover:border-white transition">
                                                    <input type="radio" name="payment_choice" value="saved:<?= $pm['id'] ?>"
                                                           <?= ($pm['is_default'] == 1 || $idx === 0) ? 'checked' : '' ?>
                                                           class="mt-1 accent-black dark:accent-white">
                                                    <div>
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="font-bold"><?= htmlspecialchars($pm['provider']) ?></span>
                                                            <span class="text-[10px] bg-gray-100 dark:bg-neutral-800 px-1.5 py-0.5 rounded"><?= htmlspecialchars($pm['method_type']) ?></span>
                                                            <?php if ($pm['is_default']): ?>
                                                                <span class="text-[10px] border border-emerald-500 text-emerald-600 dark:text-emerald-400 px-1.5 py-0.5 rounded font-semibold">Utama</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if ($pm['method_type'] !== 'COD'): ?>
                                                            <p class="text-gray-500 dark:text-neutral-400 mt-1 font-mono"><?= htmlspecialchars($pm['account_number']) ?> — a.n. <?= htmlspecialchars($pm['account_name']) ?></p>
                                                        <?php else: ?>
                                                            <p class="text-gray-500 dark:text-neutral-400 mt-1">Bayar tunai saat kacamata tiba di alamat tujuan.</p>
                                                        <?php endif; ?>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>

                                        <!-- Pilihan cepat COD bila belum ada metode pembayaran COD tersimpan -->
                                        <label class="flex items-start gap-2.5 p-3 border border-gray-200 dark:border-neutral-700 rounded-md cursor-pointer hover:border-black dark:hover:border-white transition">
                                            <input type="radio" name="payment_choice" value="quick:COD"
                                                   <?= empty($paymentMethods) ? 'checked' : '' ?>
                                                   class="mt-1 accent-black dark:accent-white">
                                            <div>
                                                <span class="font-bold">COD (Bayar di Tempat)</span>
                                                <p class="text-gray-500 dark:text-neutral-400 mt-1">Langsung diproses tanpa perlu simpan rekening.</p>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <!-- Ringkasan & Tombol Checkout -->
                                <div class="pt-4 border-t border-gray-200 dark:border-neutral-800 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-gray-50 dark:bg-neutral-800/50 p-4 rounded-lg">
                                    <div class="text-xs">
                                        <span class="text-gray-500 dark:text-neutral-400">Total (<span id="selectedCountText">0</span> produk dipilih):</span>
                                        <p id="selectedTotalText" class="text-xl font-bold mt-0.5">Rp 0</p>
                                    </div>
                                    <button type="submit"
                                            class="bg-black text-white dark:bg-white dark:text-black text-xs font-bold uppercase tracking-widest px-8 py-3.5 rounded hover:opacity-80 transition">
                                        Buat Pesanan (Checkout)
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>

                <!-- ==================== TAB 3: RIWAYAT PEMBELIAN ==================== -->
                <?php elseif ($activeTab === 'riwayat'): ?>
                    <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                        <div class="border-b border-gray-100 dark:border-neutral-800 pb-4 mb-4">
                            <h1 class="font-heading text-lg font-bold uppercase tracking-wide">Riwayat Pembelian</h1>
                            <p class="text-xs text-gray-500 dark:text-neutral-400 mt-1">Pantau seluruh status pesanan Anda dari checkout hingga selesai.</p>
                        </div>

                        <!-- Filter Status Ala Shopee -->
                        <div class="flex flex-wrap gap-2 pb-4 mb-4 border-b border-gray-100 dark:border-neutral-800 text-xs">
                            <?php foreach ($allowedStatuses as $st):
                                $isStActive = ($statusFilter === $st);
                            ?>
                                <a href="profil.php?tab=riwayat&status=<?= urlencode($st) ?>"
                                   class="px-3.5 py-1.5 rounded-full border transition <?= $isStActive ? 'bg-black text-white border-black dark:bg-white dark:text-black dark:border-white font-semibold' : 'border-gray-300 dark:border-neutral-700 text-gray-600 dark:text-neutral-300 hover:border-black dark:hover:border-white' ?>">
                                    <?= $st ?>
                                    <?php if ($statusCounts[$st] > 0): ?>
                                        <span class="opacity-70 ml-1">(<?= $statusCounts[$st] ?>)</span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <?php if (empty($filteredOrders)): ?>
                            <div class="text-center py-12 border border-dashed border-gray-300 dark:border-neutral-700 rounded-lg">
                                <p class="text-sm text-gray-500 dark:text-neutral-400">Belum ada pesanan pada status <strong><?= htmlspecialchars($statusFilter) ?></strong>.</p>
                            </div>
                        <?php else: ?>
                            <div class="space-y-4">
                                <?php foreach ($filteredOrders as $o):
                                    $oStatus = $o['status'] ?: 'Diproses';
                                    $oCode   = $o['order_code'] ?: ('ORD-' . $o['id']);
                                ?>
                                <article class="border border-gray-200 dark:border-neutral-800 rounded-lg overflow-hidden">
                                    <!-- Header Kartu Order -->
                                    <div class="bg-gray-50 dark:bg-neutral-800/60 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px] border-b border-gray-100 dark:border-neutral-800">
                                        <div class="flex items-center gap-2 font-mono">
                                            <span class="font-bold"><?= htmlspecialchars($oCode) ?></span>
                                            <span class="text-gray-400">• <?= htmlspecialchars($o['order_date']) ?></span>
                                        </div>
                                        <span class="px-2.5 py-0.5 border rounded-full font-semibold <?= badgeStatusClass($oStatus) ?>">
                                            <?= htmlspecialchars($oStatus) ?>
                                        </span>
                                    </div>

                                    <!-- Isi Produk -->
                                    <div class="p-4 flex flex-col sm:flex-row gap-4 justify-between">
                                        <div class="flex items-start gap-3 min-w-0">
                                            <img src="<?= htmlspecialchars($o['image_url']) ?>" alt="<?= htmlspecialchars($o['product_name']) ?>"
                                                 class="w-20 h-14 object-cover border border-gray-200 dark:border-neutral-700 rounded shrink-0 bg-gray-100 dark:bg-neutral-800">
                                            <div class="min-w-0 text-xs">
                                                <p class="font-bold text-sm"><?= htmlspecialchars($o['product_name']) ?></p>
                                                <p class="text-gray-500 dark:text-neutral-400">SKU: <?= htmlspecialchars($o['sku']) ?> • <?= htmlspecialchars($o['color_name']) ?> • Qty: <?= (int)$o['qty'] ?></p>
                                                <p class="text-[11px] text-gray-500 dark:text-neutral-400 mt-1.5">
                                                    <strong>Metode Bayar:</strong> <?= htmlspecialchars($o['payment_method'] ?: 'Belum tercatat') ?>
                                                </p>
                                                <?php if (!empty($o['shipping_address'])): ?>
                                                    <p class="text-[11px] text-gray-500 dark:text-neutral-400 mt-0.5">
                                                        <strong>Alamat:</strong> <?= htmlspecialchars($o['shipping_address']) ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="sm:text-right shrink-0 flex flex-row sm:flex-col justify-between items-center sm:items-end gap-2">
                                            <div>
                                                <span class="text-[10px] text-gray-400 block">Total Pesanan</span>
                                                <span class="text-base font-bold"><?= formatRupiah($o['total_price']) ?></span>
                                            </div>

                                            <div class="flex flex-wrap gap-1.5 justify-end">
                                                <?php if ($oStatus === 'Belum Bayar'): ?>
                                                    <form method="POST" action="profil.php?tab=riwayat">
                                                        <input type="hidden" name="action" value="order_action">
                                                        <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                        <input type="hidden" name="order_task" value="pay">
                                                        <button type="submit" class="bg-black text-white dark:bg-white dark:text-black text-[11px] font-bold px-3 py-1.5 rounded hover:opacity-80 transition">
                                                            Konfirmasi Bayar
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if (in_array($oStatus, ['Belum Bayar', 'Diproses'], true)): ?>
                                                    <form method="POST" action="profil.php?tab=riwayat">
                                                        <input type="hidden" name="action" value="order_action">
                                                        <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                        <input type="hidden" name="order_task" value="cancel">
                                                        <button type="submit" class="border border-red-400 text-red-500 text-[11px] font-semibold px-3 py-1.5 rounded hover:bg-red-50 dark:hover:bg-red-950/40 transition">
                                                            Batalkan
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($oStatus === 'Dikirim'): ?>
                                                    <form method="POST" action="profil.php?tab=riwayat">
                                                        <input type="hidden" name="action" value="order_action">
                                                        <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                        <input type="hidden" name="order_task" value="complete">
                                                        <button type="submit" class="bg-emerald-600 text-white text-[11px] font-bold px-3 py-1.5 rounded hover:bg-emerald-700 transition">
                                                            Pesanan Diterima
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" action="profil.php?tab=riwayat">
                                                    <input type="hidden" name="action" value="order_action">
                                                    <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                    <input type="hidden" name="order_task" value="rebuy">
                                                    <button type="submit" class="border border-gray-300 dark:border-neutral-700 text-[11px] font-semibold px-3 py-1.5 rounded hover:border-black dark:hover:border-white transition">
                                                        Beli Lagi
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                <!-- ==================== TAB 4: ALAMAT SAYA ==================== -->
                <?php elseif ($activeTab === 'alamat'): ?>
                    <div class="space-y-6">
                        <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                            <h1 class="font-heading text-lg font-bold uppercase tracking-wide mb-1">
                                <?= $editAddress ? 'Edit Alamat' : 'Tambah Alamat Baru' ?>
                            </h1>
                            <p class="text-xs text-gray-500 dark:text-neutral-400 mb-5">Simpan beberapa alamat pengiriman (Rumah, Kantor, Kos) agar checkout lebih cepat.</p>

                            <form method="POST" action="profil.php?tab=alamat" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <input type="hidden" name="action" value="<?= $editAddress ? 'update_address' : 'add_address' ?>">
                                <?php if ($editAddress): ?>
                                    <input type="hidden" name="address_id" value="<?= $editAddress['id'] ?>">
                                <?php endif; ?>

                                <div>
                                    <label class="block font-semibold mb-1">Label Alamat</label>
                                    <select name="label" class="w-full border border-gray-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 px-3 py-2 rounded">
                                        <?php foreach (['Rumah', 'Kantor', 'Kos', 'Lainnya'] as $lb): ?>
                                            <option value="<?= $lb ?>" <?= ($editAddress['label'] ?? 'Rumah') === $lb ? 'selected' : '' ?>><?= $lb ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label class="block font-semibold mb-1">Nama Penerima</label>
                                    <input type="text" name="recipient_name" required value="<?= htmlspecialchars($editAddress['recipient_name'] ?? ($userData['nama_lengkap'] ?? '')) ?>"
                                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded">
                                </div>

                                <div>
                                    <label class="block font-semibold mb-1">Nomor Telepon</label>
                                    <input type="text" name="phone" required value="<?= htmlspecialchars($editAddress['phone'] ?? ($userData['phone'] ?? '')) ?>" placeholder="0812xxxxxxxx"
                                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded">
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block font-semibold mb-1">Kota / Kabupaten</label>
                                        <input type="text" name="city" required value="<?= htmlspecialchars($editAddress['city'] ?? '') ?>" placeholder="Kota Semarang"
                                               class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded">
                                    </div>
                                    <div>
                                        <label class="block font-semibold mb-1">Kode Pos</label>
                                        <input type="text" name="postal_code" required value="<?= htmlspecialchars($editAddress['postal_code'] ?? '') ?>" placeholder="50132"
                                               class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded">
                                    </div>
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block font-semibold mb-1">Alamat Lengkap (Jalan, RT/RW, Nomor Rumah, Patokan)</label>
                                    <textarea name="full_address" rows="2" required placeholder="Jl. Pemuda No. 12, RT 01/RW 02..."
                                              class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded"><?= htmlspecialchars($editAddress['full_address'] ?? '') ?></textarea>
                                </div>

                                <div class="md:col-span-2 flex items-center justify-between flex-wrap gap-3">
                                    <label class="inline-flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" name="is_default" value="1" <?= !empty($editAddress['is_default']) ? 'checked' : '' ?> class="accent-black dark:accent-white">
                                        <span>Atur sebagai Alamat Utama</span>
                                    </label>

                                    <div class="flex gap-2">
                                        <?php if ($editAddress): ?>
                                            <a href="profil.php?tab=alamat" class="border border-gray-300 dark:border-neutral-700 px-4 py-2 rounded font-semibold">Batal</a>
                                        <?php endif; ?>
                                        <button type="submit" class="bg-black text-white dark:bg-white dark:text-black font-bold uppercase tracking-wider px-5 py-2 rounded hover:opacity-80 transition">
                                            <?= $editAddress ? 'Update Alamat' : 'Simpan Alamat' ?>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                            <h2 class="font-heading text-sm font-bold uppercase tracking-wider mb-4">Daftar Alamat Tersimpan</h2>
                            <?php if (empty($addresses)): ?>
                                <p class="text-xs text-gray-500">Belum ada alamat tersimpan.</p>
                            <?php else: ?>
                                <div class="divide-y divide-gray-100 dark:divide-neutral-800 text-xs">
                                    <?php foreach ($addresses as $a): ?>
                                    <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-bold text-sm"><?= htmlspecialchars($a['recipient_name']) ?></span>
                                                <span class="text-gray-400">| <?= htmlspecialchars($a['phone']) ?></span>
                                                <span class="text-[10px] bg-gray-100 dark:bg-neutral-800 px-2 py-0.5 rounded"><?= htmlspecialchars($a['label']) ?></span>
                                                <?php if ($a['is_default']): ?>
                                                    <span class="text-[10px] border border-emerald-500 text-emerald-600 dark:text-emerald-400 px-2 py-0.5 rounded font-semibold">Utama</span>
                                                <?php endif; ?>
                                            </div>
                                            <p class="text-gray-600 dark:text-neutral-300 mt-1"><?= htmlspecialchars($a['full_address']) ?></p>
                                            <p class="text-gray-500 dark:text-neutral-400"><?= htmlspecialchars($a['city']) ?>, <?= htmlspecialchars($a['postal_code']) ?></p>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                            <a href="profil.php?tab=alamat&edit_addr=<?= $a['id'] ?>" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline">Edit</a>
                                            <?php if (!$a['is_default']): ?>
                                                <form method="POST" action="profil.php?tab=alamat">
                                                    <input type="hidden" name="action" value="set_default_address">
                                                    <input type="hidden" name="address_id" value="<?= $a['id'] ?>">
                                                    <button type="submit" class="border border-gray-300 dark:border-neutral-700 px-2.5 py-1 rounded hover:border-black dark:hover:border-white transition">
                                                        Atur Utama
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="POST" action="profil.php?tab=alamat">
                                                <input type="hidden" name="action" value="delete_address">
                                                <input type="hidden" name="address_id" value="<?= $a['id'] ?>">
                                                <button type="submit" class="text-red-500 font-semibold hover:underline">Hapus</button>
                                            </form>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <!-- ==================== TAB 5: METODE PEMBAYARAN ==================== -->
                <?php elseif ($activeTab === 'pembayaran'): ?>
                    <div class="space-y-6">
                        <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                            <h1 class="font-heading text-lg font-bold uppercase tracking-wide mb-1">Tambah Metode Pembayaran</h1>
                            <p class="text-xs text-gray-500 dark:text-neutral-400 mb-5">Tambahkan rekening bank, e-wallet (DANA/OVO/GoPay/ShopeePay), atau aktifkan COD.</p>

                            <form method="POST" action="profil.php?tab=pembayaran" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <input type="hidden" name="action" value="add_payment">

                                <div>
                                    <label class="block font-semibold mb-1">Jenis Metode</label>
                                    <select name="method_type" id="methodTypeSelect" class="w-full border border-gray-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 px-3 py-2 rounded">
                                        <option value="Transfer Bank">Transfer Bank</option>
                                        <option value="E-Wallet">E-Wallet</option>
                                        <option value="COD">COD (Bayar di Tempat)</option>
                                    </select>
                                </div>

                                <div id="providerWrap">
                                    <label class="block font-semibold mb-1">Provider / Bank</label>
                                    <select name="provider" id="providerSelect" class="w-full border border-gray-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 px-3 py-2 rounded">
                                        <option value="BCA">BCA</option>
                                        <option value="Mandiri">Mandiri</option>
                                        <option value="BNI">BNI</option>
                                        <option value="BRI">BRI</option>
                                        <option value="GoPay">GoPay</option>
                                        <option value="OVO">OVO</option>
                                        <option value="DANA">DANA</option>
                                        <option value="ShopeePay">ShopeePay</option>
                                    </select>
                                </div>

                                <div id="accNameWrap">
                                    <label class="block font-semibold mb-1">Nama Pemilik Akun / Rekening</label>
                                    <input type="text" name="account_name" id="accountNameInput" placeholder="Sesuai buku tabungan / aplikasi"
                                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded">
                                </div>

                                <div id="accNumWrap">
                                    <label class="block font-semibold mb-1">Nomor Rekening / No. HP E-Wallet</label>
                                    <input type="text" name="account_number" id="accountNumberInput" placeholder="Contoh: 1234567890"
                                           class="w-full border border-gray-300 dark:border-neutral-700 bg-transparent px-3 py-2 rounded font-mono">
                                </div>

                                <div class="md:col-span-2 flex items-center justify-between flex-wrap gap-3">
                                    <label class="inline-flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" name="is_default" value="1" class="accent-black dark:accent-white">
                                        <span>Jadikan Metode Pembayaran Utama</span>
                                    </label>
                                    <button type="submit" class="bg-black text-white dark:bg-white dark:text-black font-bold uppercase tracking-wider px-5 py-2 rounded hover:opacity-80 transition">
                                        Simpan Metode
                                    </button>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white dark:bg-neutral-900 border border-gray-200 dark:border-neutral-800 rounded-lg p-6 shadow-xs">
                            <h2 class="font-heading text-sm font-bold uppercase tracking-wider mb-4">Metode Pembayaran Tersimpan</h2>
                            <?php if (empty($paymentMethods)): ?>
                                <p class="text-xs text-gray-500">Belum ada metode pembayaran tersimpan. (Anda tetap dapat memakai COD saat checkout.)</p>
                            <?php else: ?>
                                <div class="divide-y divide-gray-100 dark:divide-neutral-800 text-xs">
                                    <?php foreach ($paymentMethods as $pm): ?>
                                    <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-bold text-sm"><?= htmlspecialchars($pm['provider']) ?></span>
                                                <span class="text-[10px] bg-gray-100 dark:bg-neutral-800 px-2 py-0.5 rounded"><?= htmlspecialchars($pm['method_type']) ?></span>
                                                <?php if ($pm['is_default']): ?>
                                                    <span class="text-[10px] border border-emerald-500 text-emerald-600 dark:text-emerald-400 px-2 py-0.5 rounded font-semibold">Utama</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($pm['method_type'] !== 'COD'): ?>
                                                <p class="text-gray-600 dark:text-neutral-300 mt-1 font-mono"><?= htmlspecialchars($pm['account_number']) ?></p>
                                                <p class="text-gray-500 dark:text-neutral-400">a.n. <?= htmlspecialchars($pm['account_name']) ?></p>
                                            <?php else: ?>
                                                <p class="text-gray-500 dark:text-neutral-400 mt-1">Pembayaran tunai di tempat saat kurir tiba.</p>
                                            <?php endif; ?>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0">
                                            <?php if (!$pm['is_default']): ?>
                                                <form method="POST" action="profil.php?tab=pembayaran">
                                                    <input type="hidden" name="action" value="set_default_payment">
                                                    <input type="hidden" name="payment_id" value="<?= $pm['id'] ?>">
                                                    <button type="submit" class="border border-gray-300 dark:border-neutral-700 px-2.5 py-1 rounded hover:border-black dark:hover:border-white transition">
                                                        Atur Utama
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="POST" action="profil.php?tab=pembayaran">
                                                <input type="hidden" name="action" value="delete_payment">
                                                <input type="hidden" name="payment_id" value="<?= $pm['id'] ?>">
                                                <button type="submit" class="text-red-500 font-semibold hover:underline">Hapus</button>
                                            </form>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <footer class="bg-neutral-950 text-neutral-500 py-5 text-xs border-t border-neutral-800 mt-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row justify-between items-center gap-2">
            <p>&copy; <?= date('Y') ?> OPTIKDAYS Indonesia.</p>
            <a href="index.php" class="text-neutral-300 hover:text-white transition">&larr; Kembali ke Beranda</a>
        </div>
    </footer>

    <script>
        // Helper Keranjang (tanpa nested form)
        function updateCartQty(cartId, delta) {
            document.getElementById('cartActionType').value = 'update_cart_qty';
            document.getElementById('cartActionId').value = cartId;
            document.getElementById('cartActionDelta').value = delta;
            document.getElementById('cartActionForm').submit();
        }
        function hapusItemKeranjang(cartId) {
            document.getElementById('cartActionType').value = 'delete_cart_item';
            document.getElementById('cartActionId').value = cartId;
            document.getElementById('cartActionDelta').value = 0;
            document.getElementById('cartActionForm').submit();
        }

        // Hitung total dinamis item yang dicentang di Keranjang
        const checkAllCart = document.getElementById('checkAllCart');
        const cartChecks   = document.querySelectorAll('.cart-check');

        function formatIDR(num) {
            return 'Rp ' + Math.round(num).toLocaleString('id-ID');
        }
        function recalcCartTotal() {
            const countEl = document.getElementById('selectedCountText');
            const totalEl = document.getElementById('selectedTotalText');
            if (!countEl || !totalEl) return;

            let total = 0;
            let count = 0;
            cartChecks.forEach(cb => {
                if (cb.checked) {
                    const price = parseFloat(cb.dataset.price || 0);
                    const qty   = parseInt(cb.dataset.qty || 0, 10);
                    total += price * qty;
                    count++;
                }
            });
            countEl.textContent = count;
            totalEl.textContent = formatIDR(total);
            if (checkAllCart) {
                checkAllCart.checked = cartChecks.length > 0 && count === cartChecks.length;
            }
        }
        if (cartChecks.length > 0) {
            cartChecks.forEach(cb => cb.addEventListener('change', recalcCartTotal));
            if (checkAllCart) {
                checkAllCart.addEventListener('change', function () {
                    cartChecks.forEach(cb => cb.checked = this.checked);
                    recalcCartTotal();
                });
            }
            recalcCartTotal();
        }

        // Toggle kolom input di form Metode Pembayaran saat memilih COD
        const methodTypeSelect = document.getElementById('methodTypeSelect');
        function togglePaymentFields() {
            if (!methodTypeSelect) return;
            const isCod = methodTypeSelect.value === 'COD';
            ['providerWrap', 'accNameWrap', 'accNumWrap'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.classList.toggle('hidden', isCod);
            });
            const accName = document.getElementById('accountNameInput');
            const accNum  = document.getElementById('accountNumberInput');
            if (accName) accName.required = !isCod;
            if (accNum)  accNum.required  = !isCod;
        }
        if (methodTypeSelect) {
            methodTypeSelect.addEventListener('change', togglePaymentFields);
            togglePaymentFields();
        }
    </script>
    <script src="script.js"></script>
</body>
</html>