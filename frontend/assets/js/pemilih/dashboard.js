/**
 * HashVote - frontend/assets/js/pemilih/dashboard.js
 *
 * Menampilkan daftar pemilihan yang diikuti pemilih beserta status suaranya.
 * Data diambil dari pemilih/voting/status.php. Semua teks dimasukkan dengan
 * textContent agar tidak ada HTML dari data yang ikut dijalankan.
 */

const PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Sedang berlangsung",
    selesai: "Selesai",
};

const PHASE_BADGE_CLASS = {
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

document.addEventListener("DOMContentLoaded", async () => {
    const user = await protectPage(["pemilih"]);
    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;
    await loadElections();
});

async function loadElections() {
    const result = await apiGet("pemilih/voting/status.php");

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const elections = result.data.elections;
    if (elections.length === 0) {
        document.getElementById("empty-state").classList.remove("d-none");
        return;
    }

    const list = document.getElementById("election-list");
    elections.forEach((election) => {
        list.appendChild(buildElectionCard(election));
    });
}

function buildElectionCard(election) {
    const col = document.createElement("div");
    col.className = "col-md-6 col-lg-4";

    const card = document.createElement("div");
    card.className = "card hv-card election-card p-3";

    const body = document.createElement("div");
    body.className = "card-body";

    const title = document.createElement("h2");
    title.className = "h5 fw-bold mb-2";
    title.textContent = election.election_name;

    const period = document.createElement("p");
    period.className = "election-period mb-3";
    period.textContent = formatDate(election.start_date) + " s.d. " + formatDate(election.end_date);

    const badges = document.createElement("div");
    badges.className = "d-flex flex-wrap gap-2";
    badges.appendChild(buildBadge(PHASE_LABELS[election.phase] || election.phase, PHASE_BADGE_CLASS[election.phase] || "text-bg-light"));
    badges.appendChild(buildVoteStatusBadge(election));

    body.appendChild(title);
    body.appendChild(period);
    body.appendChild(badges);

    const detailLink = document.createElement("a");
    detailLink.className = "btn btn-outline-primary btn-sm mt-3";
    detailLink.href = "detail-pemilihan.html?election_id=" + encodeURIComponent(election.election_id);
    detailLink.textContent = "Buka";
    body.appendChild(detailLink);
    card.appendChild(body);
    col.appendChild(card);

    return col;
}

function buildVoteStatusBadge(election) {
    if (election.has_voted) {
        return buildBadge("Sudah memilih", "text-bg-primary");
    }
    if (election.can_vote) {
        return buildBadge("Belum memilih", "text-bg-warning");
    }
    return buildBadge("Tidak dapat memilih", "text-bg-light");
}

function buildBadge(text, className) {
    const badge = document.createElement("span");
    badge.className = "badge status-badge " + className;
    badge.textContent = text;
    return badge;
}
