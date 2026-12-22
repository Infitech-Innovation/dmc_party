(function () {
  const rows = document.getElementById("resignation-queue");
  const message = document.getElementById("resignation-queue-message");
  const pagination = document.getElementById("resignation-pagination");
  const count = document.getElementById("resignation-count");
  const previous = document.getElementById("resignation-previous");
  const next = document.getElementById("resignation-next");
  const filter = document.getElementById("resignation-filter");
  const confirmDialog = document.getElementById("resignation-confirm-dialog");
  const confirmMember = document.getElementById("resignation-confirm-member");
  let pendingRequest = null;
  let page = 1;
  let csrf = "";
  let canManage = false;
  const initialFilter = new URLSearchParams(window.location.search).get("resignations");
  if (initialFilter === "pending" || initialFilter === "processed") filter.value = initialFilter;

  function cell(row, value) {
    const element = document.createElement("td");
    element.textContent = value || "—";
    row.appendChild(element);
    return element;
  }

  async function processRequest(id, button) {
    button.disabled = true;
    message.textContent = "Processing request…";
    try {
      const response = await fetch("api/resignations.php", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
        body: JSON.stringify({ action: "process", id: Number(id) }),
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || "Could not complete the action.");
      message.textContent = "Resignation processed.";
      await load();
    } catch (error) {
      message.textContent = error.message || "Could not complete the action.";
      button.disabled = false;
    }
  }

  async function load() {
    try {
      const params = new URLSearchParams({ page: String(page), status: filter.value });
      const response = await fetch("api/resignations.php?" + params.toString(), { credentials: "same-origin", cache: "no-store" });
      if (response.status === 401) {
        window.location.replace("./login.html");
        return;
      }
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || "Could not load resignation requests.");
      csrf = data.csrf;
      canManage = data.canManage;
      rows.replaceChildren();
      data.requests.forEach(request => {
        const row = document.createElement("tr");
        const memberCell = cell(row, "");
        memberCell.textContent = "";
        const member = document.createElement("div");
        member.className = "member";
        const avatar = document.createElement("span");
        avatar.className = "member-avatar";
        avatar.textContent = ((request.surname || "").charAt(0) + (request.other_names || "").charAt(0)).toUpperCase() || "DM";
        const name = document.createElement("strong");
        name.textContent = ((request.surname || "") + " " + (request.other_names || "")).trim() || "—";
        member.append(avatar, name);
        memberCell.appendChild(member);
        cell(row, request.membership_number);
        cell(row, request.created_at);
        const statusCell = cell(row, "");
        statusCell.textContent = "";
        const status = document.createElement("span");
        status.className = "status " + (request.status === "processed" ? "processed" : "pending");
        status.textContent = request.status === "processed" ? "Processed" : "Pending";
        statusCell.appendChild(status);
        if (request.status === "processed") {
          const detail = document.createElement("span");
          detail.className = "status-detail";
          detail.textContent = "By " + (request.processed_by || "—") + " · " + (request.processed_at || "—");
          statusCell.appendChild(detail);
        }
        const actions = cell(row, "");
        actions.textContent = "";
        if (canManage && request.status === "pending") {
          const button = document.createElement("button");
          button.type = "button";
          button.className = "filter-button";
          button.textContent = "Process resignation";
          button.addEventListener("click", () => {
            pendingRequest = { id: request.id, button };
            const name = ((request.surname || "") + " " + (request.other_names || "")).trim();
            confirmMember.textContent = [name, request.membership_number].filter(Boolean).join(" · ");
            confirmDialog.showModal();
          });
          actions.appendChild(button);
        }
        rows.appendChild(row);
      });
      if (!data.requests.length) {
        const row = document.createElement("tr");
        const empty = cell(row, filter.value === "processed" ? "No resigned members on this page." : "No resignation requests on this page.");
        empty.colSpan = 5;
        rows.appendChild(row);
      }
      pagination.textContent = "Page " + page + " · " + data.total + " request(s)";
      count.textContent = data.total + " request" + (data.total === 1 ? "" : "s");
      previous.disabled = page <= 1;
      next.disabled = page * 25 >= data.total;
    } catch (error) {
      message.textContent = error.message || "Could not load resignation requests.";
    }
  }

  document.getElementById("resignation-confirm-cancel").addEventListener("click", () => confirmDialog.close());
  confirmDialog.addEventListener("close", () => { pendingRequest = null; });
  document.getElementById("resignation-confirm-submit").addEventListener("click", () => {
    if (!pendingRequest) return;
    const request = pendingRequest;
    pendingRequest = null;
    confirmDialog.close();
    processRequest(request.id, request.button);
  });
  document.getElementById("resignation-refresh").addEventListener("click", load);
  filter.addEventListener("change", () => { page = 1; load(); });
  previous.addEventListener("click", () => { if (page > 1) { page--; load(); } });
  next.addEventListener("click", () => { page++; load(); });
  load();
})();
