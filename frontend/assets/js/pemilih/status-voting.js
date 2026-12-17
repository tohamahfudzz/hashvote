/**
 * HashVote - frontend/assets/js/pemilih/status-voting.js
 *
 * status-voting.html?election_id=X : status suara pemilih pada satu pemilihan.
 * Pilihan kandidat sengaja tidak ditampilkan karena tidak disimpan terkait identitas.
 */

const STATUS_PHASE_LABELS = {
    draft: "Draft",
    belum_dimulai: "Belum dimulai",
    berlangsung: "Sedang berlangsung",
    selesai: "Selesai",
};

document.addEventListener("DOMContentLoaded", async () => {
    if (document.body.dataset.page !== "pemilih-status") {
        return;
    }

    const user = await protectPage(["pemilih"]);
    if (user === null) {
        return;
    }
    document.getElementById("user-name").textContent = user.full_name;

    const params = new URLSearchParams(window.location.search);
    const id = Number(params.get("election_id"));
    if (!Number.isInteger(id) || id <= 0) {
        showAlert("page-alert", "ID pemilihan tidak valid.", "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }

    const result = await apiGet("pemilih/voting/status.php?election_id=" + id);
    if (!result.success) {
        showAlert("page-alert", result.message, "danger");
        document.getElementById("election-name").textContent = "Pemilihan tidak ditemukan";
        return;
    }

    const status = result.data;
    document.getElementById("election-name").textContent = status.election_name;
    document.getElementById("election-period").textContent =
        formatDate(status.start_date) + " s.d. " + formatDate(status.end_date);

    if (params.get("baru") === "1" && status.has_voted) {
        showAlert("page-alert", "Suara Anda berhasil direkam. Terima kasih sudah berpartisipasi.", "success");
    }

    const badge = document.getElementById("status-badge");
    const message = document.getElementById("status-message");
    const actions = document.getElementById("status-actions");

    if (status.has_voted) {
        badge.className = "badge status-badge fs-6 text-bg-primary";
        badge.textContent = "Sudah memilih";
        message.textContent = "Suara Anda sudah tercatat pada pemilihan ini.";
        document.getElementById("secrecy-note").classList.remove("d-none");
    } else if (status.can_vote && status.phase === "berlangsung") {
        badge.className = "badge status-badge fs-6 text-bg-warning";
        badge.textContent = "Belum memilih";
        message.textContent = "Anda belum memberikan suara. Pemilihan sedang berlangsung.";
        actions.appendChild(statusLink("Pilih Kandidat", "pilih-kandidat.html?election_id=" + id, "btn-success"));
    } else if (status.can_vote) {
        badge.className = "badge status-badge fs-6 text-bg-warning";
        badge.textContent = "Belum memilih";
        message.textContent = "Pemilihan ini berstatus: " + (STATUS_PHASE_LABELS[status.phase] || status.phase) + ".";
    } else {
        badge.className = "badge status-badge fs-6 text-bg-light";
        badge.textContent = "Tidak dapat memilih";
        message.textContent = "Anda tidak terdaftar sebagai pemilih pada pemilihan ini.";
    }

    actions.appendChild(statusLink("Detail Pemilihan", "detail-pemilihan.html?election_id=" + id, "btn-outline-primary"));
    actions.appendChild(statusLink("Dashboard", "dashboard.html", "btn-outline-secondary"));
});

function statusLink(text, href, className) {
    const link = document.createElement("a");
    link.className = "btn btn-sm " + className;
    link.href = href;
    link.textContent = text;
    return link;
}
