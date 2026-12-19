
/**
 * HashVote - frontend/assets/js/admin/pemilih.js
 *
 * Pengelolaan hak memilih untuk admin.
 * Admin mengundang pemilih dengan mencari username_unik.
 *
 * API:
 * - list.php   : pemilih terdaftar dan fingerprint daftar pemilih
 * - search.php : pencarian username
 * - invite.php : menambahkan pemilih berdasarkan username
 * - assign.php : mencabut hak memilih
 */

const PEMILIH_API = "admin/pemilih/";
const SEARCH_MIN_LENGTH = 3;
const SEARCH_DELAY_MS = 300;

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
let searchTimer = null;
let searchSeq = 0;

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
        showAlert(
            "page-alert",
            "ID pemilihan tidak valid. Buka halaman ini dari detail pemilihan.",
            "danger"
        );
        return;
    }

    pemilihElectionId = id;

    document.getElementById("back-link").href =
        "../pemilihan/detail.html?id=" + id;

    document.getElementById("assign-btn").addEventListener("click", submitInvite);
    document.getElementById("remove-btn").addEventListener("click", submitRemove);

    document.getElementById("available-search").addEventListener("input", () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(runSearch, SEARCH_DELAY_MS);
    });

    document.getElementById("voters-select-all").addEventListener("change", (event) => {
        toggleAll("voter-table-body", event.target.checked);
    });

    await loadPemilih();
});

async function loadPemilih() {
    const result = await apiGet(
        PEMILIH_API + "list.php?election_id=" + pemilihElectionId
    );

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        document.getElementById("election-name").textContent =
            "Pemilihan tidak ditemukan";
        return;
    }

    const data = result.data;

    pemilihEditable = data.editable;

    document.getElementById("election-name").textContent =
        data.election.election_name;

    const badge = document.getElementById("phase-badge");

    badge.className =
        "badge phase-badge " +
        (PEMILIH_PHASE_BADGE_CLASS[data.election.phase] || "text-bg-light");

    badge.textContent =
        PEMILIH_PHASE_LABELS[data.election.phase] || data.election.phase;

    document.getElementById("closed-note").classList.toggle(
        "d-none",
        data.editable
    );

    document.getElementById("assign-btn").disabled = !data.editable;
    document.getElementById("remove-btn").disabled = !data.editable;

    // Tampilkan fingerprint dan status integritas daftar pemilih.
    renderFingerprint(data.voter_list);

    renderVoters(data.voters);
}

// ---------------------------------------------------------------------
// Fingerprint daftar pemilih
// ---------------------------------------------------------------------

function renderFingerprint(info) {
    const fingerprint = document.getElementById("list-fingerprint");
    const badge = document.getElementById("list-lock-status");

    if (!info) {
        fingerprint.textContent = "-";
        badge.classList.add("d-none");
        return;
    }

    fingerprint.textContent = info.fingerprint || "-";

    if (info.intact === null || info.intact === undefined) {
        badge.classList.add("d-none");
        return;
    }

    badge.classList.remove(
        "d-none",
        "text-bg-success",
        "text-bg-danger"
    );

    badge.classList.add(
        info.intact ? "text-bg-success" : "text-bg-danger"
    );

    badge.textContent = info.intact
        ? "Sama dengan saat diaktifkan"
        : "BERUBAH sejak diaktifkan";
}

// ---------------------------------------------------------------------
// Pemilih terdaftar
// ---------------------------------------------------------------------

function renderVoters(voters) {
    const body = document.getElementById("voter-table-body");

    body.textContent = "";

    document.getElementById("voter-count").textContent =
        String(voters.length);

    document.getElementById("voter-empty").classList.toggle(
        "d-none",
        voters.length !== 0
    );

    document.getElementById("voters-select-all").checked = false;

    voters.forEach((voter) => {
        const row = document.createElement("tr");

        row.appendChild(
            checkboxCell(
                voter.id,
                !pemilihEditable || voter.has_voted === true
            )
        );

        const nameCell = document.createElement("td");

        const name = document.createElement("div");
        name.className = "fw-semibold";
        name.textContent = voter.full_name;

        const username = document.createElement("div");
        username.className = "hv-muted small";
        username.textContent = "@" + voter.username_unik;

        nameCell.appendChild(name);
        nameCell.appendChild(username);

        row.appendChild(nameCell);

        // Status suara dapat dirahasiakan selama pemilihan berlangsung.
        const statusCell = document.createElement("td");

        if (voter.has_voted === null) {
            statusCell.className = "hv-muted small";
            statusCell.textContent =
                "Dirahasiakan sampai pemilihan selesai";
        } else {
            const badge = document.createElement("span");

            badge.className =
                "badge " +
                (voter.has_voted
                    ? "text-bg-primary"
                    : "text-bg-warning");

            badge.textContent = voter.has_voted
                ? "Sudah memilih"
                : "Belum memilih";

            statusCell.appendChild(badge);
        }

        row.appendChild(statusCell);
        body.appendChild(row);
    });
}

