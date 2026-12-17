/**
 * HashVote - frontend/assets/js/admin/audit.js
 *
 * Halaman audit admin:
 *  - verifikasi hash chain   (admin/audit/verify.php)
 *  - daftar catatan chain    (admin/audit/history.php?type=chain)
 *  - log aktivitas           (admin/audit/history.php?type=logs)
 */

const AUDIT_API = "admin/audit/";
const AUDIT_PER_PAGE = 20;

let auditElectionId = null;
let auditChainPage = 1;
let auditChainTotalPages = 1;
let auditLogPage = 1;
let auditLogTotalPages = 1;

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "admin-audit") {
        return;
    }

    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    document.getElementById("election-select").addEventListener("change", onElectionChange);
    document.getElementById("verify-btn").addEventListener("click", runVerify);
    document.getElementById("chain-prev").addEventListener("click", () => { loadChain(auditChainPage - 1); });
    document.getElementById("chain-next").addEventListener("click", () => { loadChain(auditChainPage + 1); });
    document.getElementById("log-prev").addEventListener("click", () => { loadLogs(auditLogPage - 1); });
    document.getElementById("log-next").addEventListener("click", () => { loadLogs(auditLogPage + 1); });
    document.getElementById("log-filter-btn").addEventListener("click", () => { loadLogs(1); });
    document.getElementById("log-action").addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            loadLogs(1);
        }
    });

    await loadElectionOptions();
    await loadLogs(1);
});

async function loadElectionOptions() {
    const result = await apiGet("admin/pemilihan/list.php");
    const select = document.getElementById("election-select");
    select.textContent = "";

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const elections = result.data.elections;
    if (elections.length === 0) {
        const option = document.createElement("option");
        option.value = "";
        option.textContent = "Belum ada pemilihan";
        select.appendChild(option);
        renderChainEmpty();
        return;
    }

    elections.forEach((election) => {
        const option = document.createElement("option");
        option.value = String(election.id);
        option.textContent = election.election_name;
        select.appendChild(option);
    });

    const wanted = new URLSearchParams(window.location.search).get("election_id");
    if (wanted !== null && select.querySelector('option[value="' + CSS.escape(wanted) + '"]')) {
        select.value = wanted;
    }

    await onElectionChange();
}

async function onElectionChange() {
    const value = document.getElementById("election-select").value;
    auditElectionId = value === "" ? null : Number(value);
    document.getElementById("verify-result").classList.add("d-none");
    hideAlert("page-alert");

    if (auditElectionId === null) {
        renderChainEmpty();
        return;
    }
    await loadChain(1);
}

// ---------------------------------------------------------------------
// Verifikasi
// ---------------------------------------------------------------------

async function runVerify() {
    if (auditElectionId === null) {
        showAlert("page-alert", "Pilih pemilihan terlebih dahulu.", "warning");
        return;
    }

    const expected = document.getElementById("expected-hash").value.trim().toLowerCase();
    if (expected !== "" && !/^[0-9a-f]{64}$/.test(expected)) {
        showAlert("page-alert", "Hash yang dicatat harus 64 karakter heksadesimal.", "warning");
        return;
    }

    hideAlert("page-alert");
    const button = document.getElementById("verify-btn");
    setBusy(button, true);

    let url = AUDIT_API + "verify.php?election_id=" + auditElectionId;
    if (expected !== "") {
        url += "&expected_hash=" + encodeURIComponent(expected);
    }
    const result = await apiGet(url);
    setBusy(button, false);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    renderVerify(result.data, expected !== "");
}

function renderVerify(data, hasAnchor) {
    document.getElementById("verify-result").classList.remove("d-none");

    const status = document.getElementById("verify-status");
    status.className = "badge verify-status " + (data.chain_valid ? "text-bg-success" : "text-bg-danger");
    status.textContent = data.chain_valid ? "VALID - rantai utuh" : "TIDAK VALID - data berubah";

    const anchor = document.getElementById("verify-anchor");
    if (hasAnchor) {
        anchor.classList.remove("d-none");
        anchor.className = "badge " + (data.anchor_match ? "text-bg-success" : "text-bg-danger");
        anchor.textContent = data.anchor_match ? "Anchor cocok" : "Anchor tidak cocok";
    } else {
        anchor.classList.add("d-none");
    }

    document.getElementById("verify-checked").textContent = data.checked_at || "-";
    document.getElementById("verify-total").textContent = String(data.total_records);
    document.getElementById("verify-seq").textContent = String(data.last_sequence);
    document.getElementById("verify-last").textContent = data.last_hash || "-";
    document.getElementById("verify-genesis").textContent = data.genesis_hash || "-";

    const list = document.getElementById("verify-errors");
    list.textContent = "";
    const errors = data.errors || [];
    list.classList.toggle("d-none", errors.length === 0);
    errors.forEach((error) => {
        const item = document.createElement("li");
        item.className = "list-group-item list-group-item-danger small";
        item.textContent = "Catatan #" + error.sequence_no + ": " + error.message;
        list.appendChild(item);
    });
}

