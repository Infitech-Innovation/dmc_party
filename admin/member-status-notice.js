function showMemberStatusNotice(data) {
  const notice = document.getElementById("member-status-notice");
  const approved = data.status === "active";
  const withdrawn = data.status === "withdrawn";
  const outcome = withdrawn ? "Membership withdrawn." : approved ? "Application approved." : "Application rejected.";
  const unchanged = withdrawn ? "This membership was already withdrawn." : approved ? "This application was already approved." : "This application was already rejected.";
  let message = data.changed ? outcome : unchanged;
  if (data.emailStatus === "sent") message += " The notification was accepted by the email server.";
  if (data.emailStatus === "failed") message += " The email notification could not be sent; please contact the applicant.";
  if (data.emailStatus === "missing") message += " No valid email address is available for notification.";
  notice.textContent = message;
  notice.hidden = false;
  notice.style.cssText = "margin:0 0 18px;padding:12px 16px;border-radius:8px;line-height:1.5;" +
    (data.emailStatus === "failed" || data.emailStatus === "missing"
      ? "background:#fff7df;color:#765200;" : "background:#eaf8f1;color:#0f6b2a;");
}

function updateMemberActionButtons(member) {
  const button = document.getElementById("drawer-approve-btn");
  const reject = document.getElementById("drawer-reject-btn");
  const finalised = ["active", "approved", "rejected"].includes(member.status);
  const withdrawn = member.status === "withdrawn";
  button.textContent = finalised ? "Withdraw Membership" : withdrawn ? "Membership withdrawn" : "Approve member";
  button.dataset.nextStatus = finalised ? "withdrawn" : "active";
  button.disabled = withdrawn;
  if (reject) reject.hidden = finalised || withdrawn;
}

function confirmMemberStatusChange(status, member, onConfirm) {
  if (!member || !["active", "withdrawn", "rejected"].includes(status)) return;
  const withdrawing = status === "withdrawn";
  const rejecting = status === "rejected";
  const dialog = document.createElement("dialog");
  dialog.className = "member-confirmation";
  dialog.setAttribute("aria-labelledby", "member-confirmation-title");
  dialog.setAttribute("aria-describedby", "member-confirmation-description");
  dialog.innerHTML = '<h2 id="member-confirmation-title"></h2>' +
    '<p id="member-confirmation-description"></p>' +
    '<p class="member-confirmation-name"></p>' +
    '<div class="member-confirmation-actions">' +
    '<button type="button" class="member-confirmation-cancel" autofocus>Cancel</button>' +
    '<button type="button" class="member-confirmation-submit"></button></div>';
  dialog.querySelector("h2").textContent = withdrawing ? "Confirm withdrawal" : rejecting ? "Confirm rejection" : "Confirm approval";
  dialog.querySelector("#member-confirmation-description").textContent = withdrawing
    ? "Are you sure you want to withdraw this membership?"
    : rejecting ? "Are you sure you want to reject this application?" : "Are you sure you want to approve this member?";
  dialog.querySelector(".member-confirmation-name").textContent =
    [member.full_name, member.membership_number].filter(Boolean).join(" · ");
  dialog.querySelector(".member-confirmation-submit").textContent = withdrawing ? "Withdraw membership" : rejecting ? "Reject application" : "Approve member";
  dialog.querySelector(".member-confirmation-cancel").addEventListener("click", () => dialog.close());
  dialog.querySelector(".member-confirmation-submit").addEventListener("click", () => {
    dialog.close();
    onConfirm();
  }, { once: true });
  dialog.addEventListener("close", () => dialog.remove(), { once: true });
  document.body.appendChild(dialog);
  dialog.showModal();
}
