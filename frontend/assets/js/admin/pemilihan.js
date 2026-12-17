/**
 * HashVote - frontend/assets/js/admin/pemilihan.js
 *
 * Fitur pemilihan untuk admin:
 *  - daftar pemilihan dengan filter status (admin/pemilihan/index.html)
 *  - form tambah pemilihan (admin/pemilihan/tambah.html)
 * Halaman dikenali lewat atribut data-page pada <body>.
 * Teks dimasukkan dengan textContent agar tidak ada HTML dari data yang dijalankan.
 */

const ADMIN_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

const ADMIN_PHASE_BADGE_CLASS = {
    draft: "text-bg-light",
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

const ADMIN_PAGE = "admin/pemilihan/";

document.addEventListener("DOMContentLoaded", async () => {
    const page = document.body.dataset.page;

    if (page === "admin-pemilihan-tambah") {
        await initTambahPage();
    } else if (page === "admin-pemilihan") {
        await initListPage();
    }
});

// ---------------------------------------------------------------------
// Daftar pemilihan
// ---------------------------------------------------------------------

async function initListPage() {
    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;

    document.getElementById("status-filter").addEventListener("change", (event) => {
        loadElections(event.target.value);
    });

    await loadElections("");
}

async function loadElections(status) {
    const path = status !== ""
        ? ADMIN_PAGE + "list.php?status=" + encodeURIComponent(status)
        : ADMIN_PAGE + "list.php";
    const result = await apiGet(path);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    hideAlert("page-alert");
    renderElections(result.data.elections);
}

function renderElections(elections) {
    const body = document.getElementById("election-table-body");
    body.textContent = "";

    document.getElementById("empty-state").classList.toggle("d-none", elections.length !== 0);

    elections.forEach((election) => {
        body.appendChild(buildElectionRow(election));
    });
}

function buildElectionRow(election) {
    const row = document.createElement("tr");

    row.appendChild(buildCell(election.election_name, "fw-semibold"));
    row.appendChild(buildCell(formatPeriod(election.start_date, election.end_date)));

    const phaseCell = document.createElement("td");
    const badge = document.createElement("span");
    badge.className = "badge phase-badge " + (ADMIN_PHASE_BADGE_CLASS[election.phase] || "text-bg-light");
    badge.textContent = ADMIN_PHASE_LABELS[election.phase] || election.phase;
    phaseCell.appendChild(badge);
    row.appendChild(phaseCell);

    row.appendChild(buildCell(String(election.candidate_count), "text-center"));
    row.appendChild(buildCell(String(election.voter_count), "text-center"));
    row.appendChild(buildCell(String(election.voted_count), "text-center"));

    const actionCell = document.createElement("td");
    actionCell.className = "text-end";
    const link = document.createElement("a");
    link.className = "btn btn-outline-primary btn-sm";
    link.href = "detail.html?id=" + encodeURIComponent(election.id);
    link.textContent = "Kelola";
    actionCell.appendChild(link);
    row.appendChild(actionCell);

    return row;
}

// ---------------------------------------------------------------------
// Tambah pemilihan
// ---------------------------------------------------------------------

async function initTambahPage() {
    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;
    document.getElementById("election-form").addEventListener("submit", handleCreateElection);
}

async function handleCreateElection(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');

    clearFieldErrors(form);
    hideAlert("page-alert");
    setBusy(button, true);

    const result = await apiPost(ADMIN_PAGE + "create.php", {
        election_name: fieldValue(form, "election_name").trim(),
        description: fieldValue(form, "description").trim(),
        start_date: fieldValue(form, "start_date"),
        end_date: fieldValue(form, "end_date"),
    });

    setBusy(button, false);

    if (!result.success) {
        showFieldErrors(form, result.errors);
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Pemilihan berhasil dibuat. Anda akan dialihkan ke daftar pemilihan.", "success");
    setTimeout(() => redirectTo(ADMIN_PAGE + "index.html"), 1500);
}

// ---------------------------------------------------------------------
// Bantuan bersama
// ---------------------------------------------------------------------

function buildCell(text, className) {
    const cell = document.createElement("td");
    if (className) {
        cell.className = className;
    }
    cell.textContent = text;
    return cell;
}

function formatPeriod(start, end) {
    return formatDate(start) + " s.d. " + formatDate(end);
}
