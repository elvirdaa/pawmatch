// ============================================================================
// PawMatch Frontend Core (js/app.js)
// State global, helper API, komponen UI bersama, dan manajemen sesi.
// ============================================================================

const API = 'api';

let PETS = [];
let USER = null;
let WISH = [];

const $ = selector => document.querySelector(selector);
const wl = () => WISH;
const isAdmin = () => Boolean(USER && USER.role === 'admin');

// ----------------------------------------------------------------------------
// Helper HTTP / Backend API
// ----------------------------------------------------------------------------

/**
 * Mengirim request JSON ke endpoint PHP dengan session cookie.
 */
async function api(path, options = {}) {
    const response = await fetch(`${API}/${path}`, {
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        ...options,
        body: options.body ? JSON.stringify(options.body) : undefined,
    });

    let data = {};
    try {
        data = await response.json();
    } catch {
        // Biarkan data kosong jika respons bukan JSON
    }

    return { ok: response.ok, status: response.status, data };
}

// ----------------------------------------------------------------------------
// Manajemen Sesi & Data Awal
// ----------------------------------------------------------------------------

/**
 * Memuat sesi user saat ini, daftar wishlist, dan menyesuaikan navbar.
 */
async function loadSession() {
    try {
        const me = await api('auth.php?aksi=me');
        USER = me.data.user || null;

        if (USER) {
            const wishlistRes = await api('wishlist.php');
            if (wishlistRes.ok) {
                WISH = wishlistRes.data;
            }
        }
    } catch (err) {
        console.warn('Gagal memeriksa sesi:', err);
    }

    updateNavbarSession();
}

/**
 * Menyesuaikan tautan navbar berdasarkan status login dan role user.
 */
function updateNavbarSession() {
    const navCollapse = document.querySelector('#nav .navbar-collapse');
    if (!navCollapse) return;

    const adminLink = navCollapse.querySelector('a[href="dashboard.html"]');
    if (adminLink) {
        adminLink.onclick = event => {
            if (!isAdmin()) {
                event.preventDefault();
                alert('Silakan login sebagai Admin untuk membuka Admin Panel.');
                location.href = 'login.html';
            }
        };
    }

    if (isAdmin()) {
        navCollapse.querySelector('a[href="wishlist.html"]')?.closest('li')?.remove();
        navCollapse.querySelector('a[href="riwayat.html"]')?.closest('li')?.remove();
    }

    const loginBtn = navCollapse.querySelector('a[href="login.html"]');
    if (loginBtn && USER) {
        const firstName = USER.nama.split(' ')[0];
        loginBtn.outerHTML = `
            <span class="small me-2">Hai, ${firstName}</span>
            <a href="#" onclick="logout(); return false" class="btn btn-line me-2">Keluar</a>
        `;
    }
}

/**
 * Mengakhiri sesi login dan mengarahkan kembali ke beranda.
 */
async function logout() {
    await api('auth.php?aksi=logout');
    location.href = 'index.html';
}

/**
 * Memuat sesi user dan daftar hewan dari database melalui api/hewan.php.
 */
async function loadPets() {
    try {
        await loadSession();

        const response = await fetch(`${API}/hewan.php`, { credentials: 'same-origin' });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const rows = await response.json();
        if (Array.isArray(rows)) {
            PETS = rows.map(h => ({
                id: +h.id,
                n: h.nama,
                t: h.jenis,
                b: h.ras,
                a: h.umur,
                g: h.jenis_kelamin,
                w: h.berat || '',
                l: h.lokasi,
                e: '',
                m: h.skor_kecocokan ?? 90,
                i: (h.foto || '').replace(/\.\w+$/, ''),
                d: h.deskripsi,
                s: h.status,
            }));
        }
    } catch (err) {
        console.error('Gagal memuat data hewan dari database:', err);
    }
}

// ----------------------------------------------------------------------------
// Fitur Wishlist
// ----------------------------------------------------------------------------

/**
 * Menambah atau menghapus hewan dari wishlist user yang sedang login.
 */
async function toggleWish(id, btn) {
    if (!USER) {
        alert('Silakan login dulu untuk menyimpan favorit.');
        location.href = 'login.html';
        return;
    }

    const res = await api('wishlist.php', {
        method: 'POST',
        body: { hewan_id: id },
    });

    if (!res.ok) {
        alert(res.data.message || 'Gagal memperbarui wishlist.');
        return;
    }

    WISH = res.data.status === 'added'
        ? [...WISH, id]
        : WISH.filter(itemId => itemId != id);

    if (!btn) {
        render();
        return;
    }

    const saved = WISH.includes(id);
    btn.classList.toggle('on', saved);
    btn.textContent = btn.classList.contains('heart')
        ? (saved ? '♥' : '♡')
        : (saved ? '♥ Wishlist' : '♡ Wishlist');
}

