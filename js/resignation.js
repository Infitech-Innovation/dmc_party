(function () {
  const form = document.getElementById("resignationForm");
  const membership = document.getElementById("resignationMembership");
  const id = document.getElementById("resignationId");
  const idError = document.getElementById("resignationIdError");
  const code = document.getElementById("resignationCode");
  const send = document.getElementById("resignationSend");
  const verify = document.getElementById("resignationVerify");
  const submit = document.getElementById("resignationSubmit");
  const verification = document.getElementById("resignationVerification");
  const confirmation = document.getElementById("resignationConfirmation");
  const result = document.getElementById("resignationResult");
  let completed = false;
  let verified = false;
  let busy = false;
  let cooldownUntil = 0;
  let cooldownTimer = null;

  function updateSendButton() {
    const secondsRemaining = Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));
    const coolingDown = secondsRemaining > 0;
    if ((!coolingDown || verified || completed) && cooldownTimer !== null) {
      clearInterval(cooldownTimer);
      cooldownTimer = null;
    }
    send.disabled = completed || verified || busy || coolingDown;
    send.textContent = verified ? "Email verified" : coolingDown ? "Code requested — retry in " + secondsRemaining + " seconds" : cooldownUntil ? "Resend verification code" : "Send verification code";
  }

  function showMessage(message, success) {
    result.hidden = false;
    result.className = "alert " + (success ? "alert-info" : "alert-danger");
    result.textContent = message;
  }

  function resetVerification() {
    verification.hidden = true;
    confirmation.hidden = true;
    code.value = "";
    result.hidden = true;
  }

  function resetIdentity() {
    resetVerification();
    verified = false;
    cooldownUntil = 0;
    clearInterval(cooldownTimer);
    cooldownTimer = null;
    updateSendButton();
  }
  function validateId(showRequired) {
    const sequential = /01234|12345|23456|34567|45678|56789|98765|87654|76543|65432|54321|43210/.test(id.value);
    const invalid = (showRequired && !id.value) || (id.value !== "" && (!/^[A-Za-z0-9]{1,50}$/.test(id.value) || sequential));
    const message = sequential
      ? "Enter a valid ID. More than four consecutive digits in sequence are not allowed."
      : invalid ? "Enter a valid ID using letters and numbers only." : "";
    id.setCustomValidity(sequential ? message : "");
    idError.textContent = message;
    id.setAttribute("aria-invalid", String(Boolean(invalid)));
  }
  membership.addEventListener("input", resetIdentity);
  id.addEventListener("input", resetIdentity);
  id.addEventListener("input", function () { validateId(false); });
  id.addEventListener("invalid", function () { validateId(true); });

  async function request(payload) {
    busy = true;
    send.disabled = verify.disabled = submit.disabled = true;
    membership.readOnly = id.readOnly = code.readOnly = true;
    try {
      const response = await fetch("resignation.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.error || "Could not process your request.");
      showMessage(data.message, true);
      return true;
    } catch (error) {
      showMessage(error.message || "Unable to connect. Please try again.", false);
      return false;
    } finally {
      busy = false;
      verify.disabled = submit.disabled = completed;
      updateSendButton();
      membership.readOnly = id.readOnly = code.readOnly = completed;
    }
  }

  form.addEventListener("submit", async function (event) {
    event.preventDefault();
    if (send.disabled) return;
    if (!membership.reportValidity() || !id.reportValidity()) return;
    resetVerification();
    if (await request({ action: "send", membershipNumber: membership.value.trim(), idNumber: id.value })) {
      cooldownUntil = Date.now() + 60000;
      updateSendButton();
      cooldownTimer = setInterval(updateSendButton, 1000);
      verification.hidden = false;
      code.focus();
    }
  });

  verify.addEventListener("click", async function () {
    if (!/^[0-9]{6}$/.test(code.value)) {
      showMessage("Enter the six-digit verification code.", false);
      code.focus();
      return;
    }
    if (await request({ action: "verify", membershipNumber: membership.value.trim(), idNumber: id.value, code: code.value })) {
      verified = true;
      updateSendButton();
      verification.hidden = true;
      confirmation.hidden = false;
      submit.focus();
    }
  });

  submit.addEventListener("click", async function () {
    if (await request({ action: "submit", confirm: true })) {
      completed = true;
      confirmation.hidden = true;
      send.disabled = true;
      membership.readOnly = id.readOnly = true;
    }
  });
})();
