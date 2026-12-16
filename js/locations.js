(function () {
  const county = document.getElementById("memberCounty");
  const constituency = document.getElementById("memberConstituency");
  const ward = document.getElementById("memberWard");
  const constituencyField = document.getElementById("memberConstituencyField");
  const wardField = document.getElementById("memberWardField");
  const status = document.getElementById("memberLocationStatus");
  let constituencyRequest = 0;
  let wardRequest = 0;

  if (!county || !constituency || !ward || !status) {
    return;
  }

  function resetSelect(select, label, disabled) {
    select.replaceChildren(new Option(label, ""));
    select.disabled = disabled;
  }

  async function loadOptions(select, type, code, emptyLabel, isCurrent) {
    resetSelect(select, "Loading...", true);
    const params = new URLSearchParams({ type: type });
    if (code) {
      params.set("code", code);
    }

    const response = await fetch("locations.php?" + params.toString());
    const data = await response.json();
    if (!response.ok || !data.ok || !Array.isArray(data.locations)) {
      throw new Error(data.error || "Could not load locations.");
    }
    if (isCurrent && !isCurrent()) {
      return;
    }

    resetSelect(select, emptyLabel, false);
    data.locations.forEach(function (location) {
      const option = new Option(location.name, location.name);
      option.dataset.locationCode = location.code;
      select.add(option);
    });
  }

  function showError(error) {
    status.textContent =
      error.message || "Could not load locations. Please try again.";
  }

  county.addEventListener("change", async function () {
    const request = ++constituencyRequest;
    wardRequest++;
    resetSelect(constituency, "Select constituency", true);
    resetSelect(ward, "Select ward", true);
    status.textContent = "";
    const countyCode = county.selectedOptions[0].dataset.locationCode;
    if (!countyCode) {
      constituencyField.hidden = false;
      wardField.hidden = false;
      constituency.required = true;
      ward.required = true;
      return;
    }
    if (countyCode === "0") {
      constituencyField.hidden = true;
      wardField.hidden = true;
      constituency.required = false;
      ward.required = false;
      resetSelect(constituency, "Not applicable for Diaspora", true);
      resetSelect(ward, "Not applicable for Diaspora", true);
      return;
    }

    constituencyField.hidden = false;
    wardField.hidden = false;
    constituency.required = true;
    ward.required = true;
    try {
      await loadOptions(
        constituency,
        "constituencies",
        countyCode,
        "Select constituency",
        function () {
          return request === constituencyRequest;
        },
      );
    } catch (error) {
      if (request === constituencyRequest) {
        showError(error);
      }
    }
  });

  constituency.addEventListener("change", async function () {
    const request = ++wardRequest;
    resetSelect(ward, "Select ward", true);
    status.textContent = "";
    const constituencyCode =
      constituency.selectedOptions[0].dataset.locationCode;
    if (!constituencyCode) {
      return;
    }
    try {
      await loadOptions(
        ward,
        "wards",
        constituencyCode,
        "Select ward",
        function () {
          return request === wardRequest;
        },
      );
    } catch (error) {
      if (request === wardRequest) {
        showError(error);
      }
    }
  });

  loadOptions(county, "counties", "", "Select county").catch(showError);
})();
