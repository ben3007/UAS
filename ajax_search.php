<?php
/**
 * File ajax_search.php
 * Mengembalikan potongan HTML kartu produk secara real-time saat user mengetik pencarian
 */
require_once 'koneksi.php';

$keyword  = '%' . trim($_GET['q'] ?? '') . '%';
$category = trim($_GET['category'] ?? 'All');

if ($category === 'All') {
    $stmt = $conn->prepare("SELECT * FROM products WHERE name LIKE ? OR series LIKE ? OR sku LIKE ? OR frame_shape LIKE ? ORDER BY rank_position ASC, id ASC");
    $stmt->bind_param("ssss", $keyword, $keyword, $keyword, $keyword);
} else {
    $stmt = $conn->prepare("SELECT * FROM products WHERE category = ? AND (name LIKE ? OR series LIKE ? OR sku LIKE ? OR frame_shape LIKE ?) ORDER BY rank_position ASC, id ASC");
    $stmt->bind_param("sssss", $category, $keyword, $keyword, $keyword, $keyword);
}

$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (empty($products)) {
    echo '<div class="col-span-full text-center py-16 border border-dashed border-gray-300 dark:border-neutral-700">
            <p class="text-gray-500 text-sm">Produk tidak ditemukan untuk pencarian tersebut.</p>
          </div>';
    exit;
}

foreach ($products as $index => $item):
    $displayRank = ($category === 'All' && trim($_GET['q'] ?? '') === '') ? ($index + 1) : $item['rank_position'];
    $badgeClass = 'rank-badge-default';
    if ($displayRank == 1) $badgeClass = 'rank-badge-1';
    elseif ($displayRank == 2) $badgeClass = 'rank-badge-2';
    elseif ($displayRank == 3) $badgeClass = 'rank-badge-3';
?>
<article class="product-card group relative flex flex-col border border-gray-200 dark:border-neutral-800 hover:border-black dark:hover:border-neutral-500 transition bg-white dark:bg-neutral-900">
    <div class="absolute top-0 left-0 z-10 w-11 h-11 flex flex-col items-center justify-center <?= $badgeClass ?>">
        <span class="text-[9px] uppercase tracking-tighter leading-none opacity-80">NO.</span>
        <span class="font-heading text-lg font-bold leading-none mt-0.5"><?= $displayRank ?></span>
    </div>
    <div class="absolute top-3 right-3 z-10">
        <span class="bg-white/90 dark:bg-neutral-950/90 border border-gray-200 dark:border-neutral-700 text-[10px] font-semibold px-2 py-0.5 tracking-wider uppercase">
            <?= htmlspecialchars($item['category']) ?>
        </span>
    </div>
    <div class="aspect-[16/10] w-full overflow-hidden bg-gray-100 dark:bg-neutral-800 relative cursor-pointer"
         onclick='openProductModal(<?= json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $displayRank ?>)'>
        <img src="<?= htmlspecialchars($item['image_url']) ?>" alt="<?= htmlspecialchars($item['name']) ?>" class="product-img w-full h-full object-cover object-center transition-transform duration-500">
    </div>
    <div class="p-5 flex-grow flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between text-[11px] text-gray-400 tracking-wider uppercase mb-1">
                <span><?= htmlspecialchars($item['series']) ?></span>
                <span><?= htmlspecialchars($item['sku']) ?></span>
            </div>
            <h2 class="text-base font-semibold group-hover:underline cursor-pointer"
                onclick='openProductModal(<?= json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $displayRank ?>)'>
                <?= htmlspecialchars($item['name']) ?>
            </h2>
            <div class="mt-3 flex items-center gap-2 text-xs text-gray-600 dark:text-neutral-400">
                <span class="w-4 h-4 rounded-full border border-gray-300 inline-block" style="background-color: <?= htmlspecialchars($item['color_code']) ?>;"></span>
                <span><?= htmlspecialchars($item['color_name']) ?></span>
                <span>|</span>
                <span><?= htmlspecialchars($item['frame_shape']) ?></span>
            </div>
        </div>
        <div class="mt-5 pt-4 border-t border-gray-100 dark:border-neutral-800 flex items-center justify-between gap-2">
            <div>
                <span class="text-[10px] text-gray-400 block">Termasuk Lensa</span>
                <span class="text-base font-bold"><?= formatRupiah($item['price']) ?></span>
            </div>
            <div class="flex items-center gap-1.5">
                <button onclick='openProductModal(<?= json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $displayRank ?>)'
                        class="text-xs font-semibold tracking-wider uppercase border border-gray-300 dark:border-neutral-700 px-3 py-2 hover:border-black dark:hover:border-white transition">
                    Lihat
                </button>
                <button onclick="prosesBeli(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>')"
                        class="text-xs font-semibold tracking-wider uppercase bg-black text-white dark:bg-white dark:text-black px-3.5 py-2 hover:opacity-80 transition">
                    Beli
                </button>
            </div>
        </div>
    </div>
</article>
<?php endforeach; ?>