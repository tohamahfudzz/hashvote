/**
 * HashVote - frontend/assets/js/pemilih/voting.js
 *
 * pilih-kandidat.html?election_id=X : pemilih memilih satu kandidat lalu
 * mengirim ke pemilih/voting/submit.php. Semua aturan (hak memilih, waktu,
 * satu suara) diputuskan backend; di sini hanya tampilan dan konfirmasi.
 */

let votingElectionId = null;
let votingSelectedId = null;
let votingCandidates = [];

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "pemilih-voting") {
        return;
    }

    const user = await protectPage(["pemilih"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    const id = Number(new URLSearchParams(window.location.search).get("election_id"));
    if (!Number.isInteger(id) || id <= 0) {
        showAlert("page-alert", "ID pemilihan tidak valid.", "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }
    votingElectionId = id;
    document.getElementById("detail-link").href = "detail-pemilihan.html?election_id=" + id;
    document.getElementById("cancel-link").href = "detail-pemilihan.html?election_id=" + id;
    document.getElementById("submit-btn").addEventListener("click", submitVote);

    await loadCandidates();
});

async function loadCandidates() {
    const result = await apiGet("pemilih/pemilihan/list.php?election_id=" + votingElectionId);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }

    const election = result.data;
    document.getElementById("election-name").textContent = election.election_name;

    if (election.has_voted) {
        showAlert("page-alert", "Anda sudah memberikan suara pada pemilihan ini.", "info");
        return;
    }
    if (!election.can_vote) {
        showAlert("page-alert", "Anda tidak terdaftar sebagai pemilih pada pemilihan ini.", "warning");
        return;
    }
    if (election.phase !== "berlangsung") {
        showAlert("page-alert", "Pemilihan ini sedang tidak berlangsung.", "warning");
        return;
    }

    votingCandidates = election.candidates || [];
    if (votingCandidates.length === 0) {
        showAlert("page-alert", "Belum ada kandidat pada pemilihan ini.", "warning");
        return;
    }

    const list = document.getElementById("candidate-list");
    votingCandidates.forEach((candidate) => list.appendChild(buildChoiceCard(candidate)));
}

function buildChoiceCard(candidate) {
    const col = document.createElement("div");
    col.className = "col-md-6";

    const card = document.createElement("div");
    card.className = "card hv-card candidate-card";
    card.tabIndex = 0;
    card.setAttribute("role", "radio");
    card.setAttribute("aria-checked", "false");
    card.dataset.candidateId = String(candidate.id);

    const body = document.createElement("div");
    body.className = "card-body";

    const head = document.createElement("div");
    head.className = "d-flex align-items-center gap-3";
    const badge = document.createElement("span");
    badge.className = "candidate-badge";
    badge.textContent = String(candidate.candidate_number);
    const name = document.createElement("h2");
    name.className = "h5 fw-bold mb-0";
    name.textContent = candidate.candidate_name;
    head.appendChild(badge);
    head.appendChild(name);
    body.appendChild(head);

    [["Visi", candidate.vision], ["Misi", candidate.mission]].forEach((pair) => {
        if (!pair[1]) {
            return;
        }
        const label = document.createElement("div");
        label.className = "candidate-section-label mt-3 mb-1";
        label.textContent = pair[0];
        const text = document.createElement("p");
        text.className = "candidate-text small";
        text.textContent = pair[1];
        body.appendChild(label);
        body.appendChild(text);
    });

    card.appendChild(body);
    card.addEventListener("click", () => selectCandidate(candidate.id));
    card.addEventListener("keydown", (event) => {
        if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            selectCandidate(candidate.id);
        }
    });

    col.appendChild(card);
    return col;
}

function selectCandidate(candidateId) {
    votingSelectedId = candidateId;
    document.querySelectorAll(".candidate-card").forEach((card) => {
        const selected = Number(card.dataset.candidateId) === candidateId;
        card.classList.toggle("is-selected", selected);
        card.setAttribute("aria-checked", selected ? "true" : "false");
    });
    document.getElementById("submit-btn").disabled = false;
}

async function submitVote() {
    if (votingSelectedId === null) {
        return;
    }

    const chosen = votingCandidates.find((candidate) => candidate.id === votingSelectedId);
    const label = chosen ? "nomor " + chosen.candidate_number + " - " + chosen.candidate_name : "kandidat ini";
    if (!window.confirm("Anda akan memilih " + label + ".\n\nSuara tidak dapat diubah atau dibatalkan. Lanjutkan?")) {
        return;
    }

    const button = document.getElementById("submit-btn");
    setBusy(button, true);

    const result = await apiPost("pemilih/voting/submit.php", {
        election_id: votingElectionId,
        candidate_id: votingSelectedId,
    });

    if (!result.success) {
        setBusy(button, false);
        showAlert("page-alert", result.message, "danger");
        return;
    }

    redirectTo("pemilih/status-voting.html?election_id=" + votingElectionId + "&baru=1");
}
