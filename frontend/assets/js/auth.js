
/**
 * HashVote - frontend/assets/js/auth.js
 *
 * Logika autentikasi di sisi frontend: halaman login, registrasi,
 * pengecekan sesi, dan logout. Halaman dikenali lewat atribut
 * data-page pada body.
 *
 * Catatan: frontend hanya mengarahkan halaman. Hak akses tetap
 * diperiksa oleh backend pada setiap endpoint.
 */

const LOGIN_PAGE = "login.html";

const ROLE_HOME_PAGE = {
    admin: "admin/pemilihan/index.html",
    pemilih: "pemilih/dashboard.html",
};

// ---------------------------------------------------------------------
// Sesi
// ---------------------------------------------------------------------

/** Mengambil status sesi dari backend. Mengembalikan data user atau null. */
async function loadSession() {
    const result = await apiGet("auth/login.php");
    if (!result.success) {
        return null;
    }
    setCsrfToken(result.data.csrf_token);
    return result.data.user;
}

/**
 * Dipanggil di halaman yang hanya boleh diakses role tertentu.
 * Jika belum login atau role tidak sesuai, pengguna diarahkan ke login.
 */
async function protectPage(allowedRoles) {
    const user = await loadSession();
    if (user === null || !allowedRoles.includes(user.role)) {
        redirectTo(LOGIN_PAGE);
        return null;
    }
    return user;
}

function redirectToRoleHome(role) {
    const page = ROLE_HOME_PAGE[role];
    if (page) {
        redirectTo(page);
    }
}

/** Keluar dari sistem lalu kembali ke halaman login. */
async function logout() {
    await loadSession(); // memastikan token CSRF sudah terisi
    await apiPost("auth/logout.php", {});
    redirectTo(LOGIN_PAGE);
}

// ---------------------------------------------------------------------
// Bantuan tampilan
// ---------------------------------------------------------------------

function showAlert(elementId, message, type) {
    const el = document.getElementById(elementId);
    if (!el) {
        return;
    }
    el.className = "alert alert-" + (type || "danger");
    el.textContent = message;
}

function hideAlert(elementId) {
    const el = document.getElementById(elementId);
    if (el) {
        el.className = "alert d-none";
        el.textContent = "";
    }
}

function clearFieldErrors(form) {
    form.querySelectorAll("[data-error-for]").forEach((el) => {
        el.textContent = "";
    });
    form.querySelectorAll(".is-invalid").forEach((el) => {
        el.classList.remove("is-invalid");
    });
}

/** Menampilkan kesalahan per kolom sesuai objek errors dari backend. */
function showFieldErrors(form, errors) {
    Object.keys(errors).forEach((field) => {
        const input = form.elements.namedItem(field);
        const errorEl = form.querySelector('[data-error-for="' + field + '"]');

        if (input && input.classList) {
            // radio (role) berupa RadioNodeList, tanpa classList
            input.classList.add("is-invalid");
        }

        if (errorEl) {
            errorEl.textContent = errors[field];
        }
    });
}

function setBusy(button, busy) {
    if (!button) {
        return;
    }
    if (busy) {
        button.dataset.label = button.textContent;
        button.textContent = "Memproses...";
    } else if (button.dataset.label) {
        button.textContent = button.dataset.label;
    }
    button.disabled = busy;
}

function fieldValue(form, name) {
    const input = form.elements.namedItem(name);
    return input ? String(input.value) : "";
}

function checkedValue(form, name) {
    const input = form.querySelector('input[name="' + name + '"]:checked');
    return input ? String(input.value) : "";
}

// ---------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------

async function handleLoginSubmit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');

    clearFieldErrors(form);
    hideAlert("form-alert");
    setBusy(button, true);

    const result = await apiPost("auth/login.php", {
        username: fieldValue(form, "username").trim(),
        password: fieldValue(form, "password"),
    });

    setBusy(button, false);

    if (!result.success) {
        showFieldErrors(form, result.errors);
        showAlert("form-alert", result.message, "danger");
        return;
    }

    setCsrfToken(result.data.csrf_token);
    redirectToRoleHome(result.data.user.role);
}

// ---------------------------------------------------------------------
// Registrasi
// ---------------------------------------------------------------------

async function handleRegisterSubmit(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');

    clearFieldErrors(form);
    hideAlert("form-alert");
    setBusy(button, true);

    const result = await apiPost("auth/register.php", {
        full_name: fieldValue(form, "full_name").trim(),
        username_unik: fieldValue(form, "username_unik").trim(),
        role: checkedValue(form, "role"),
        email: fieldValue(form, "email").trim(),
        password: fieldValue(form, "password"),
        password_confirm: fieldValue(form, "password_confirm"),
    });

    setBusy(button, false);

    if (!result.success) {
        showFieldErrors(form, result.errors);
        showAlert("form-alert", result.message, "danger");
        return;
    }

    form.reset();
    showAlert("form-alert", result.message + " Anda akan dialihkan ke halaman login.", "success");
    setTimeout(() => redirectTo(LOGIN_PAGE), 2500);
}

// ---------------------------------------------------------------------
// Inisialisasi
// ---------------------------------------------------------------------

async function initLoginPage() {
    const user = await loadSession();
    if (user !== null) {
        redirectToRoleHome(user.role);
        return;
    }

    const form = document.getElementById("login-form");
    if (form) {
        form.addEventListener("submit", handleLoginSubmit);
    }
}

async function initRegisterPage() {
    const result = await apiGet("auth/register.php");
    if (result.success) {
        setCsrfToken(result.data.csrf_token);
    }

    const form = document.getElementById("register-form");
    if (!form) {
        return;
    }

    if (!result.success || result.data.registration_enabled !== true) {
        showAlert("form-alert", "Pendaftaran mandiri sedang tidak tersedia. Hubungi admin.", "warning");
        form.querySelectorAll("input, button").forEach((el) => {
            el.disabled = true;
        });
        return;
    }

    form.addEventListener("submit", handleRegisterSubmit);
}

/** Tombol apa pun dengan data-action="logout" akan mengeluarkan pengguna. */
function bindLogoutButtons() {
    document.querySelectorAll('[data-action="logout"]').forEach((button) => {
        button.addEventListener("click", (event) => {
            event.preventDefault();
            logout();
        });
    });
}

document.addEventListener("DOMContentLoaded", () => {
    const page = document.body.dataset.page;

    bindLogoutButtons();

    if (page === "login") {
        initLoginPage();
    } else if (page === "register") {
        initRegisterPage();
    }
});
