
/**
 * HashVote - frontend/assets/js/pemilih/pemilihan.js
 *
 * Dua halaman pemilih:
 *  - pemilihan.html          : daftar pemilihan + tombol aksi
 *  - detail-pemilihan.html   : info pemilihan + daftar kandidat (?election_id=X)
 *
 * Data dari pemilih/pemilihan/list.php.
 * Daftar pemilih dan fingerprint dari pemilih/pemilihan/voters.php.
 */

const PMH_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Sedang berlangsung",
    selesai: "Selesai",
};

const PMH_PHASE_BADGE = {
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

document.addEventListener("DOMContentLoaded", async () => {
    const page = document.body.dataset.page;

    if (page !== "pemilih-pemilihan" && page !== "pemilih-detail") {
        return;
    }

    const user = await protectPage(["pemilih"]);

    if (user === null) {
        return;
    }

    document.getElementById("user-name").textContent = user.full_name;

    if (page === "pemilih-pemilihan") {
        await pmhLoadList();
    } else {
        await pmhLoadDetail();
    }
});

function pmhBadge(text, className) {
    const badge = document.createElement("span");

    badge.className = "badge status-badge " + className;
    badge.textContent = text;

    return badge;
}

function pmhVoteBadge(election) {
    if (election.has_voted) {
        return pmhBadge("Sudah memilih", "text-bg-primary");
    }

    if (election.can_vote) {
        return pmhBadge("Belum memilih", "text-bg-warning");
    }

    return pmhBadge("Tidak dapat memilih", "text-bg-light");
}

function pmhLink(text, href, className) {
    const link = document.createElement("a");

    link.className = "btn btn-sm " + className;
    link.href = href;
    link.textContent = text;

    return link;
}

/** Tombol aksi sesuai kondisi pemilihan (dipakai di daftar dan detail). */
function pmhActions(election, includeDetail) {
    const id = encodeURIComponent(election.id);
    const links = [];

    if (includeDetail) {
        links.push(
            pmhLink(
                "Detail",
                "detail-pemilihan.html?election_id=" + id,
                "btn-outline-primary"
            )
        );
    }

    if (
        election.can_vote &&
        !election.has_voted &&
        election.phase === "berlangsung"
    ) {
        links.push(
            pmhLink(
                "Pilih Kandidat",
                "pilih-kandidat.html?election_id=" + id,
                "btn-success"
            )
        );
    }

    if (election.can_vote) {
        links.push(
            pmhLink(
                "Status Voting",
                "status-voting.html?election_id=" + id,
                "btn-outline-secondary"
            )
        );
    }

    if (election.phase === "selesai" && election.result_published) {
        links.push(
            pmhLink(
                "Lihat Hasil",
                "hasil.html?election_id=" + id,
                "btn-outline-dark"
            )
        );
    }

    return links;
}

// ---------------------------------------------------------------------
// Daftar
// ---------------------------------------------------------------------

async function pmhLoadList() {
    const result = await apiGet("pemilih/pemilihan/list.php");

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
        period.textContent =
            formatDate(election.start_date) +
            " s.d. " +
            formatDate(election.end_date);

        const badges = document.createElement("div");
        badges.className = "d-flex flex-wrap gap-2 mb-3";

        badges.appendChild(
            pmhBadge(
                PMH_PHASE_LABELS[election.phase] || election.phase,
                PMH_PHASE_BADGE[election.phase] || "text-bg-light"
            )
        );

        badges.appendChild(pmhVoteBadge(election));

        const actions = document.createElement("div");
        actions.className = "d-flex flex-wrap gap-2 mt-auto";

        pmhActions(election, true).forEach((link) => {
            actions.appendChild(link);
        });

        body.appendChild(title);
        body.appendChild(period);
        body.appendChild(badges);
        body.appendChild(actions);

        card.appendChild(body);
        col.appendChild(card);
        list.appendChild(col);
    });
}

// ---------------------------------------------------------------------
// Detail
// ---------------------------------------------------------------------

