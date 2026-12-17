/**
 * HashVote - frontend/assets/js/pemilih/hasil.js
 *
 * hasil.html            : daftar pemilihan yang hasilnya boleh dilihat
 * hasil.html?election_id: hasil satu pemilihan
 * Data dari pemilih/hasil/list.php (backend hanya memberi hasil bila pemilihan
 * selesai, dipublikasikan, dan pemilih terdaftar).
 */

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "pemilih-hasil") {
        return;
    }

    const user = await protectPage(["pemilih"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    const raw = new URLSearchParams(window.location.search).get("election_id");
    if (raw === null) {
        await phasilLoadList();
        return;
    }

    const id = Number(raw);
    if (!Number.isInteger(id) || id <= 0) {
        showAlert("page-alert", "ID pemilihan tidak valid.", "danger");
        return;
    }
    await phasilLoadDetail(id);
});

async function phasilLoadList() {
    const result = await apiGet("pemilih/hasil/list.php");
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
        const col = document.createElement("div");
        col.className = "col-md-6 col-lg-4";
        const card = document.createElement("div");
        card.className = "card hv-card election-card";
        const body = document.createElement("div");
        body.className = "card-body d-flex flex-column";

        const title = document.createElement("h2");
        title.className = "h5 fw-bold mb-2";
        title.textContent = election.election_name;
        const period = document.createElement("p");
        period.className = "election-period mb-3";
        period.textContent = formatDate(election.start_date) + " s.d. " + formatDate(election.end_date);
        const link = document.createElement("a");
        link.className = "btn btn-primary btn-sm mt-auto align-self-start";
        link.href = "hasil.html?election_id=" + encodeURIComponent(election.id);
        link.textContent = "Lihat Hasil";

        body.appendChild(title);
        body.appendChild(period);
        body.appendChild(link);
        card.appendChild(body);
        col.appendChild(card);
        list.appendChild(col);
    });
}

async function phasilLoadDetail(id) {
    const result = await apiGet("pemilih/hasil/list.php?election_id=" + id);
    document.getElementById("list-section").classList.add("d-none");

    if (!result.success) {
        showAlert("page-alert", result.message, "warning");
        const back = document.createElement("a");
        back.className = "btn btn-outline-secondary btn-sm";
        back.href = "hasil.html";
        back.textContent = "Kembali";
        document.getElementById("page-alert").after(back);
        return;
    }

    const data = result.data;
    document.getElementById("result-section").classList.remove("d-none");
    document.getElementById("result-title").textContent = "Perolehan suara - " + data.election.election_name;
    document.getElementById("stat-total").textContent = String(data.total_votes);
    document.getElementById("stat-voted").textContent = data.voted_count + " dari " + data.voter_count;
    document.getElementById("stat-participation").textContent = data.participation_percent + "%";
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
        const name = document.createElement("span");
        name.className = "fw-semibold flex-grow-1";
        name.textContent = candidate.candidate_name;
        head.appendChild(number);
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
    const valid = integrity.chain_status === "VALID";
    const badge = document.getElementById("integrity-badge");
    badge.className = "badge " + (valid ? "text-bg-success" : "text-bg-danger");
    badge.textContent = valid ? "Hash chain valid" : "Hash chain tidak valid";
    document.getElementById("integrity-total").textContent = String(integrity.total_records);
    document.getElementById("integrity-last").textContent = integrity.last_hash || "-";
}