// ----------------------------------------------------------------------------
// Komponen UI Bersama (Navbar, Footer, Kartu Hewan)
// ----------------------------------------------------------------------------

const photo = (p, extraClass = '') => `
    <div class="photo ${extraClass}">
        <span>${p.e}</span>
        <img src="img/${p.i}.jpg" alt="${p.n}" onerror="this.remove()">
    </div>
`;

/**
 * Merender navbar dan footer pada halaman pengguna.
 */
function nav(activePage) {
    const menus = [
        ['index', 'Beranda'],
        ['hewan', 'Cari Hewan'],
        ['detail', 'Rekomendasi'],
        ['wishlist', 'Favorit'],
        ['riwayat', 'Riwayat Adopsi'],
    ];

    const menuItems = menus
        .map(([slug, label]) => `
            <li>
                <a class="nav-link pill ${slug === activePage ? 'active' : ''}" href="${slug}.html">
                    ${label}
                </a>
            </li>
        `)
        .join('');

    $('#nav').innerHTML = `
        <nav class="navbar navbar-expand-lg sticky-top">
            <div class="container">
                <a class="logo navbar-brand" href="index.html">
                    <img src="img/logo.png" alt="PawMatch" class="logo-img">
                    <span><b>PawMatch</b></span>
                </a>
                <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#m">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="m">
                    <ul class="navbar-nav mx-auto gap-1">${menuItems}</ul>
                    <a href="dashboard.html" class="nav-link me-2">Admin Panel</a>
                    <a href="login.html" class="btn btn-line me-2">Masuk</a>
                </div>
            </div>
        </nav>
    `;

    const footEl = $('#foot');
    if (footEl) {
        footEl.innerHTML = `
            <footer>
                <div class="container">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <b class="serif fs-4" style="color:var(--brand)">PawMatch</b>
                            <p class="small text-secondary mt-2">
                                Platform digital yang menghubungkan calon adopter dengan hewan dari shelter terverifikasi di seluruh Indonesia.
                            </p>
                        </div>
                        <div class="col-6 col-md-2">
                            <h6>Mitra Shelter</h6>
                            <a href="#">DKI Jakarta</a>
                            <a href="#">Bandung Raya</a>
                            <a href="#">Surabaya</a>
                        </div>
                        <div class="col-6 col-md-3">
                            <h6>Komitmen & Panduan</h6>
                            <a href="#">Proses Verifikasi Adopsi</a>
                            <a href="#">Panduan Adopsi</a>
                            <a href="#">Kebijakan Privasi</a>
                        </div>
                        <div class="col-6 col-md-3">
                            <h6>Komunitas</h6>
                            <a href="#">Cerita Sukses PawMatch</a>
                            <a href="#">Program Relawan</a>
                            <a href="#">Instagram</a>
                        </div>
                    </div>
                    <hr>
                    <small class="text-secondary">© 2026 PawMatch Indonesia. Seluruh hak cipta dilindungi undang-undang.</small>
                </div>
            </footer>
        `;
    }
}

/**
 * Menghasilkan HTML kartu hewan untuk beranda dan halaman pencarian.
 */
function card(p, col = 'col-6 col-lg-3') {
    const saved = wl().includes(p.id);
    const admin = isAdmin();
    const wishBtn = admin
        ? ''
        : `<button class="heart ${saved ? 'on' : ''}" onclick="toggleWish(${p.id}, this)" aria-label="Favorit">${saved ? '♥' : '♡'}</button>`;

    return `
        <div class="${col}">
            <div class="pet-card">
                <div class="pet-img">
                    ${photo(p)}
                    <span class="match">${p.m}% Match</span>
                    ${wishBtn}
                </div>
                <div class="pet-body">
                    <h3 class="h5 mb-0">${p.n}</h3>
                    <small class="text-secondary">${p.b} • ${p.a}</small>
                    <div class="my-2">
                        <span class="chip">${p.t}</span>
                        <span class="chip">${p.g}</span>
                        <span class="chip">📍 ${p.l}</span>
                    </div>
                    <p class="small text-secondary">${p.d}</p>
                    <a href="detail.html?id=${p.id}" class="btn btn-brand w-100">
                        ${admin ? 'Lihat Profil' : 'Lihat Profil & Adopsi'}
                    </a>
                </div>
            </div>
        </div>
    `;
}
