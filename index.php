<?php
session_start();
require_once 'koneksi.php';

// Cek status login dari Session
$isLoggedIn = isset($_SESSION['user_id']);
$username   = $_SESSION['username'] ?? '';
$role       = $_SESSION['role'] ?? '';

// Hitung jumlah item keranjang untuk user yang sedang login
$cartCount = 0;
if ($isLoggedIn && $role !== 'admin') {
    $stmtCart = $conn->prepare("SELECT COALESCE(SUM(qty), 0) AS total_qty FROM cart_items WHERE user_id = ?");
    $stmtCart->bind_param("i", $_SESSION['user_id']);
    $stmtCart->execute();
    $cartCount = (int)($stmtCart->get_result()->fetch_assoc()['total_qty'] ?? 0);
    $stmtCart->close();
}

// Filter kategori
$selectedCategory = isset($_GET['category']) ? trim($_GET['category']) : 'All';
$allowedCategories = ['All', 'Men', 'Women', 'Kids', 'Sunglasses'];
if (!in_array($selectedCategory, $allowedCategories)) {
    $selectedCategory = 'All';
}

// Ambil data produk menggunakan Prepared Statement
if ($selectedCategory === 'All') {
    $stmt = $conn->prepare("SELECT * FROM products ORDER BY rank_position ASC, id ASC");
} else {
    $stmt = $conn->prepare("SELECT * FROM products WHERE category = ? ORDER BY rank_position ASC, id ASC");
    $stmt->bind_param("s", $selectedCategory);
}
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OPTIKDAYS | Ranking Kacamata Terpopuler</title>
    <script>
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
        }
    </script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Montserrat:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bg-white text-neutral-900 dark:bg-neutral-950 dark:text-neutral-100 transition-colors duration-300 flex flex-col min-h-screen">

    <!-- Header Navigation -->
    <header class="border-b border-gray-200 dark:border-neutral-800 sticky top-0 bg-white/95 dark:bg-neutral-950/95 backdrop-blur-md z-30 transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="index.php" class="font-heading text-xl sm:text-2xl font-bold tracking-widest flex items-center gap-2">
                <span>OPTIKDAYS</span>
                <span class="text-[10px] font-normal border border-current px-1.5 py-0.5 tracking-normal">semarang</span>
            </a>

            <nav class="hidden lg:flex space-x-6 text-xs font-semibold tracking-widest uppercase">
                <a href="?category=All" class="hover:opacity-60 transition <?= $selectedCategory === 'All' ? 'border-b-2 border-black dark:border-white pb-1' : '' ?>">Semua</a>
                <a href="?category=Men" class="hover:opacity-60 transition <?= $selectedCategory === 'Men' ? 'border-b-2 border-black dark:border-white pb-1' : '' ?>">Pria</a>
                <a href="?category=Women" class="hover:opacity-60 transition <?= $selectedCategory === 'Women' ? 'border-b-2 border-black dark:border-white pb-1' : '' ?>">Wanita</a>
                <a href="?category=Kids" class="hover:opacity-60 transition <?= $selectedCategory === 'Kids' ? 'border-b-2 border-black dark:border-white pb-1' : '' ?>">Anak</a>
                <a href="?category=Sunglasses" class="hover:opacity-60 transition <?= $selectedCategory === 'Sunglasses' ? 'border-b-2 border-black dark:border-white pb-1' : '' ?>">Sunglasses</a>
            </nav>

            <div class="flex items-center gap-2.5 sm:gap-3">
                <!-- Live Search Input (AJAX) -->
                <div class="hidden sm:flex items-center border-b border-gray-300 dark:border-neutral-700 focus-within:border-black dark:focus-within:border-white py-1">
                    <input type="hidden" id="activeCategory" value="<?= htmlspecialchars($selectedCategory) ?>">
                    <input 
                        type="text" 
                        id="liveSearchInput" 
                        placeholder="Cari live SKU / Model..." 
                        class="text-xs bg-transparent focus:outline-none w-32 md:w-44 placeholder-gray-400"
                    >
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>

                <!-- Minimalist Theme Toggle -->
                <div class="flex items-center">
                    <button id="btnDark" type="button" title="Aktifkan Dark Mode" aria-label="Aktifkan Dark Mode"
                            class="inline-flex dark:hidden items-center justify-center w-8 h-8 rounded-full border border-neutral-200 !bg-transparent !text-neutral-500 !opacity-100 hover:!bg-neutral-100 hover:!text-neutral-900 hover:border-neutral-300 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z"></path>
                        </svg>
                    </button>
                    <button id="btnLight" type="button" title="Aktifkan Light Mode" aria-label="Aktifkan Light Mode"
                            class="hidden dark:inline-flex items-center justify-center w-8 h-8 rounded-full border border-neutral-800 !bg-transparent !text-neutral-400 !opacity-100 hover:!bg-neutral-800 hover:!text-neutral-100 hover:border-neutral-700 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364-6.364l-1.414 1.414M7.05 16.95l-1.414 1.414m12.728 0l-1.414-1.414M7.05 7.05L5.636 5.636M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path>
                        </svg>
                    </button>
                </div>

                <!-- User Session Status -->
                <?php if ($isLoggedIn): ?>
                    <div class="flex items-center gap-2 text-xs">
                        <?php if ($role === 'admin'): ?>
                            <a href="admin.php" class="bg-amber-500 text-black font-bold px-3 py-1.5 rounded uppercase tracking-wider hover:bg-amber-400 transition">
                                Admin Panel
                            </a>
                        <?php else: ?>
                            <!-- Ikon Keranjang dengan Badge Live -->
                            <a href="profil.php?tab=keranjang" title="Keranjang Saya" aria-label="Keranjang Saya"
                               class="relative inline-flex items-center justify-center w-8 h-8 rounded-full border border-neutral-200 dark:border-neutral-800 text-neutral-600 dark:text-neutral-300 hover:border-black dark:hover:border-white transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m12-9l2 9M9 21a1 1 0 100-2 1 1 0 000 2zm8 0a1 1 0 100-2 1 1 0 000 2z"></path>
                                </svg>
                                <span id="cartBadge"
                                      class="<?= $cartCount > 0 ? 'flex' : 'hidden' ?> absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 items-center justify-center rounded-full bg-black text-white dark:bg-white dark:text-black text-[10px] font-bold leading-none">
                                    <?= $cartCount ?>
                                </span>
                            </a>

                            <!-- Tombol Profil Saya -->
                            <a href="profil.php" title="Profil & Pesanan Saya"
                               class="inline-flex items-center gap-1.5 border border-neutral-200 dark:border-neutral-800 px-2.5 py-1 rounded-full hover:border-black dark:hover:border-white transition">
                                <span class="w-5 h-5 rounded-full bg-black text-white dark:bg-white dark:text-black text-[10px] font-bold flex items-center justify-center uppercase">
                                    <?= htmlspecialchars(strtoupper(substr($username, 0, 1))) ?>
                                </span>
                                <span class="hidden md:inline font-semibold max-w-[90px] truncate"><?= htmlspecialchars($username) ?></span>
                            </a>
                        <?php endif; ?>
                        <a href="logout.php" class="border border-red-500 text-red-500 hover:bg-red-500 hover:text-white px-3 py-1.5 rounded font-semibold uppercase tracking-wider transition">
                            Logout
                        </a>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="bg-black text-white dark:bg-white dark:text-black text-xs font-semibold px-4 py-2 rounded uppercase tracking-wider hover:opacity-80 transition">
                        Login
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- FULL-WIDTH MODEL SLIDER -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 w-full" aria-label="Model Pemakai Kacamata">
        <div class="relative overflow-hidden rounded-xl border border-gray-200 dark:border-neutral-800 shadow-lg select-none">
            <div id="modelSlides" class="flex transition-transform duration-500 ease-in-out">
                
                <!-- Slide Model 1 -->
                <div class="min-w-full relative h-[380px] sm:h-[480px] bg-neutral-900">
                    <img 
                        src="img/model1.jpg" 
                        alt="Model Kacamata 1" 
                        onerror="this.src='https://placehold.co/1200x560/171717/FFFFFF?text=Simpan+Foto+Orang+1+di+img/model1.jpg'"
                        class="w-full h-full object-cover object-center"
                    >
                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-10 left-8 sm:bottom-12 sm:left-14 z-10">
                        <span class="block text-amber-400 text-[11px] font-bold tracking-widest uppercase mb-1">Lookbook 01</span>
                        <h2 class="text-white text-4xl sm:text-5xl font-bold tracking-tight mb-4">Men</h2>
                        <a href="?category=Men#katalog" class="inline-flex items-center gap-2 bg-white text-black text-[11px] font-bold tracking-widest uppercase px-6 py-3 shadow-md hover:bg-neutral-200 transition">
                            <span>DISCOVER</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                </div>

                <!-- Slide Model 2 -->
                <div class="min-w-full relative h-[380px] sm:h-[480px] bg-neutral-800">
                    <img 
                        src="img/model2.jpg" 
                        alt="Model Kacamata 2" 
                        onerror="this.src='https://placehold.co/1200x560/1e293b/FFFFFF?text=Simpan+Foto+Orang+2+di+img/model2.jpg'"
                        class="w-full h-full object-cover object-center"
                    >
                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-10 left-8 sm:bottom-12 sm:left-14 z-10">
                        <span class="block text-blue-300 text-[11px] font-bold tracking-widest uppercase mb-1">Lookbook 02</span>
                        <h2 class="text-white text-4xl sm:text-5xl font-bold tracking-tight mb-4">Women</h2>
                        <a href="?category=Women#katalog" class="inline-flex items-center gap-2 bg-white text-black text-[11px] font-bold tracking-widest uppercase px-6 py-3 shadow-md hover:bg-neutral-200 transition">
                            <span>DISCOVER</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                </div>

                <!-- Slide Model 3 -->
                <div class="min-w-full relative h-[380px] sm:h-[480px] bg-stone-900">
                    <img 
                        src="img/model3.jpg" 
                        alt="Model Kacamata 3" 
                        onerror="this.src='https://placehold.co/1200x560/451a03/FFFFFF?text=Simpan+Foto+Orang+3+di+img/model3.jpg'"
                        class="w-full h-full object-cover object-center"
                    >
                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-10 left-8 sm:bottom-12 sm:left-14 z-10">
                        <span class="block text-orange-300 text-[11px] font-bold tracking-widest uppercase mb-1">Lookbook 03</span>
                        <h2 class="text-white text-4xl sm:text-5xl font-bold tracking-tight mb-4">Sunglasses</h2>
                        <a href="?category=Sunglasses#katalog" class="inline-flex items-center gap-2 bg-white text-black text-[11px] font-bold tracking-widest uppercase px-6 py-3 shadow-md hover:bg-neutral-200 transition">
                            <span>DISCOVER</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                </div>

            </div>

            <button id="modelPrev" type="button" aria-label="Model sebelumnya"
                    class="flex absolute left-3 sm:left-4 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/45 hover:bg-black/80 text-white items-center justify-center transition z-20">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
            </button>
            <button id="modelNext" type="button" aria-label="Model berikutnya"
                    class="flex absolute right-3 sm:right-4 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/45 hover:bg-black/80 text-white items-center justify-center transition z-20">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
            </button>

            <div id="modelDots" class="absolute bottom-5 right-8 sm:right-12 flex items-center gap-2 z-20">
                <button type="button" class="model-dot w-6 h-2 rounded-full bg-white transition-all" data-index="0" aria-label="Model 1"></button>
                <button type="button" class="model-dot w-2 h-2 rounded-full bg-white/40 hover:bg-white/70 transition-all" data-index="1" aria-label="Model 2"></button>
                <button type="button" class="model-dot w-2 h-2 rounded-full bg-white/40 hover:bg-white/70 transition-all" data-index="2" aria-label="Model 3"></button>
            </div>
        </div>
    </section>

    <!-- Hero Title Section -->
    <section id="katalog" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-8 text-center">
        <h1 class="font-heading text-3xl sm:text-4xl font-bold tracking-widest uppercase mb-3">RANKING KACAMATA</h1>
        <p class="text-sm text-gray-500 dark:text-neutral-400 max-w-xl mx-auto">
            Jelajahi bingkai terpopuler minggu ini. Pengunjung dapat melihat detail seluruh koleksi, dan silakan <strong>Login</strong> untuk menambahkan ke keranjang atau memesan.
        </p>

        <!-- Category Filter Tabs -->
        <div class="mt-8 flex flex-wrap justify-center gap-2 sm:gap-3">
            <?php
            $tabs = ['All' => 'ALL RANKING', 'Men' => 'MEN', 'Women' => 'WOMEN', 'Kids' => 'KIDS', 'Sunglasses' => 'SUNGLASSES'];
            foreach ($tabs as $key => $label):
                $isActive = ($selectedCategory === $key);
            ?>
                <a href="?category=<?= urlencode($key) ?>#katalog"
                   class="px-5 py-2.5 text-xs font-semibold tracking-widest border transition duration-200 <?= $isActive ? 'bg-black text-white border-black dark:bg-white dark:text-black dark:border-white' : 'bg-transparent text-gray-700 dark:text-neutral-300 border-gray-300 dark:border-neutral-700 hover:border-black dark:hover:border-white' ?>">
                    <?= $label ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Main Product Ranking Grid -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-20 flex-grow w-full">
        <div id="productGridContainer" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-12">
            <?php if (empty($products)): ?>
                <div class="col-span-full text-center py-16 border border-dashed border-gray-300 dark:border-neutral-700">
                    <p class="text-gray-500 text-sm">Belum ada produk kacamata pada kategori ini.</p>
                </div>
            <?php else: ?>
                <?php foreach ($products as $index => $item): 
                    $displayRank = ($selectedCategory === 'All') ? ($index + 1) : $item['rank_position'];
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
                        <img 
                            src="<?= htmlspecialchars($item['image_url']) ?>" 
                            alt="<?= htmlspecialchars($item['name']) ?>" 
                            class="product-img w-full h-full object-cover object-center transition-transform duration-500"
                            loading="lazy"
                        >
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
                                <button 
                                    type="button"
                                    onclick='openProductModal(<?= json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $displayRank ?>)'
                                    class="text-xs font-semibold tracking-wider uppercase border border-gray-300 dark:border-neutral-700 px-2.5 py-2 hover:border-black dark:hover:border-white transition">
                                    Lihat
                                </button>
                                <button 
                                    type="button"
                                    title="Tambah ke Keranjang"
                                    aria-label="Tambah ke Keranjang"
                                    onclick="tambahKeKeranjang(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>', false)"
                                    class="inline-flex items-center justify-center border border-gray-300 dark:border-neutral-700 p-2 hover:border-black dark:hover:border-white transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2 9m12-9l2 9M12 7v4m-2-2h4"></path>
                                    </svg>
                                </button>
                                <button 
                                    type="button"
                                    onclick="tambahKeKeranjang(<?= $item['id'] ?>, '<?= htmlspecialchars(addslashes($item['name'])) ?>', true)"
                                    class="text-xs font-semibold tracking-wider uppercase bg-black text-white dark:bg-white dark:text-black px-3 py-2 hover:opacity-80 transition">
                                    Beli
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <!-- Product Detail Modal -->
    <div id="productModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 backdrop-blur-xs p-4">
        <div class="bg-white dark:bg-neutral-900 border dark:border-neutral-700 max-w-2xl w-full overflow-hidden shadow-2xl relative">
            <button onclick="closeProductModal()" class="absolute top-4 right-4 text-gray-500 hover:text-black dark:hover:text-white z-10 bg-white dark:bg-neutral-800 rounded-full p-1.5 border border-gray-200 dark:border-neutral-700">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>

            <div class="grid grid-cols-1 md:grid-cols-2">
                <div class="bg-gray-100 dark:bg-neutral-800 flex items-center justify-center p-4">
                    <img id="modalImg" src="" alt="Preview" class="w-full h-64 object-cover">
                </div>
                <div class="p-6 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-2">
                            <span id="modalRank" class="bg-black text-white dark:bg-white dark:text-black text-[10px] font-bold px-2 py-0.5 tracking-widest">NO. 1</span>
                            <span id="modalSeries" class="text-xs text-gray-500 uppercase tracking-wider"></span>
                        </div>
                        <h3 id="modalName" class="text-xl font-bold mb-1"></h3>
                        <p id="modalSku" class="text-xs text-gray-400 mb-4"></p>
                        <p id="modalPrice" class="text-lg font-bold mb-4"></p>
                        <p id="modalDesc" class="text-xs text-gray-600 dark:text-neutral-300 leading-relaxed mb-4"></p>

                        <table class="w-full text-xs border-t border-gray-100 dark:border-neutral-800">
                            <tr class="border-b border-gray-100 dark:border-neutral-800">
                                <td class="py-2 text-gray-400">Bentuk Bingkai</td>
                                <td id="modalShape" class="py-2 font-medium text-right"></td>
                            </tr>
                            <tr class="border-b border-gray-100 dark:border-neutral-800">
                                <td class="py-2 text-gray-400">Material</td>
                                <td id="modalMaterial" class="py-2 font-medium text-right"></td>
                            </tr>
                            <tr class="border-b border-gray-100 dark:border-neutral-800">
                                <td class="py-2 text-gray-400">Warna</td>
                                <td id="modalColor" class="py-2 font-medium text-right"></td>
                            </tr>
                            <tr>
                                <td class="py-2 text-gray-400">Berat Bingkai</td>
                                <td id="modalWeight" class="py-2 font-medium text-right"></td>
                            </tr>
                        </table>
                    </div>

                    <div class="mt-6 flex gap-2">
                        <button type="button"
                                onclick="if(currentSelectedProduct) tambahKeKeranjang(currentSelectedProduct.id, currentSelectedProduct.name, false)" 
                                class="border border-gray-300 dark:border-neutral-700 text-xs font-semibold tracking-widest uppercase px-3 py-3 hover:border-black dark:hover:border-white transition">
                            + Keranjang
                        </button>
                        <button type="button"
                                onclick="if(currentSelectedProduct) tambahKeKeranjang(currentSelectedProduct.id, currentSelectedProduct.name, true)" 
                                class="flex-1 bg-black text-white dark:bg-white dark:text-black text-xs font-semibold tracking-widest uppercase py-3 hover:opacity-80 transition">
                            <?= $isLoggedIn ? 'Beli Sekarang' : 'Login untuk Membeli' ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scroll to Top Button -->
    <button id="scrollTopBtn" onclick="scrollToTop()" title="Kembali ke Atas"
            class="fixed bottom-6 right-6 z-40 hidden items-center justify-center w-11 h-11 rounded-full bg-black text-white dark:bg-white dark:text-black shadow-lg hover:scale-110 transition">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>
    </button>

    <!-- Toast Notification Container -->
    <div id="toastNotification" class="hidden"></div>
    <div id="cartToast" class="fixed bottom-6 left-6 z-50 hidden max-w-xs bg-black text-white dark:bg-white dark:text-black text-xs font-medium px-4 py-3 rounded shadow-lg"></div>

    <!-- Footer -->
    <footer class="bg-neutral-950 text-neutral-400 pt-12 pb-8 text-xs border-t border-neutral-800">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 pb-10 border-b border-neutral-800/80">
                
                <!-- Kolom 1: Brand -->
                <div>
                    <div class="font-heading text-white text-lg font-bold tracking-widest flex items-center gap-2 mb-3">
                        <span>OPTIKDAYS</span>
                        <span class="text-[10px] font-normal border border-neutral-600 px-1.5 py-0.5 tracking-normal">semarang</span>
                    </div>
                    <p class="text-neutral-400 leading-relaxed max-w-xs">
                        Koleksi bingkai kacamata minimalis dan modern dengan lensa berkualitas tinggi untuk kenyamanan aktivitas harian Anda.
                    </p>
                </div>

                <!-- Kolom 2: Lokasi -->
                <div>
                    <h3 class="text-white font-semibold uppercase tracking-widest text-[11px] mb-3">Lokasi Store</h3>
                    <div class="flex items-start gap-2.5 text-neutral-300">
                        <svg class="w-4 h-4 text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <div>
                            <p class="leading-relaxed">Jl. Pemuda No. 123, Semarang Tengah, Kota Semarang, Jawa Tengah</p>
                            <a href="https://maps.google.com/?q=Semarang+Tengah" target="_blank" rel="noopener noreferrer"
                               class="inline-block mt-2 text-amber-400 hover:underline font-medium">
                                Buka di Google Maps &rarr;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Kolom 3: Instagram & WhatsApp -->
                <div>
                    <h3 class="text-white font-semibold uppercase tracking-widest text-[11px] mb-3">Kontak &amp; Sosial Media</h3>
                    <div class="flex flex-col gap-3">
                        <a href="https://instagram.com/optikdays.id" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-2.5 text-neutral-300 hover:text-white transition w-fit">
                            <svg class="w-4 h-4 text-pink-400 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                            </svg>
                            <span>@optikdays.id</span>
                        </a>

                        <a href="https://wa.me/6281234567890?text=Halo%20OPTIKDAYS,%20saya%20ingin%20bertanya%20tentang%20kacamata" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-2.5 text-neutral-300 hover:text-white transition w-fit">
                            <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.274.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.045.072.045.419-.1.824zm-3.423-14.416c-6.627 0-12 5.373-12 12s5.373 12 12 12 12-5.373 12-12-5.373-12-12-12zm.029 18.88c-1.161 0-2.305-.292-3.318-.844l-3.677.964.984-3.595c-.607-1.052-.927-2.246-.926-3.468.001-3.825 3.113-6.937 6.937-6.937 1.856.001 3.598.723 4.907 2.034 1.31 1.311 2.031 3.054 2.03 4.908-.001 3.825-3.113 6.938-6.937 6.938z"/>
                            </svg>
                            <span>+62 812-3456-7890</span>
                        </a>
                    </div>
                </div>

            </div>

            <!-- Baris Copyright & Waktu Server -->
            <div class="pt-6 flex flex-col md:flex-row justify-between items-center gap-3 text-neutral-500">
                <p>&copy; <?= date('Y') ?> OPTIKDAYS Indonesia. Pemrograman Berbasis Web.</p>
                <div class="flex flex-col sm:flex-row items-center gap-2 sm:gap-4">
                    <p>Buka Setiap Hari: 09.00 – 21.00 WIB</p>
                    <div class="flex items-center gap-2 bg-neutral-900 border border-neutral-800 px-3 py-1.5 rounded font-mono text-[11px] text-neutral-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>Waktu Server:</span>
                        <span id="liveClock" class="text-amber-400 font-semibold">--/--/---- --:--:--</span>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <script>
        const IS_LOGGED_IN = <?= $isLoggedIn ? 'true' : 'false' ?>;
        let cartToastTimer = null;

        function showCartToast(text) {
            const el = document.getElementById('cartToast');
            if (!el) return;
            el.textContent = text;
            el.classList.remove('hidden');
            clearTimeout(cartToastTimer);
            cartToastTimer = setTimeout(() => el.classList.add('hidden'), 2600);
        }

        function tambahKeKeranjang(productId, productName, goCheckout) {
            if (!IS_LOGGED_IN) {
                window.location.href = 'login.php';
                return;
            }

            const body = new URLSearchParams({
                product_id: String(productId),
                qty: '1'
            });

            fetch('keranjang_aksi.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            })
            .then(async (res) => {
                const data = await res.json();
                if (data.require_login) {
                    window.location.href = 'login.php';
                    return;
                }
                if (!res.ok || !data.ok) {
                    showCartToast(data.message || 'Gagal menambahkan ke keranjang.');
                    return;
                }

                const badge = document.getElementById('cartBadge');
                if (badge) {
                    badge.textContent = data.cart_count;
                    badge.classList.remove('hidden');
                    badge.classList.add('flex');
                }

                if (goCheckout) {
                    window.location.href = 'profil.php?tab=keranjang';
                } else {
                    showCartToast(data.message || (productName + ' masuk ke keranjang.'));
                }
            })
            .catch(() => {
                showCartToast('Terjadi kesalahan koneksi saat menambah ke keranjang.');
            });
        }
    </script>
    <script src="script.js"></script>
</body>
</html>