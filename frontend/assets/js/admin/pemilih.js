/**
 * HashVote - frontend/assets/js/admin/pemilih.js
 *
 * Pengelolaan hak memilih untuk admin (admin/pemilih/index.html?election_id=1).
 * Hanya pemilih yang terdaftar di sini yang boleh voting (issue #1).
 *
 * Data dari admin/pemilih/list.php; aksi lewat admin/pemilih/assign.php.
 * Aturan (pemilih yang sudah memilih tidak bisa dicabut, pemilihan selesai
 * tidak bisa diubah) dijaga backend.
 */

const PEMILIH_API = "admin/pemilih/";

const PEMILIH_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

const PEMILIH_PHASE_BADGE_CLASS = {
    draft: "text-bg-light",
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

let pemilihElectionId = null;
let pemilihEditable = true;
let availableAccounts = [];

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "admin-pemilih") {
        return;
    }

    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    const raw = new URLSearchParams(window.location.search).get("election_id");
    const id = Number(raw);
    if (raw === null || !Number.isInteger(id) || id <= 0) {
        showAlert("page-alert", "ID pemilihan tidak valid. Buka halaman ini dari detail pemilihan.", "danger");
        return;
    }
    pemilihElectionId = id;
    document.getElementById("back-link").href = "../pemilihan/detail.html?id=" + id;

    document.getElementById("assign-btn").addEventListener("click", () => submitAssign("add"));
    document.getElementById("remove-btn").addEventListener("click", () => submitAssign("remove"));
    document.getElementById("available-search").addEventListener("input", renderAvailable);
    document.getElementById("voters-select-all").addEventListener("change", (event) => {
        toggleAll("voter-table-body", event.target.checked);
    });
    document.getElementById("available-select-all").addEventListener("change", (event) => {
        toggleAll("available-table-body", event.target.checked);
    });

    await loadPemilih();
});

async function loadPemilih() {
    const result = await apiGet(PEMILIH_API + "list.php?election_id=" + pemilihElectionId);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }

    const data = result.data;
    pemilihEditable = data.editable;

    document.getElementById("election-name").textContent = data.election.election_name;
    const badge = document.getElementById("phase-badge");
    badge.className = "badge phase-badge " + (PEMILIH_PHASE_BADGE_CLASS[data.election.phase] || "text-bg-light");
    badge.textContent = PEMILIH_PHASE_LABELS[data.election.phase] || data.election.phase;

    document.getElementById("closed-note").classList.toggle("d-none", data.editable);
    document.getElementById("assign-btn").disabled = !data.editable;
    document.getElementById("remove-btn").disabled = !data.editable;

    renderVoters(data.voters);
    availableAccounts = data.available;
    renderAvailable();
}

// ---------------------------------------------------------------------
// Tampilan tabel
// ---------------------------------------------------------------------

function renderVoters(voters) {
    const body = document.getElementById("voter-table-body");
    body.textContent = "";
    document.getElementById("voter-count").textContent = String(voters.length);
    document.getElementById("voter-empty").classList.toggle("d-none", voters.length !== 0);
    document.getElementById("voters-select-all").checked = false;

    voters.forEach((voter) => {
        const row = document.createElement("tr");

        // Pemilih yang sudah memilih tidak bisa dicabut, jadi kotaknya dinonaktifkan
        row.appendChild(checkboxCell(voter.id, !pemilihEditable || voter.has_voted));

        const nameCell = document.createElement("td");
        const name = document.createElement("div");
        name.className = "fw-semibold";
        name.textContent = voter.full_name;
        const username = document.createElement("div");
        username.className = "hv-muted small";
        username.textContent = voter.username;
        nameCell.appendChild(name);
        nameCell.appendChild(username);
        row.appendChild(nameCell);

        const statusCell = document.createElement("td");
        const badge = document.createElement("span");
        badge.className = "badge " + (voter.has_voted ? "text-bg-primary" : "text-bg-warning");
        badge.textContent = voter.has_voted ? "Sudah memilih" : "Belum memilih";
        statusCell.appendChild(badge);
        row.appendChild(statusCell);

        body.appendChild(row);
    });
}

function renderAvailable() {
    const keyword = document.getElementById("available-search").value.trim().toLowerCase();
    const filtered = availableAccounts.filter((account) => {
        return keyword === ""
            || account.full_name.toLowerCase().includes(keyword)
            || account.username.toLowerCase().includes(keyword)
            || account.email.toLowerCase().includes(keyword);
    });

    const body = document.getElementById("available-table-body");
    body.textContent = "";
    document.getElementById("available-count").textContent = String(availableAccounts.length);
    document.getElementById("available-empty").classList.toggle("d-none", filtered.length !== 0);
    document.getElementById("available-select-all").checked = false;

    filtered.forEach((account) => {
        const row = document.createElement("tr");
        row.appendChild(checkboxCell(account.id, !pemilihEditable));

        const nameCell = document.createElement("td");
        const name = document.createElement("div");
        name.className = "fw-semibold";
        name.textContent = account.full_name;
        const email = document.createElement("div");
        email.className = "hv-muted small";
        email.textContent = account.email;
        nameCell.appendChild(name);
        nameCell.appendChild(email);
        row.appendChild(nameCell);

        const userCell = document.createElement("td");
        userCell.textContent = account.username;
        row.appendChild(userCell);

        body.appendChild(row);
    });
}

function checkboxCell(userId, disabled) {
    const cell = document.createElement("td");
    const box = document.createElement("input");
    box.type = "checkbox";
    box.className = "form-check-input";
    box.value = String(userId);
    box.disabled = disabled;
    box.setAttribute("aria-label", "Pilih akun " + userId);
    cell.appendChild(box);
    return cell;
}

function toggleAll(bodyId, checked) {
    document.querySelectorAll("#" + bodyId + ' input[type="checkbox"]:not(:disabled)').forEach((box) => {
        box.checked = checked;
    });
}

function checkedIds(bodyId) {
    return Array.from(document.querySelectorAll("#" + bodyId + ' input[type="checkbox"]:checked'))
        .map((box) => Number(box.value));
}

// ---------------------------------------------------------------------
// Aksi
// ---------------------------------------------------------------------

async function submitAssign(action) {
    const bodyId = action === "add" ? "available-table-body" : "voter-table-body";
    const ids = checkedIds(bodyId);

    if (ids.length === 0) {
        showAlert("page-alert", "Pilih minimal satu akun terlebih dahulu.", "warning");
        return;
    }

    if (action === "remove" && !window.confirm("Cabut hak memilih dari " + ids.length + " pemilih?")) {
        return;
    }

    const button = document.getElementById(action === "add" ? "assign-btn" : "remove-btn");
    setBusy(button, true);

    const result = await apiPost(PEMILIH_API + "assign.php", {
        election_id: pemilihElectionId,
        action: action,
        user_ids: ids,
    });

    setBusy(button, false);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", result.message, "success");
    await loadPemilih();
}
