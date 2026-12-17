/**
- File script.js (External JavaScript)
- Berisi manipulasi DOM, Event Listener, Theme Switcher (Dark/Light Mode),
- Jam & Tanggal Real-time, Scroll to Top, jQuery AJAX, dan Slider Model.
 */

// 1. Fungsi Theme Switcher (Dark Mode & Light Mode)
function setDarkMode() {
    document.documentElement.classList.add('dark');
    localStorage.setItem('theme', 'dark');
    updateThemeButtons('dark');
}

function setLightMode() {
    document.documentElement.classList.remove('dark');
    localStorage.setItem('theme', 'light');
    updateThemeButtons('light');
}

function updateThemeButtons(mode) {
    const btnDark = document.getElementById('btnDark');
    const btnLight = document.getElementById('btnLight');
    if (!btnDark || !btnLight) return;

    if (mode === 'dark') {
        btnDark.classList.add('ring-2', 'ring-amber-400', 'bg-neutral-800', 'text-amber-400');
        btnLight.classList.remove('ring-2', 'ring-black', 'bg-gray-200');
    } else {
        btnLight.classList.add('ring-2', 'ring-black', 'bg-gray-200');
        btnDark.classList.remove('ring-2', 'ring-amber-400', 'bg-neutral-800', 'text-amber-400');
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const savedTheme = localStorage.getItem('theme') || 'light';
    if (savedTheme === 'dark') {
        setDarkMode();
    } else {
        setLightMode();
    }

    const btnDark = document.getElementById('btnDark');
    const btnLight = document.getElementById('btnLight');

    if (btnDark) btnDark.addEventListener('click', setDarkMode);
    if (btnLight) btnLight.addEventListener('click', setLightMode);

    updateClock();
    setInterval(updateClock, 1000);

    // Jalankan Slider Model (1 tampilan penuh bisa digeser beda orang)
    createSlider({
        trackId: 'modelSlides',
        prevId: 'modelPrev',
        nextId: 'modelNext',
        dotSelector: '.model-dot',
        interval: 6000
    });
});

// 2. Fungsi Tanggal & Jam Real-time
function updateClock() {
    const clockEl = document.getElementById('liveClock');
    if (!clockEl) return;

    const waktu = new Date();
    const tgl = String(waktu.getDate()).padStart(2, '0');
    const bln = String(waktu.getMonth() + 1).padStart(2, '0');
    const thn = waktu.getFullYear();
    const jam = String(waktu.getHours()).padStart(2, '0');
    const mnt = String(waktu.getMinutes()).padStart(2, '0');
    const dtk = String(waktu.getSeconds()).padStart(2, '0');

    clockEl.innerHTML = `${tgl}/${bln}/${thn} ${jam}:${mnt}:${dtk}`;
}

// 3. Fungsi Scroll to Top
window.addEventListener('scroll', function () {
    const scrollBtn = document.getElementById('scrollTopBtn');
    if (!scrollBtn) return;

    if (window.scrollY > 300) {
        scrollBtn.classList.remove('hidden');
        scrollBtn.classList.add('flex');
    } else {
        scrollBtn.classList.add('hidden');
        scrollBtn.classList.remove('flex');
    }
});

function scrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// 4. Fungsi Modal Preview Produk & Validasi Pembelian Sebelum Login
let currentSelectedProduct = null;

