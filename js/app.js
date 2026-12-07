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
 * Mengirim request JSON atau multipart ke endpoint PHP dengan session cookie.
 */
async function api(path, options = {}) {
    const isFormData = Object.prototype.toString.call(options.body) === '[object FormData]';
    const headers = new Headers(options.headers || {});
    if (isFormData) {
        headers.delete('Content-Type');
    } else if (!headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(`${API}/${path}`, {
        credentials: 'same-origin',
        cache: 'no-store',
        ...options,
        headers,
        body: options.body ? (isFormData ? options.body : JSON.stringify(options.body)) : undefined,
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

    if (isAdmin()) {
        navCollapse.querySelector('a[href="wishlist.html"]')?.closest('li')?.remove();
        navCollapse.querySelector('a[href="riwayat.html"]')?.closest('li')?.remove();
    }

    const loginBtn = navCollapse.querySelector('a[href="login.html"]');
    if (loginBtn && USER) {
        const firstName = USER.nama.split(' ')[0];
        loginBtn.outerHTML = `
            <span class="small me-2">Hai, ${firstName}</span>
            <button type="button" onclick="bukaResetPasswordModal()" class="btn btn-line btn-sm me-2">Reset Password</button>
            <a href="#" onclick="logout(); return false" class="btn btn-line me-2">Keluar</a>
        `;
    }
}

/**
 * Membuka modal ubah/reset password untuk pengguna yang sedang login.
 */
function bukaResetPasswordModal() {
    if (!document.getElementById('userResetPwModal')) {
        const wrap = document.createElement('div');
        wrap.innerHTML = `
            <div class="modal fade" id="userResetPwModal" tabindex="-1">
                <div class="modal-dialog">
                    <form class="modal-content" id="userResetPwForm">
                        <div class="modal-header">
                            <h5 class="modal-title serif">Reset / Ubah Password</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3" id="oldPwGroup">
                                <label class="form-label">Kata sandi saat ini</label>
                                <input type="password" class="form-control" id="uOldPw" placeholder="Masukkan kata sandi lama">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Kata sandi baru (minimal 6 karakter)</label>
                                <input type="password" class="form-control" id="uNewPw" minlength="6" required placeholder="Masukkan kata sandi baru">
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Konfirmasi kata sandi baru</label>
                                <input type="password" class="form-control" id="uConfirmPw" minlength="6" required placeholder="Ulangi kata sandi baru">
                            </div>
                            <div id="uPwMsg" class="small mt-2"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-line" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-brand">Simpan Password</button>
                        </div>
                    </form>
                </div>
            </div>
        `;
        document.body.appendChild(wrap.firstElementChild);

        document.getElementById('userResetPwForm').onsubmit = async e => {
            e.preventDefault();
            const msg = document.getElementById('uPwMsg');
            const oldPw = document.getElementById('uOldPw').value;
            const newPw = document.getElementById('uNewPw').value;
            const confPw = document.getElementById('uConfirmPw').value;
            msg.className = 'small mt-2 text-danger';

            if (newPw !== confPw) {
                msg.textContent = 'Konfirmasi kata sandi tidak cocok.';
                return;
            }
            const r = await api('auth.php?aksi=change_password', {
                method: 'POST',
                body: { old_password: oldPw, new_password: newPw }
            });
            if (!r.ok) {
                msg.textContent = r.data.message || 'Gagal mengubah password.';
                return;
            }
            msg.className = 'small mt-2 text-success';
            msg.textContent = r.data.message;
            e.target.reset();
        };
    }

    const oldGroup = document.getElementById('oldPwGroup');
    if (oldGroup) {
        oldGroup.classList.toggle('d-none', USER?.auth_provider === 'google');
    }
    document.getElementById('uPwMsg').textContent = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('userResetPwModal')).show();
}

/**
 * Mengakhiri sesi login dan mengarahkan kembali ke beranda.
 */
async function logout() {
    try {
        await api('auth.php?aksi=logout', { method: 'POST' });
    } catch (err) {
        console.warn('Logout error:', err);
    } finally {
        USER = null;
        WISH = [];
        location.href = 'index.html';
    }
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
                m: h.skor_kecocokan ?? 90,
                i: h.foto || '',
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

const petPhotoUrl = value => {
    const path = String(value || '').replace(/\\/g, '/');
    if (/^uploads\/hewan\/[a-f0-9]{32}\.(?:jpg|png|webp)$/i.test(path)) return path;
    if (/^[a-z0-9_-]+\.(?:jpe?g|png|webp)$/i.test(path)) return `img/${path}`;
    if (/^[a-z0-9_-]+$/i.test(path)) return `img/${path}.jpg`;
    return '';
};

const photo = (p, extraClass = '') => `
    <div class="photo ${extraClass}">
        <span></span>
        <img src="${petPhotoUrl(p.i)}" alt="${p.n}" onerror="this.remove()">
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
