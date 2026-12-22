(function () {
  const form = document.getElementById("membershipWizard");
  if (!form) return;

  const birthDate = document.getElementById("memberBirthDate");
  const gender = document.getElementById("memberSex");
  const options = form.querySelectorAll('input[name="interestGroup"]');

  function ageInNairobi(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    if (!match) return null;

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const date = new Date(Date.UTC(year, month - 1, day));
    if (year < 100 || date.getUTCFullYear() !== year || date.getUTCMonth() + 1 !== month || date.getUTCDate() !== day) return null;

    const today = Object.fromEntries(
      new Intl.DateTimeFormat("en-GB", { timeZone: "Africa/Nairobi", year: "numeric", month: "numeric", day: "numeric" })
        .formatToParts(new Date())
        .filter(part => part.type !== "literal")
        .map(part => [part.type, Number(part.value)]),
    );
    const age = today.year - year - (today.month < month || (today.month === month && today.day < day) ? 1 : 0);
    return age < 0 ? null : age;
  }

  function updateEligibility() {
    const age = ageInNairobi(birthDate.value);
    options.forEach(function (option) {
      const requiredGender = option.dataset.sigGender;
      const unavailable = (option.hasAttribute("data-sig-youth") && (age === null || age < 18 || age > 34)) ||
        (requiredGender && gender.value && gender.value !== requiredGender);
      option.disabled = Boolean(unavailable);
      option.closest(".form-check").hidden = Boolean(unavailable);
      if (unavailable) option.checked = false;
    });
  }

  birthDate.addEventListener("input", updateEligibility);
  birthDate.addEventListener("change", updateEligibility);
  gender.addEventListener("change", updateEligibility);
  form.addEventListener("reset", function () { setTimeout(updateEligibility, 0); });
  updateEligibility();
})();
