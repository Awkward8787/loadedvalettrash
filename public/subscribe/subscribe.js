/* Loaded Valet Trash subscribe page: creates the resident account and redirects to Square's $20/month checkout. */
(function () {
  "use strict";
  var params = new URLSearchParams(window.location.search);
  var API = (params.get("api") || document.body.getAttribute("data-api") || "").replace(/\/+$/, "");
  var form = document.getElementById("subscribe-form");
  var notice = document.getElementById("notice");
  var select = document.getElementById("property-select");
  var otherRow = document.getElementById("complex-name-row");
  var submitBtn = document.getElementById("submit-btn");
  var OFFLINE_MSG = "Online sign-up isn't open yet. Call (229) 595-8852 or email info@loadedvalet.com and we'll set up your door.";

  function show(msg, kind) {
    notice.hidden = !msg;
    notice.className = "notice" + (kind ? " " + kind : "");
    notice.textContent = msg || "";
    if (msg) notice.scrollIntoView({ behavior: "smooth", block: "center" });
  }

  if (params.get("status") === "success") {
    document.getElementById("signup").hidden = true;
    document.getElementById("done").hidden = false;
  }

  function fetchJSON(url, opts, ms) {
    var ctrl = typeof AbortController === "function" ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, ms || 12000) : null;
    return fetch(url, Object.assign({ signal: ctrl && ctrl.signal, headers: { "Content-Type": "application/json", "Accept": "application/json" } }, opts || {}))
      .then(function (r) {
        return r.text().then(function (t) {
          var body = null;
          try { body = t ? JSON.parse(t) : null; } catch (e) { body = null; }
          return { status: r.status, ok: r.ok, body: body };
        });
      })
      .finally(function () { if (timer) clearTimeout(timer); });
  }

  // Serviced complexes (no gate codes are ever returned by this endpoint).
  if (API) {
    fetchJSON(API + "/customer/properties", { method: "GET" }, 8000).then(function (res) {
      if (!res.ok || !res.body || !Array.isArray(res.body.items)) return;
      res.body.items.forEach(function (p) {
        var o = document.createElement("option");
        o.value = p.id;
        o.textContent = p.name + (p.city ? " (" + p.city + ")" : "");
        select.insertBefore(o, select.lastElementChild);
      });
    }).catch(function () { /* API not live yet: "not listed" still works */ });
  }
  select.addEventListener("change", function () {
    var other = select.value === "other";
    otherRow.hidden = !other;
    form.elements.complex_name.required = other;
  });

  function clearInvalid() {
    Array.prototype.forEach.call(form.querySelectorAll("[aria-invalid]"), function (el) { el.removeAttribute("aria-invalid"); });
  }
  function invalid(name, msg) {
    var el = form.elements[name];
    if (el) { el.setAttribute("aria-invalid", "true"); el.focus(); }
    show(msg, "error");
    return false;
  }
  function validate() {
    clearInvalid();
    var f = form.elements;
    if (!f.full_name.value.trim()) return invalid("full_name", "Enter your full name.");
    if ((f.phone.value.replace(/\D/g, "")).length < 10) return invalid("phone", "Enter a 10-digit phone number.");
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.value.trim())) return invalid("email", "Enter a valid email address.");
    var pw = f.password.value;
    if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return invalid("password", "Password needs 8+ characters with a letter and a number.");
    if (!select.value) return invalid("property_id", "Choose your apartment complex.");
    if (select.value === "other" && !f.complex_name.value.trim()) return invalid("complex_name", "Type your complex name and street address.");
    if (!f.unit_number.value.trim()) return invalid("unit_number", "Enter your unit number.");
    if (!f.agree_set_out_rules.checked) return invalid("agree_set_out_rules", "Please agree to the set-out rules.");
    return true;
  }

  function payload() {
    var f = form.elements;
    var other = select.value === "other";
    var body = {
      full_name: f.full_name.value.trim(), email: f.email.value.trim().toLowerCase(), phone: f.phone.value.trim(),
      password: f.password.value, building_label: f.building_label.value.trim() || null, unit_number: f.unit_number.value.trim(),
      gate_instructions: f.gate_instructions.value.trim() || null, agree_set_out_rules: true, source: "web"
    };
    if (other) body.complex_name = f.complex_name.value.trim(); else body.property_id = select.value;
    return body;
  }

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    if (!validate()) return;
    if (!API) { show(OFFLINE_MSG, ""); return; }
    submitBtn.disabled = true;
    var label = submitBtn.textContent;
    submitBtn.textContent = "Opening Square checkout...";
    show("", "");
    fetchJSON(API + "/customer/subscription/checkout", { method: "POST", body: JSON.stringify(payload()) })
      .then(function (res) {
        if (res.ok && res.body && /^https:\/\//.test(res.body.checkout_url || "")) {
          window.location.assign(res.body.checkout_url);
          return;
        }
        var err = (res.body && res.body.error) || {};
        if (res.status === 409) show(err.message || "That email already has an account. Sign in in the Loaded Valet app.", "error");
        else if (res.status === 422) {
          var field = err.fields && err.fields[0];
          if (field && form.elements[field.field]) form.elements[field.field].setAttribute("aria-invalid", "true");
          show((field && field.message) || err.message || "Please check the form.", "error");
        } else if (res.status === 503) show(OFFLINE_MSG, "");
        else show(err.message || "Something went wrong. Try again, or call (229) 595-8852.", "error");
      })
      .catch(function () { show(OFFLINE_MSG, ""); })
      .finally(function () { submitBtn.disabled = false; submitBtn.textContent = label; });
  });
})();
