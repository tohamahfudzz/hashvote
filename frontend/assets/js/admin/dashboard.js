/**
 * HashVote - frontend/assets/js/admin/dashboard.js
 *
 * Dashboard admin: ringkasan jumlah pemilihan per fase dan daftar singkat.
 * Data diambil dari admin/pemilihan/list.php. Teks dimasukkan dengan textContent.
 */

const DASHBOARD_ELECTION_API = "admin/pemilihan/";
const DASHBOARD_RECENT_LIMIT = 5;

const DASHBOARD_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

const DASHBOARD_PHASE_BADGE_CLASS = {
    draft: "text-bg-light",
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

document.addEventListener("DOMContentLoaded", async () => {
    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;
    await loadDashboard();
});

async function loadDashboard() {
    const result = await apiGet(DASHBOARD_ELECTION_API + "list.php");

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const elections = result.data.elections;
    renderSummary(elections);
    renderRecent(elections.slice(0, DASHBOARD_RECENT_LIMIT));
}

function renderSummary(elections) {
    const counts = { draft: 0, belum_dimulai: 0, berlangsung: 0, selesai: 0 };
    elections.forEach((election) => {
        if (counts[election.phase] !== undefined) {
            counts[election.phase] += 1;
        }
    });

    document.getElementById("total-count").textContent = String(elections.length);
    document.getElementById("draft-count").textContent = String(counts.draft);
    document.getElementById("upcoming-count").textContent = String(counts.belum_dimulai);
    document.getElementById("running-count").textContent = String(counts.berlangsung);
    document.getElementById("finished-count").textContent = String(counts.selesai);
}

function renderRecent(elections) {
    const body = document.getElementById("recent-table-body");
    body.textContent = "";
    document.getElementById("empty-state").classList.toggle("d-none", elections.length !== 0);

    elections.forEach((election) => {
        const row = document.createElement("tr");

        const nameCell = document.createElement("td");
        nameCell.className = "fw-semibold";
        nameCell.textContent = election.election_name;
        row.appendChild(nameCell);

        const phaseCell = document.createElement("td");
        const badge = document.createElement("span");
        badge.className = "badge phase-badge " + (DASHBOARD_PHASE_BADGE_CLASS[election.phase] || "text-bg-light");
        badge.textContent = DASHBOARD_PHASE_LABELS[election.phase] || election.phase;
        phaseCell.appendChild(badge);
        row.appendChild(phaseCell);

        const votedCell = document.createElement("td");
        votedCell.className = "text-center";
        votedCell.textContent = election.voted_count + " / " + election.voter_count;
        row.appendChild(votedCell);

        const actionCell = document.createElement("td");
        actionCell.className = "text-end";
        const link = document.createElement("a");
        link.className = "btn btn-outline-primary btn-sm";
        link.href = "pemilihan/detail.html?id=" + encodeURIComponent(election.id);
        link.textContent = "Kelola";
        actionCell.appendChild(link);
        row.appendChild(actionCell);

        body.appendChild(row);
    });
}
