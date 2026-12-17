/**
 * HashVote - frontend/assets/js/admin/hasil.js
 *
 * Hasil pemilihan untuk admin (admin/hasil/index.html[?election_id=1]).
 * Backend menolak (403) bila pemilihan belum selesai; pesannya ditampilkan apa adanya.
 */

const HASIL_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "admin-hasil") {
        return;
    }

    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    const select = document.getElementById("election-select");
    select.addEventListener("change", () => {
        if (select.value !== "") {
            loadHasil(Number(select.value));
        } else {
            document.getElementById("result-section").classList.add("d-none");
        }
    });

    await loadElectionOptions();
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
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = elections.length === 0 ? "Belum ada pemilihan" : "-- Pilih pemilihan --";
    select.appendChild(placeholder);

    elections.forEach((election) => {
        const option = document.createElement("option");
        option.value = String(election.id);
        option.textContent = election.election_name + " (" + (HASIL_PHASE_LABELS[election.phase] || election.phase) + ")";
        select.appendChild(option);
    });

    const wanted = new URLSearchParams(window.location.search).get("election_id");
    if (wanted !== null && select.querySelector('option[value="' + CSS.escape(wanted) + '"]')) {
        select.value = wanted;
        loadHasil(Number(wanted));
    }
}

async function loadHasil(electionId) {
    hideAlert("page-alert");
    const section = document.getElementById("result-section");
    section.classList.add("d-none");

    const result = await apiGet("admin/hasil/list.php?election_id=" + electionId);
    if (!result.success) {
        showAlert("page-alert", result.message, "warning");
        return;
    }

    renderHasil(result.data);
    document.getElementById("audit-link").href = "../audit/index.html?election_id=" + electionId;
    section.classList.remove("d-none");
}

function renderHasil(data) {
    document.getElementById("result-title").textContent = "Perolehan suara - " + data.election.election_name;
    document.getElementById("stat-total").textContent = String(data.total_votes);
    document.getElementById("stat-voters").textContent = String(data.voter_count);
    document.getElementById("stat-voted").textContent = String(data.voted_count);
    document.getElementById("stat-participation").textContent = data.participation_percent + "%";

    const published = document.getElementById("result-published");
    published.className = "badge " + (data.election.result_published ? "text-bg-success" : "text-bg-secondary");
    published.textContent = data.election.result_published ? "Hasil dipublikasikan" : "Belum dipublikasikan";

    document.getElementById("tie-note").classList.toggle("d-none", !data.is_tie);

    const list = document.getElementById("result-list");
    list.textContent = "";
    const leaders = data.leaders || [];

    data.results.forEach((candidate) => {
        const isLeader = leaders.includes(candidate.id) && data.total_votes > 0;

        const row = document.createElement("div");
        row.className = "result-row";

        const head = document.createElement("div");
        head.className = "d-flex align-items-center gap-2 mb-2";

        const number = document.createElement("span");
        number.className = "result-number";
        number.textContent = String(candidate.candidate_number);
        head.appendChild(number);

        const name = document.createElement("span");
        name.className = "fw-semibold flex-grow-1";
        name.textContent = candidate.candidate_name;
        head.appendChild(name);

        if (isLeader) {
            const badge = document.createElement("span");
            badge.className = "badge text-bg-success";
            badge.textContent = data.is_tie ? "Seri" : "Unggul";
            head.appendChild(badge);
        }

        const count = document.createElement("span");
        count.className = "small hv-muted";
        count.textContent = candidate.total_votes + " suara (" + candidate.percentage + "%)";
        head.appendChild(count);

        const bar = document.createElement("div");
        bar.className = "result-bar";
        const fill = document.createElement("div");
        fill.className = "result-bar-fill" + (isLeader ? " is-leader" : "");
        fill.style.width = Math.min(100, Math.max(0, Number(candidate.percentage))) + "%";
        bar.appendChild(fill);

        row.appendChild(head);
        row.appendChild(bar);
        list.appendChild(row);
    });

    const integrity = data.integrity;
    const badge = document.getElementById("integrity-badge");
    const valid = integrity.chain_status === "VALID";
    badge.className = "badge " + (valid ? "text-bg-success" : "text-bg-danger");
    badge.textContent = valid ? "Hash chain valid" : "Hash chain tidak valid";

    document.getElementById("integrity-total").textContent = String(integrity.total_records);
    document.getElementById("integrity-last").textContent = integrity.last_hash || "-";

    const match = document.getElementById("integrity-match");
    if (integrity.votes_match_voted === false) {
        match.className = "small text-danger mb-2";
        match.textContent = "Jumlah suara tidak sama dengan jumlah pemilih yang sudah memilih.";
    } else {
        match.className = "small text-success mb-2";
        match.textContent = "Jumlah suara sesuai dengan jumlah pemilih yang sudah memilih.";
    }
}