function openProductModal(product, rank) {
    currentSelectedProduct = product;

    document.getElementById('modalImg').src = product.image_url;
    document.getElementById('modalRank').textContent = 'RANKING NO. ' + rank;
    document.getElementById('modalSeries').textContent = product.series;
    document.getElementById('modalName').textContent = product.name;
    document.getElementById('modalSku').textContent = 'SKU: ' + product.sku;
    document.getElementById('modalPrice').textContent = 'Rp ' + Number(product.price).toLocaleString('id-ID');
    document.getElementById('modalDesc').textContent = product.description;
    document.getElementById('modalShape').textContent = product.frame_shape;
    document.getElementById('modalMaterial').textContent = product.material;
    document.getElementById('modalColor').textContent = product.color_name;
    document.getElementById('modalWeight').textContent = product.weight_grams + ' g';

    const modal = document.getElementById('productModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeProductModal() {
    const modal = document.getElementById('productModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

// 5. Logika Pembelian: Cek apakah user sudah login!
function prosesBeli(productId, productName) {
    if (!IS_LOGGED_IN) {
        showToast('Anda harus LOGIN terlebih dahulu untuk membeli kacamata!', 'warning');
        setTimeout(() => {
            window.location.href = 'login.php?redirect=index.php';
        }, 1400);
        return;
    }

    $.ajax({
        url: 'beli.php',
        type: 'POST',
        dataType: 'json',
        data: { product_id: productId },
        success: function (response) {
            if (response.status === 'success') {
                showToast(response.message, 'success');
                closeProductModal();
            } else {
                showToast(response.message, 'error');
            }
        },
        error: function () {
            showToast('Terjadi kesalahan saat memproses pesanan.', 'error');
        }
    });
}

// Helper Notifikasi Toast
function showToast(message, type = 'info') {
    const toast = document.getElementById('toastNotification');
    if (!toast) return;

    toast.textContent = message;
    toast.className = 'fixed bottom-6 left-1/2 -translate-x-1/2 z-50 px-6 py-3 rounded shadow-xl text-xs font-semibold tracking-wider transition-all duration-300 ';

    if (type === 'success') {
        toast.className += 'bg-emerald-600 text-white';
    } else if (type === 'warning') {
        toast.className += 'bg-amber-500 text-black';
    } else {
        toast.className += 'bg-red-600 text-white';
    }

    toast.classList.remove('hidden');
    setTimeout(() => {
        toast.classList.add('hidden');
    }, 3000);
}

// 6. Fitur Live Search Menggunakan jQuery AJAX
$(document).ready(function () {
    $('#liveSearchInput').on('keyup', function () {
        const keyword = $(this).val();
        const category = $('#activeCategory').val();

        $.ajax({
            url: 'ajax_search.php',
            type: 'GET',
            data: { q: keyword, category: category },
            success: function (htmlResponse) {
                $('#productGridContainer').html(htmlResponse);
            }
        });
    });
});

// 7. Fungsi Slider Model (Tombol Panah, Titik Indikator, Auto-slide, & Touch Swipe)
function createSlider({ trackId, prevId, nextId, dotSelector, interval = 6000 }) {
    const slidesContainer = document.getElementById(trackId);
    if (!slidesContainer) return;

    const dots = document.querySelectorAll(dotSelector);
    const totalSlides = dots.length;
    let currentIndex = 0;
    let autoSlide;
    let startX = 0;

    function goToSlide(index) {
        currentIndex = (index + totalSlides) % totalSlides;
        slidesContainer.style.transform = `translateX(-${currentIndex * 100}%)`;
        dots.forEach((dot, i) => {
            if (i === currentIndex) {
                dot.classList.remove('w-2', 'bg-white/40');
                dot.classList.add('w-6', 'bg-white');
            } else {
                dot.classList.remove('w-6', 'bg-white');
                dot.classList.add('w-2', 'bg-white/40');
            }
        });
    }

    function startAutoSlide() {
        autoSlide = setInterval(() => goToSlide(currentIndex + 1), interval);
    }

    function resetAutoSlide() {
        clearInterval(autoSlide);
        startAutoSlide();
    }

    const btnNext = document.getElementById(nextId);
    const btnPrev = document.getElementById(prevId);

    if (btnNext) {
        btnNext.addEventListener('click', () => {
            goToSlide(currentIndex + 1);
            resetAutoSlide();
        });
    }

    if (btnPrev) {
        btnPrev.addEventListener('click', () => {
            goToSlide(currentIndex - 1);
            resetAutoSlide();
        });
    }

    dots.forEach(dot => {
        dot.addEventListener('click', () => {
            goToSlide(Number(dot.dataset.index));
            resetAutoSlide();
        });
    });

    // Dukungan geser (touch swipe) di perangkat layar sentuh
    slidesContainer.addEventListener('touchstart', (e) => {
        startX = e.touches[0].clientX;
    }, { passive: true });

    slidesContainer.addEventListener('touchend', (e) => {
        const diffX = startX - e.changedTouches[0].clientX;
        if (Math.abs(diffX) > 45) {
            if (diffX > 0) {
                goToSlide(currentIndex + 1);
            } else {
                goToSlide(currentIndex - 1);
            }
            resetAutoSlide();
        }
    }, { passive: true });

    startAutoSlide();
}