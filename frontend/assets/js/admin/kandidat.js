/**
 * HashVote - frontend/assets/js/admin/kandidat.js
 *
 * Pengelolaan kandidat untuk admin:
 *  - daftar kandidat sebuah pemilihan (admin/kandidat/index.html?election_id=1)
 *  - form tambah dan ubah kandidat (admin/kandidat/tambah.html?election_id=1[&id=5])
 * Halaman dikenali lewat atribut data-page pada <body>.
 *
 * Aturan (kandidat hanya boleh diubah sebelum pemilihan dimulai dan sebelum
 * ada suara) dijaga oleh backend. Frontend hanya menampilkan pesan penolakannya
 * dan menyembunyikan tombol yang pasti ditolak (data.editable).
 */

const KANDIDAT_API = "admin/kandidat/";
const KANDIDAT_PAGE = "admin/kandidat/";
const KANDIDAT_PEMILIHAN_PAGE = "admin/pemilihan/";

const KANDIDAT_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Berlangsung",
    selesai: "Selesai",
};

const KANDIDAT_PHASE_BADGE_CLASS = {
    draft: "text-bg-light",
    belum_dimulai: "text-bg-secondary",
    berlangsung: "text-bg-success",
    selesai: "text-bg-dark",
};

let kandidatElectionId = null;

document.addEventListener("DOMContentLoaded", async () => {
    const page = document.body.dataset.page;
    if (page !== "admin-kandidat" && page !== "admin-kandidat-tambah") {
        return;
    }

    const user = await protectPage(["admin"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    kandidatElectionId = readPositiveParam("election_id");
    if (kandidatElectionId === null) {
        showAlert("page-alert", "ID pemilihan tidak valid. Buka halaman ini dari detail pemilihan.", "danger");
        return;
    }

    document.getElementById("back-link").href =
        page === "admin-kandidat"
            ? "../pemilihan/detail.html?id=" + kandidatElectionId
            : "index.html?election_id=" + kandidatElectionId;

    if (page === "admin-kandidat") {
        await initKandidatList();
    } else {
        await initKandidatForm();
    }
});

/** Membaca parameter query berupa bilangan bulat positif, atau null. */
function readPositiveParam(name) {
    const raw = new URLSearchParams(window.location.search).get(name);
    const value = Number(raw);
    return raw !== null && Number.isInteger(value) && value > 0 ? value : null;
}

// ---------------------------------------------------------------------
// Daftar kandidat
// ---------------------------------------------------------------------

async function initKandidatList() {
    await loadKandidatList();
}

async function loadKandidatList() {
    const result = await apiGet(KANDIDAT_API + "list.php?election_id=" + kandidatElectionId);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }

    const data = result.data;
    document.getElementById("election-name").textContent = data.election.election_name;

    const badge = document.getElementById("phase-badge");
    badge.className = "badge phase-badge " + (KANDIDAT_PHASE_BADGE_CLASS[data.election.phase] || "text-bg-light");
    badge.textContent = KANDIDAT_PHASE_LABELS[data.election.phase] || data.election.phase;

    const addLink = document.getElementById("add-link");
    if (data.editable) {
        addLink.href = "tambah.html?election_id=" + kandidatElectionId;
        addLink.classList.remove("disabled");
        addLink.removeAttribute("aria-disabled");
    } else {
        addLink.href = "#";
        addLink.classList.add("disabled");
        addLink.setAttribute("aria-disabled", "true");
    }
    document.getElementById("editable-note").classList.toggle("d-none", data.editable);

    renderKandidatRows(data.candidates, data.editable);
}

function renderKandidatRows(candidates, editable) {
    const body = document.getElementById("candidate-table-body");
    body.textContent = "";
    document.getElementById("empty-state").classList.toggle("d-none", candidates.length !== 0);

    candidates.forEach((candidate) => {
        const row = document.createElement("tr");

        row.appendChild(kandidatCell(String(candidate.candidate_number), "text-center fw-semibold"));
        row.appendChild(kandidatCell(candidate.candidate_name, "fw-semibold"));
        row.appendChild(kandidatCell(candidate.vision || "-", "candidate-text hv-muted small"));
        row.appendChild(kandidatCell(candidate.mission || "-", "candidate-text hv-muted small"));

        const actionCell = document.createElement("td");
        actionCell.className = "text-end text-nowrap";
        if (editable) {
            const edit = document.createElement("a");
            edit.className = "btn btn-outline-primary btn-sm me-2";
            edit.href = "tambah.html?election_id=" + kandidatElectionId + "&id=" + encodeURIComponent(candidate.id);
            edit.textContent = "Ubah";
            actionCell.appendChild(edit);

            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "btn btn-outline-danger btn-sm";
            remove.textContent = "Hapus";
            remove.addEventListener("click", () => deleteKandidat(candidate));
            actionCell.appendChild(remove);
        }
        row.appendChild(actionCell);

        body.appendChild(row);
    });
}

async function deleteKandidat(candidate) {
    if (!window.confirm("Hapus kandidat \"" + candidate.candidate_name + "\"?")) {
        return;
    }

    const result = await apiPost(KANDIDAT_API + "delete.php", { id: candidate.id });
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Kandidat berhasil dihapus.", "success");
    await loadKandidatList();
}

// ---------------------------------------------------------------------
// Form tambah / ubah kandidat
// ---------------------------------------------------------------------

async function initKandidatForm() {
    const form = document.getElementById("candidate-form");
    const editId = readPositiveParam("id");

    document.getElementById("cancel-link").href = "index.html?election_id=" + kandidatElectionId;

    // Data pemilihan (nama, boleh diubah atau tidak) dan data kandidat untuk mode ubah
    const result = await apiGet(KANDIDAT_API + "list.php?election_id=" + kandidatElectionId);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        form.querySelectorAll("input, textarea, button").forEach((el) => { el.disabled = true; });
        return;
    }

    document.getElementById("election-name").textContent = result.data.election.election_name;

    if (!result.data.editable) {
        showAlert("page-alert", "Kandidat hanya bisa diubah sebelum pemilihan dimulai dan sebelum ada suara masuk.", "warning");
        form.querySelectorAll("input, textarea, button").forEach((el) => { el.disabled = true; });
        return;
    }

    if (editId !== null) {
        const candidate = result.data.candidates.find((c) => c.id === editId);
        if (!candidate) {
            showAlert("page-alert", "Kandidat tidak ditemukan pada pemilihan ini.", "danger");
            form.querySelectorAll("input, textarea, button").forEach((el) => { el.disabled = true; });
            return;
        }
        document.getElementById("form-title").textContent = "Ubah Kandidat";
        document.getElementById("crumb-title").textContent = "Ubah Kandidat";
        form.elements.namedItem("candidate_number").value = candidate.candidate_number;
        form.elements.namedItem("candidate_name").value = candidate.candidate_name;
        form.elements.namedItem("vision").value = candidate.vision || "";
        form.elements.namedItem("mission").value = candidate.mission || "";
    }

    form.addEventListener("submit", (event) => handleKandidatSubmit(event, editId));
}