// ---------------------------------------------------------------------
// Catatan hash chain
// ---------------------------------------------------------------------

function renderChainEmpty() {
    document.getElementById("chain-body").textContent = "";
    document.getElementById("chain-empty").classList.remove("d-none");
    document.getElementById("chain-summary").textContent = "";
    document.getElementById("chain-page").textContent = "-";
    document.getElementById("chain-prev").disabled = true;
    document.getElementById("chain-next").disabled = true;
}

async function loadChain(page) {
    if (auditElectionId === null || page < 1) {
        return;
    }

    const url = AUDIT_API + "history.php?type=chain&election_id=" + auditElectionId
        + "&page=" + page + "&per_page=" + AUDIT_PER_PAGE;
    const result = await apiGet(url);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const data = result.data;
    auditChainPage = data.page;
    auditChainTotalPages = Math.max(1, data.total_pages);

    const body = document.getElementById("chain-body");
    body.textContent = "";
    document.getElementById("chain-empty").classList.toggle("d-none", data.records.length !== 0);

    data.records.forEach((record) => {
        const row = document.createElement("tr");

        const seq = document.createElement("td");
        seq.textContent = String(record.sequence_no);
        row.appendChild(seq);

        const prev = document.createElement("td");
        prev.className = "hash-text";
        prev.textContent = record.previous_hash;
        row.appendChild(prev);

        const hash = document.createElement("td");
        hash.className = "hash-text";
        hash.textContent = record.record_hash;
        row.appendChild(hash);

        body.appendChild(row);
    });

    document.getElementById("chain-summary").textContent = data.total + " catatan";
    document.getElementById("chain-page").textContent = "Halaman " + auditChainPage + " dari " + auditChainTotalPages;
    document.getElementById("chain-prev").disabled = auditChainPage <= 1;
    document.getElementById("chain-next").disabled = auditChainPage >= auditChainTotalPages;
}

// ---------------------------------------------------------------------
// Log aktivitas
// ---------------------------------------------------------------------

async function loadLogs(page) {
    if (page < 1) {
        return;
    }

    let url = AUDIT_API + "history.php?type=logs&page=" + page + "&per_page=" + AUDIT_PER_PAGE;
    const action = document.getElementById("log-action").value.trim();
    if (action !== "") {
        url += "&action=" + encodeURIComponent(action);
    }

    const result = await apiGet(url);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const data = result.data;
    auditLogPage = data.page;
    auditLogTotalPages = Math.max(1, data.total_pages);

    const body = document.getElementById("log-body");
    body.textContent = "";
    document.getElementById("log-empty").classList.toggle("d-none", data.logs.length !== 0);

    data.logs.forEach((log) => {
        const row = document.createElement("tr");

        const time = document.createElement("td");
        time.className = "small text-nowrap";
        time.textContent = log.created_at;
        row.appendChild(time);

        const who = document.createElement("td");
        who.className = "small";
        who.textContent = log.username || "-";
        row.appendChild(who);

        const act = document.createElement("td");
        const badge = document.createElement("span");
        badge.className = "badge text-bg-light border";
        badge.textContent = log.action;
        act.appendChild(badge);
        row.appendChild(act);

        const desc = document.createElement("td");
        desc.className = "small";
        desc.textContent = log.description || "";
        row.appendChild(desc);

        const ip = document.createElement("td");
        ip.className = "small hash-text";
        ip.textContent = log.ip_address || "";
        row.appendChild(ip);

        body.appendChild(row);
    });

    document.getElementById("log-page").textContent = "Halaman " + auditLogPage + " dari " + auditLogTotalPages + " (" + data.total + " log)";
    document.getElementById("log-prev").disabled = auditLogPage <= 1;
    document.getElementById("log-next").disabled = auditLogPage >= auditLogTotalPages;
}
