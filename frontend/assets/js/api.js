/**
 * HashVote - frontend/assets/js/api.js
 *
 * Fungsi komunikasi API yang dipakai bersama oleh semua halaman.
 * Semua respons backend berbentuk {success, message, data, errors}.
 *
 * Lokasi backend dan frontend dihitung dari lokasi file ini, sehingga
 * halaman di kedalaman folder mana pun tetap bisa memanggil API yang sama.
 */

const FRONTEND_BASE = new URL("../../", document.currentScript.src).href;
const API_BASE = new URL("../../../backend/api/", document.currentScript.src).href;

let csrfToken = "";

/** Menyimpan token CSRF dari respons login/registrasi/GET. */
function setCsrfToken(token) {
    csrfToken = typeof token === "string" ? token : "";
}

/** Mengirim request ke endpoint backend dan mengembalikan objek respons. */
async function apiRequest(method, path, body) {
    const headers = { Accept: "application/json" };
    const options = { method: method, credentials: "same-origin", headers: headers };

    if (method !== "GET") {
        headers["Content-Type"] = "application/json";
        headers["X-CSRF-Token"] = csrfToken;
        options.body = JSON.stringify(body !== undefined ? body : {});
    }

    let response;
    try {
        response = await fetch(API_BASE + path, options);
    } catch (error) {
        return { success: false, message: "Tidak dapat terhubung ke server", errors: {}, status: 0 };
    }

    let result;
    try {
        result = await response.json();
    } catch (error) {
        return { success: false, message: "Respons server tidak valid", errors: {}, status: response.status };
    }

    result.errors = result.errors || {};
    result.status = response.status;
    return result;
}

function apiGet(path) {
    return apiRequest("GET", path);
}

function apiPost(path, body) {
    return apiRequest("POST", path, body);
}

/** Membuka halaman di dalam folder frontend, misalnya "pemilih/dashboard.html". */
function redirectTo(pagePath) {
    window.location.href = new URL(pagePath, FRONTEND_BASE).href;
}

/** Mengubah "YYYY-MM-DD HH:MM:SS" menjadi tampilan tanggal Indonesia. */
function formatDate(value) {
    const date = new Date(String(value).replace(" ", "T"));
    if (Number.isNaN(date.getTime())) {
        return value;
    }
    return date.toLocaleString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}