async function handleKandidatSubmit(event, editId) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');

    clearFieldErrors(form);
    hideAlert("page-alert");
    setBusy(button, true);

    const number = fieldValue(form, "candidate_number").trim();
    const payload = {
        candidate_name: fieldValue(form, "candidate_name").trim(),
        vision: fieldValue(form, "vision").trim(),
        mission: fieldValue(form, "mission").trim(),
    };

    let result;
    if (editId === null) {
        payload.election_id = kandidatElectionId;
        if (number !== "") {
            payload.candidate_number = number;
        }
        result = await apiPost(KANDIDAT_API + "create.php", payload);
    } else {
        payload.id = editId;
        payload.candidate_number = number;
        result = await apiPost(KANDIDAT_API + "update.php", payload);
    }

    setBusy(button, false);

    if (!result.success) {
        showFieldErrors(form, result.errors);
        showAlert("page-alert", result.message, "danger");
        return;
    }

    showAlert("page-alert", "Kandidat berhasil disimpan. Anda akan dialihkan ke daftar kandidat.", "success");
    setTimeout(() => redirectTo(KANDIDAT_PAGE + "index.html?election_id=" + kandidatElectionId), 1200);
}

// ---------------------------------------------------------------------
// Bantuan
// ---------------------------------------------------------------------

function kandidatCell(text, className) {
    const cell = document.createElement("td");
    if (className) {
        cell.className = className;
    }
    cell.textContent = text;
    return cell;
}