async function pmhLoadDetail() {
    const id = Number(
        new URLSearchParams(window.location.search).get("election_id")
    );

    if (!Number.isInteger(id) || id <= 0) {
        showAlert("page-alert", "ID pemilihan tidak valid.", "danger");

        document.getElementById("election-name").textContent =
            "Pemilihan tidak ditemukan";

        return;
    }

    const result = await apiGet(
        "pemilih/pemilihan/list.php?election_id=" + id
    );

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");

        document.getElementById("election-name").textContent =
            "Pemilihan tidak ditemukan";

        return;
    }

    const election = result.data;

    document.getElementById("election-name").textContent =
        election.election_name;

    document.getElementById("election-period").textContent =
        formatDate(election.start_date) +
        " s.d. " +
        formatDate(election.end_date);

    document.getElementById("election-description").textContent =
        election.description || "";

    const badges = document.getElementById("election-badges");

    badges.appendChild(
        pmhBadge(
            PMH_PHASE_LABELS[election.phase] || election.phase,
            PMH_PHASE_BADGE[election.phase] || "text-bg-light"
        )
    );

    badges.appendChild(pmhVoteBadge(election));

    const actions = document.getElementById("election-actions");

    pmhActions(election, false).forEach((link) => {
        actions.appendChild(link);
    });

    const candidates = election.candidates || [];
    const list = document.getElementById("candidate-list");

    document.getElementById("candidate-empty").classList.toggle(
        "d-none",
        candidates.length !== 0
    );

    candidates.forEach((candidate) => {
        list.appendChild(pmhCandidateCard(candidate));
    });

    // Tombol untuk melihat daftar pemilih.
    document.getElementById("voter-list-btn").addEventListener(
        "click",
        () => pmhLoadVoterList(id)
    );
}

// ---------------------------------------------------------------------
// Daftar pemilih dan fingerprint
// ---------------------------------------------------------------------

async function pmhLoadVoterList(electionId) {
    const button = document.getElementById("voter-list-btn");

    setBusy(button, true);

    const result = await apiGet(
        "pemilih/pemilihan/voters.php?election_id=" + electionId
    );

    setBusy(button, false);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    const data = result.data;

    // Jumlah pemilih terdaftar.
    document.getElementById("voter-list-total").textContent =
        data.total + " pemilih terdaftar";

    // Fingerprint SHA-256 daftar pemilih.
    document.getElementById("voter-list-fingerprint").textContent =
        data.fingerprint || "-";

    document.getElementById("voter-list-meta").classList.remove("d-none");

    // Status integritas daftar pemilih.
    const status = document.getElementById("voter-list-status");

    if (data.intact === null || data.intact === undefined) {
        status.classList.add("d-none");
    } else {
        status.classList.remove(
            "d-none",
            "text-bg-success",
            "text-bg-danger"
        );

        status.classList.add(
            data.intact ? "text-bg-success" : "text-bg-danger"
        );

        status.textContent = data.intact
            ? "Sama dengan saat diaktifkan"
            : "BERUBAH sejak diaktifkan";
    }

    // Tampilkan daftar pemilih.
    const body = document.getElementById("voter-list-body");

    body.textContent = "";

    data.voters.forEach((voter) => {
        const row = document.createElement("tr");

        const name = document.createElement("td");
        name.textContent = voter.full_name;

        const username = document.createElement("td");
        username.textContent = "@" + voter.username_unik;

        row.appendChild(name);
        row.appendChild(username);

        body.appendChild(row);
    });

    document.getElementById("voter-list-wrap").classList.remove("d-none");
}

// ---------------------------------------------------------------------
// Kartu kandidat
// ---------------------------------------------------------------------

function pmhCandidateCard(candidate) {
    const col = document.createElement("div");
    col.className = "col-md-6";

    const card = document.createElement("div");
    card.className = "card hv-card h-100";

    const body = document.createElement("div");
    body.className = "card-body";

    const head = document.createElement("div");
    head.className = "d-flex align-items-center gap-3 mb-3";

    const badge = document.createElement("span");
    badge.className = "candidate-badge";
    badge.textContent = String(candidate.candidate_number);

    const name = document.createElement("h3");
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
        label.className = "candidate-section-label mb-1";
        label.textContent = pair[0];

        const text = document.createElement("p");
        text.className = "candidate-text mb-3";
        text.textContent = pair[1];

        body.appendChild(label);
        body.appendChild(text);
    });

    card.appendChild(body);
    col.appendChild(card);

    return col;
}