// ---------------------------------------------------------------------
// Pencarian username
// ---------------------------------------------------------------------

function setSearchMessage(text) {
    const empty = document.getElementById("available-empty");

    empty.textContent = text;
    empty.classList.toggle("d-none", text === "");
}

async function runSearch() {
    const keyword = document
        .getElementById("available-search")
        .value
        .trim()
        .toLowerCase()
        .replace(/^@/, "");

    const body = document.getElementById("available-table-body");
    const seq = ++searchSeq;

    if (keyword.length < SEARCH_MIN_LENGTH) {
        body.textContent = "";

        setSearchMessage(
            "Ketik minimal " +
            SEARCH_MIN_LENGTH +
            " karakter untuk mencari pemilih."
        );

        return;
    }

    const result = await apiGet(
        PEMILIH_API +
        "search.php?election_id=" +
        pemilihElectionId +
        "&q=" +
        encodeURIComponent(keyword)
    );

    if (seq !== searchSeq) {
        return;
    }

    body.textContent = "";

    if (!result.success) {
        const detail =
            result.errors && result.errors.q
                ? " " + result.errors.q
                : "";

        setSearchMessage(result.message + detail);
        return;
    }

    const found = result.data.results;

    setSearchMessage(
        found.length === 0
            ? 'Tidak ada pemilih dengan username berawalan "' +
              keyword +
              '".'
            : ""
    );

    found.forEach((item) => {
        const row = document.createElement("tr");

        row.appendChild(
            checkboxCell(
                item.username_unik,
                !pemilihEditable || item.already_registered
            )
        );

        const cell = document.createElement("td");

        cell.appendChild(
            document.createTextNode("@" + item.username_unik)
        );

        if (item.already_registered) {
            const badge = document.createElement("span");

            badge.className = "badge text-bg-secondary ms-2";
            badge.textContent = "Sudah terdaftar";

            cell.appendChild(badge);
        }

        row.appendChild(cell);
        body.appendChild(row);
    });
}

// ---------------------------------------------------------------------
// Pembantu tabel
// ---------------------------------------------------------------------

function checkboxCell(value, disabled) {
    const cell = document.createElement("td");

    const box = document.createElement("input");

    box.type = "checkbox";
    box.className = "form-check-input";
    box.value = String(value);
    box.disabled = disabled;

    box.setAttribute("aria-label", "Pilih " + value);

    cell.appendChild(box);

    return cell;
}

function toggleAll(bodyId, checked) {
    document
        .querySelectorAll(
            "#" +
            bodyId +
            ' input[type="checkbox"]:not(:disabled)'
        )
        .forEach((box) => {
            box.checked = checked;
        });
}

function checkedValues(bodyId) {
    return Array.from(
        document.querySelectorAll(
            "#" +
            bodyId +
            ' input[type="checkbox"]:checked'
        )
    ).map((box) => box.value);
}

// ---------------------------------------------------------------------
// Aksi
// ---------------------------------------------------------------------

async function submitInvite() {
    const usernames = checkedValues("available-table-body");

    if (usernames.length === 0) {
        showAlert(
            "page-alert",
            "Cari lalu centang minimal satu username terlebih dahulu.",
            "warning"
        );
        return;
    }

    const button = document.getElementById("assign-btn");

    setBusy(button, true);

    const result = await apiPost(
        PEMILIH_API + "invite.php",
        {
            election_id: pemilihElectionId,
            usernames: usernames,
        }
    );

    setBusy(button, false);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", result.message, "success");

    await loadPemilih();
    await runSearch();
}

async function submitRemove() {
    const ids = checkedValues("voter-table-body").map(Number);

    if (ids.length === 0) {
        showAlert(
            "page-alert",
            "Pilih minimal satu pemilih terlebih dahulu.",
            "warning"
        );
        return;
    }

    if (
        !window.confirm(
            "Cabut hak memilih dari " + ids.length + " pemilih?"
        )
    ) {
        return;
    }

    const button = document.getElementById("remove-btn");

    setBusy(button, true);

    const result = await apiPost(
        PEMILIH_API + "assign.php",
        {
            election_id: pemilihElectionId,
            action: "remove",
            user_ids: ids,
        }
    );

    setBusy(button, false);

    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", result.message, "success");

    await loadPemilih();
    await runSearch();
}
