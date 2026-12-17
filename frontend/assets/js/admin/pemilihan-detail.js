/**
 * HashVote - frontend/assets/js/admin/pemilihan-detail.js
 *
 * Halaman detail pemilihan untuk admin (admin/pemilihan/detail.html):
 *  - informasi dan statistik pemilihan
 *  - aksi status: buka, tutup, dan publikasikan hasil
 *  - daftar kandidat, dengan hapus jika masih diizinkan backend
 *
 * Aturan tetap dijaga backend (update.php dan kandidat/delete.php).
 * Frontend hanya menampilkan pesan penolakan yang dikirim backend.
 */

const DETAIL_ELECTION_PAGE = "admin/pemilihan/";
const DETAIL_CANDIDATE_PAGE = "admin/kandidat/";

const STATUS_LABELS = {
    draft: "Draft",
    active: "Aktif",
    closed: "Ditutup",
};

const PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

const PHASE_BADGE_CLASS = {
    draft: "text-bg-light",
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

let currentElectionId = null;

document.addEventListener("DOMContentLoaded", async () => {
    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;

    currentElectionId = readElectionIdFromUrl();
    if (currentElectionId === null) {
        showAlert("page-alert", "ID pemilihan tidak valid.", "danger");
        return;
    }

    document.getElementById("voters-link").href =
        "../pemilih/index.html?election_id=" + encodeURIComponent(currentElectionId);
    document.getElementById("candidates-link").href =
        "../kandidat/index.html?election_id=" + encodeURIComponent(currentElectionId);

    await loadDetail();
});

/** Mengambil ID pemilihan dari parameter ?id=. Mengembalikan null jika tidak valid. */
function readElectionIdFromUrl() {
    const raw = new URLSearchParams(window.location.search).get("id");
    const id = Number(raw);
    return Number.isInteger(id) && id > 0 ? id : null;
}

async function loadDetail() {
    const [detail, candidates] = await Promise.all([
        apiGet(DETAIL_ELECTION_PAGE + "detail.php?id=" + currentElectionId),
        apiGet(DETAIL_CANDIDATE_PAGE + "list.php?election_id=" + currentElectionId),
    ]);

    if (!detail.success) {
        showAlert("page-alert", detail.message, "danger");
        return;
    }

    renderElection(detail.data);

    if (candidates.success) {
        renderCandidates(candidates.data);
    } else {
        showAlert("page-alert", candidates.message, "danger");
    }
}

// ---------------------------------------------------------------------
// Informasi pemilihan
// ---------------------------------------------------------------------

function renderElection(election) {
    document.getElementById("election-name").textContent = election.election_name;
    document.getElementById("election-description").textContent =
        election.description || "Tidak ada deskripsi.";
    document.getElementById("election-period").textContent =
        formatDate(election.start_date) + " s.d. " + formatDate(election.end_date);
    document.getElementById("election-status").textContent =
        STATUS_LABELS[election.status] || election.status;

    const phaseBadge = document.getElementById("phase-badge");
    phaseBadge.className = "badge phase-badge " + (PHASE_BADGE_CLASS[election.phase] || "text-bg-light");
    phaseBadge.textContent = PHASE_LABELS[election.phase] || election.phase;

    document.getElementById("candidate-count").textContent = String(election.candidates.length);
    document.getElementById("voter-count").textContent = String(election.voter_count);
    document.getElementById("voted-count").textContent = String(election.voted_count);
    document.getElementById("voted-percent").textContent = formatPercent(election.voted_count, election.voter_count);

    document.getElementById("chain-sequence").textContent = String(election.hash_chain.last_sequence);
    document.getElementById("chain-hash").textContent = election.hash_chain.last_hash || "-";

    document.getElementById("result-status").textContent = election.result_published
        ? "Sudah dipublikasikan"
        : "Belum dipublikasikan";

    renderActions(election);
}

function formatPercent(part, total) {
    if (total === 0) {
        return "0%";
    }
    return Math.round((part / total) * 100) + "%";
}

/** Menampilkan tombol aksi sesuai status dan fase. Backend tetap memeriksa aturannya. */
function renderActions(election) {
    const container = document.getElementById("action-buttons");
    container.textContent = "";

    if (election.status === "draft") {
        container.appendChild(buildActionButton("Buka Pemilihan", "btn-success", () => {
            changeStatus(election, "active",
                "Membuka pemilihan membuat pemilih bisa memberikan suara sesuai jadwal. Lanjutkan?");
        }));
        container.appendChild(buildActionButton("Tutup Pemilihan", "btn-outline-danger", () => {
            changeStatus(election, "closed",
                "Pemilihan yang ditutup tidak bisa dibuka lagi. Lanjutkan?");
        }));
    } else if (election.status === "active") {
        container.appendChild(buildActionButton("Tutup Pemilihan", "btn-outline-danger", () => {
            changeStatus(election, "closed",
                "Pemilihan yang ditutup tidak bisa dibuka lagi. Lanjutkan?");
        }));
    }

    if (election.status === "closed" && !election.result_published) {
        container.appendChild(buildActionButton("Publikasikan Hasil", "btn-primary", () => {
            publishResult();
        }));
    }

    if (container.childElementCount === 0) {
        const note = document.createElement("p");
        note.className = "hv-muted small mb-0";
        note.textContent = "Tidak ada aksi yang tersedia untuk pemilihan ini.";
        container.appendChild(note);
    }
}

function buildActionButton(label, className, onClick) {
    const button = document.createElement("button");
    button.type = "button";
    button.className = "btn " + className;
    button.textContent = label;
    button.addEventListener("click", onClick);
    return button;
}

async function changeStatus(election, newStatus, confirmMessage) {
    if (!window.confirm(confirmMessage)) {
        return;
    }

    const result = await apiPost(DETAIL_ELECTION_PAGE + "update.php", {
        id: election.id,
        status: newStatus,
    });

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Status pemilihan berhasil diperbarui.", "success");
    await loadDetail();
}

async function publishResult() {
    if (!window.confirm("Hasil yang sudah dipublikasikan tidak bisa ditarik kembali. Lanjutkan?")) {
        return;
    }

    const result = await apiPost(DETAIL_ELECTION_PAGE + "update.php", {
        id: currentElectionId,
        result_published: true,
    });

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Hasil berhasil dipublikasikan.", "success");
    await loadDetail();
}

// ---------------------------------------------------------------------
// Kandidat
// ---------------------------------------------------------------------

function renderCandidates(data) {
    const body = document.getElementById("candidate-table-body");
    body.textContent = "";

    const candidates = data.candidates;
    document.getElementById("candidate-empty").classList.toggle("d-none", candidates.length !== 0);
    document.getElementById("candidate-note").classList.toggle("d-none", data.editable);

    candidates.forEach((candidate) => {
        body.appendChild(buildCandidateRow(candidate, data.editable));
    });
}

function buildCandidateRow(candidate, editable) {
    const row = document.createElement("tr");

    row.appendChild(buildCell(String(candidate.candidate_number), "text-center fw-semibold"));
    row.appendChild(buildCell(candidate.candidate_name, "fw-semibold"));
    row.appendChild(buildCell(truncate(candidate.vision || "-", 90), "hv-muted small"));

    const actionCell = document.createElement("td");
    actionCell.className = "text-end";
    if (editable) {
        actionCell.appendChild(buildActionButton("Hapus", "btn-outline-danger btn-sm", () => {
            deleteCandidate(candidate);
        }));
    }
    row.appendChild(actionCell);

    return row;
}

async function deleteCandidate(candidate) {
    if (!window.confirm("Hapus kandidat \"" + candidate.candidate_name + "\"?")) {
        return;
    }

    const result = await apiPost(DETAIL_CANDIDATE_PAGE + "delete.php", { id: candidate.id });

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Kandidat berhasil dihapus.", "success");
    await loadDetail();
}

// ---------------------------------------------------------------------
// Bantuan
// ---------------------------------------------------------------------

function buildCell(text, className) {
    const cell = document.createElement("td");
    if (className) {
        cell.className = className;
    }
    cell.textContent = text;
    return cell;
}

function truncate(text, maxLength) {
    return text.length > maxLength ? text.slice(0, maxLength - 1) + "…" : text;
}
