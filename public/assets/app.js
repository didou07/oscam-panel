/* Page enhancements. The add forms (reseller, server) and the small windows need JavaScript. */
document.addEventListener("submit", function (event) {
  var message = (event.submitter && event.submitter.getAttribute("data-confirm")) || event.target.getAttribute("data-confirm");
  if (message && !window.confirm(message)) {
    event.preventDefault();
  }
});

document.addEventListener("click", function (event) {
  var button = event.target.closest("[data-fill-password]");
  if (button) {
    var input = document.getElementById(button.getAttribute("data-fill-password"));
    // eight random digits, easy to type on a receiver
    var digits = "";
    while (digits.length < 8) {
      var n = window.crypto.getRandomValues(new Uint8Array(1))[0];
      if (n < 250) { digits += n % 10; }
    }
    input.value = digits;
    return;
  }
});

/* search as you type: only the results are replaced, so the field keeps focus */
(function () {
  var form = document.querySelector("form.search");
  if (!form || !document.getElementById("results")) { return; }
  var timer, request;
  function search(auto) {
    var url = new URL(form.getAttribute("action"), location.href);
    url.search = new URLSearchParams(new FormData(form)).toString();
    if (auto === true) { url = new URL(location.href); }
    if (request) { request.abort(); }
    request = new AbortController();
    fetch(url, { signal: request.signal, headers: auto === true ? { "X-Auto": "1" } : {} }).then(function (r) { return r.text(); }).then(function (html) {
      var next = new DOMParser().parseFromString(html, "text/html").getElementById("results");
      if (!next) { location.assign(url); return; }
      // keep the ticks across a refresh; a client that left the list is no longer selected
      var ticked = Array.from(document.querySelectorAll(".pick:checked"), function (box) { return box.value; });
      next.querySelectorAll(".pick").forEach(function (box) { box.checked = ticked.indexOf(box.value) >= 0; });
      document.getElementById("results").replaceWith(next);
      refreshPicked();
      history.replaceState(null, "", url);
    }).catch(function () {});
  }
  if (form.classList.contains("list-search")) {
    setInterval(function () {
      if (!document.hidden && !document.getElementById("results").contains(document.activeElement)) { search(true); }
    }, 30000);
  }
  form.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(search, 200); });
  form.addEventListener("submit", function (event) { event.preventDefault(); clearTimeout(timer); search(); });
  form.addEventListener("change", function () { clearTimeout(timer); timer = setTimeout(search, 50); });
})();

/* two-factor QR code, drawn in the browser so the secret is never sent elsewhere */
var qrBox = document.querySelector("[data-qr]");
if (qrBox && window.qrcode) {
  var qr = window.qrcode(0, "M");
  qr.addData(qrBox.getAttribute("data-qr"));
  qr.make();
  qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
}
/* success messages fade away; errors stay */
setTimeout(function () {
  document.querySelectorAll(".flash.ok").forEach(function (m) { m.style.opacity = 0; setTimeout(function () { m.remove(); }, 400); });
}, 4000);
/* show that a button was pressed and block double sends */
document.addEventListener("submit", function (event) {
  if (!event.defaultPrevented && event.submitter && !event.target.matches(".search")) { event.submitter.classList.add("busy"); }
});
/* a new client's duration sets the date; typing a date leaves no duration chosen */
document.addEventListener("change", function (event) {
  var form = event.target.closest("form");
  if (event.target.name === "term") { form.querySelector("input[name=expire_date]").value = event.target.getAttribute("data-until"); }
  if (event.target.name === "expire_date") {
    form.querySelectorAll("input[name=term]").forEach(function (t) { t.checked = t.getAttribute("data-until") === event.target.value; });
  }
});
/* quick expiry buttons: from the expiry date or from today, whichever is later; 0 = unlimited */
document.addEventListener("click", function (event) {
  var button = event.target.closest("[data-add-months]");
  if (!button) { return; }
  var input = button.closest("form").querySelector("input[name=expire_date]");
  var months = Number(button.getAttribute("data-add-months"));
  if (!months) { input.value = ""; return; }
  var now = new Date();
  var today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
  var date = new Date(Math.max(input.valueAsNumber || today, today));
  var day = date.getUTCDate();
  date.setUTCDate(1);
  date.setUTCMonth(date.getUTCMonth() + months);
  /* 31 January + 1 month = the last day of February, not early March */
  var last = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0)).getUTCDate();
  date.setUTCDate(Math.min(day, last));
  input.valueAsNumber = date.getTime();
});

document.addEventListener("click", function (event) {
  var button = event.target.closest("[data-copy-input]");
  if (!button) { return; }
  document.getElementById(button.getAttribute("data-copy-input")).select();
  if (document.execCommand("copy")) { button.textContent = L("Copied", "تم النسخ"); }
});

/* small windows: add and edit forms open over the current page; without this script the links still work */
(function () {
  function show(box) {
    document.body.appendChild(box);
    var head = box.querySelector(".panel");
    if (head && !box.querySelector(".dialog-x")) {
      var x = document.createElement("button");
      x.type = "button";
      x.className = "dialog-x";
      x.textContent = "×";
      x.setAttribute("data-close", "");
      x.setAttribute("aria-label", L("Close", "إغلاق"));
      head.prepend(x);
    }
    box.showModal();
    var first = box.querySelector("input:not([type=hidden]), select");
    if (first) { first.focus(); }
  }
  function load(url, part) {
    fetch(url).then(function (r) {
      if (!r.ok || r.redirected) { throw new Error(); }
      return r.text();
    }).then(function (html) {
      var page = new DOMParser().parseFromString(html, "text/html");
      var parts = page.querySelectorAll(part || "main.content dialog > .panel");
      if (!parts.length) { parts = page.querySelectorAll("main.content > .panel"); }
      if (!parts.length) { throw new Error(); }
      var box = document.createElement("dialog");
      box.className = "window temporary";
      var title = page.querySelector("main.content .page-head h1");
      if (title && !parts[0].querySelector(":scope > h2")) {
        var head = document.createElement("h2");
        head.textContent = title.textContent;
        parts[0].prepend(head);
      }
      parts.forEach(function (node) {
        if (node.tagName === "FORM" && !node.getAttribute("action")) { node.setAttribute("action", url); }
        box.appendChild(node);
      });
      box.addEventListener("close", function () { box.remove(); });
      show(box);
    }).catch(function () { location.assign(url); });
  }
  /* a tap on the dark area closes the window; a drag that only ends there does not */
  var pressed;
  document.addEventListener("pointerdown", function (event) { pressed = event.target; });
  document.addEventListener("click", function (event) {
    if (event.target === pressed && event.target.matches("dialog.window")) { event.target.close(); return; }
    if (event.ctrlKey || event.metaKey || event.shiftKey || !window.HTMLDialogElement) { return; }
    var close = event.target.closest("dialog [data-close]");
    if (close) { event.preventDefault(); close.closest("dialog").close(); return; }
    var opener = event.target.closest("[data-open]");
    if (opener) { show(document.getElementById(opener.getAttribute("data-open"))); return; }
    var link = event.target.closest("a[data-window]");
    if (link) { event.preventDefault(); load(link.getAttribute("href"), link.getAttribute("data-window")); }
  });
})();
/* Money summary: follows the ticked packages and the chosen duration. The server checks everything again. */
function money(n) { return n.toLocaleString("en-US") + " " + document.body.dataset.currency; }

function refreshSummary(form) {
  var summary = form && form.querySelector("[data-summary]");
  if (!summary) { return; }
  var picked = form.querySelector("input[name=months]:checked");
  var button = form.querySelector("[data-submit]");
  var paying = summary.hasAttribute("data-balance");
  var cost = picked ? Number(picked.getAttribute("data-cost")) : 0;
  var set = function (key, text) {
    var node = summary.querySelector("[data-sum=" + key + "]");
    if (node) { node.textContent = text; }
  };
  set("until", picked ? picked.getAttribute("data-until") : "—");
  var fee = picked ? Number(picked.getAttribute("data-fee")) : 0;
  var row = summary.querySelector(".fee");
  if (row) { row.hidden = !fee; set("fee", money(fee)); }
  if (paying) {
    set("cost", picked ? money(cost) : "—");
    set("after", picked && cost <= Number(summary.getAttribute("data-balance")) ? money(Number(summary.getAttribute("data-balance")) - cost) : "—");
    summary.classList.toggle("short", !picked);
  }
  if (button) {
    var lacks = paying && picked ? Math.max(0, cost - Number(summary.getAttribute("data-balance"))) : 0;
    var missing = summary.querySelector(".missing");
    if (missing) { missing.hidden = !lacks; set("missing", money(lacks)); }
    button.disabled = !picked || lacks > 0;
    button.textContent = paying && picked && cost > 0
      ? summary.getAttribute("data-charge").replace("%s", money(cost))
      : summary.getAttribute("data-verb");
  }
}

/* new prices for the durations after the packages changed */
function refreshPlans(form, groups) {
  var summary = form.querySelector("[data-summary]");
  if (!summary || !summary.hasAttribute("data-balance")) { return; }
  var prices = JSON.parse(form.querySelector("[data-prices]").getAttribute("data-prices"));
  var balance = Number(summary.getAttribute("data-balance"));
  var bundles = JSON.parse(form.querySelector("[data-bundles]").getAttribute("data-bundles"));
  // same rule as Billing::total: the cheapest mix of bundles and single prices
  var only = form.querySelector("[data-only]").getAttribute("data-only") === "1";
  var total = function (list, months, strict) {
    var best = function (left, i) {
      if (i === bundles.length) {
        if (strict && only && left.length) { return null; }
        return left.reduce(function (sum, g) {
          var price = (prices[g] || {})[months];
          return sum === null || (price === undefined && strict) ? null : sum + (price || 0);
        }, 0);
      }
      var b = bundles[i], result = best(left, i + 1);
      if (b.price[months] !== undefined && b.groups.every(function (g) { return left.indexOf(g) >= 0; })) {
        var rest = best(left.filter(function (g) { return b.groups.indexOf(g) < 0; }), i + 1);
        if (rest !== null && (result === null || rest + b.price[months] < result)) { result = rest + b.price[months]; }
      }
      return result;
    };
    return best(list.map(Number), 0);
  };
  var radios = Array.from(form.querySelectorAll("input[name=months]"));
  // renewal: packages added to days already paid cost the difference (same rule as the server)
  var box = form.querySelector("[data-current]");
  var current = box ? box.getAttribute("data-current").split(",") : [];
  var days = box ? Number(box.getAttribute("data-days")) : 0;
  var upgrade = function (months) {
    var added = groups.filter(function (g) { return current.indexOf(g) < 0; });
    if (!box || !added.length || !days) { return 0; }
    var gap = Math.max(0, total(groups, months, false) - total(current, months, false));
    return Math.ceil(gap * days * 12 / (months * 365));
  };
  // the package form lists only new packages, so the owned ones are added back
  if (form.hasAttribute("data-add-package") && groups.length) { groups = current.concat(groups); }
  radios.forEach(function (radio) {
    if (radio.hasAttribute("data-upgrade")) {
      // offered only when a package is added: the rate is the shortest duration that sells them all
      var own = radio.getAttribute("data-months");
      var rate = (own ? own.split(",") : radios.map(function (r) { return r.value; })).map(Number).filter(function (m) {
        return m && total(groups, m, true) !== null;
      })[0];
      var extra = groups.some(function (g) { return current.indexOf(g) < 0; });
      var fee = rate && extra ? upgrade(rate) : 0;
      radio.disabled = !rate || !extra;
      radio.parentNode.hidden = radio.disabled;
      if (radio.disabled) { radio.checked = false; }
      radio.setAttribute("data-cost", fee);
      radio.setAttribute("data-fee", 0);
      radio.parentNode.querySelector("i").textContent = money(fee);
      radio.parentNode.querySelector("em").hidden = fee <= balance;
      return;
    }
    if (radio.value === "0") {
      if (!radio.disabled || radio.hasAttribute("data-nogroup")) {
        radio.disabled = !groups.length;
        radio.toggleAttribute("data-nogroup", !groups.length);
        if (radio.disabled) { radio.checked = false; }
      }
      return;
    }
    var cost = groups.length ? total(groups, radio.value, true) : null;
    var sold = cost !== null;
    var fee = sold ? upgrade(Number(radio.value)) : 0;
    cost += fee;
    radio.setAttribute("data-fee", fee);
    radio.setAttribute("data-cost", sold ? cost : "");
    radio.disabled = !sold;
    if (radio.disabled) { radio.checked = false; }
    radio.parentNode.querySelector("i").textContent = sold ? money(cost) : L("not sold", "غير متاح");
    radio.parentNode.querySelector("em").hidden = !(sold && cost > balance);
  });
  if (!radios.some(function (r) { return r.checked; })) {
    var sellable = radios.filter(function (r) { return !r.disabled && !r.hasAttribute("data-upgrade"); });
    var usable = sellable.filter(function (r) { return Number(r.getAttribute("data-cost")) <= balance; })[0] || sellable[0];
    if (!usable && form.hasAttribute("data-add-package")) { usable = radios.filter(function (r) { return !r.disabled; })[0]; }
    if (usable) { usable.checked = true; }
  }
}

document.addEventListener("change", function (event) {
  var form = event.target.closest("form");
  if (event.target.matches("[data-bundle], input[name='groups[]']")) {
    var boxes = Array.from(form.querySelectorAll("input[name='groups[]']"));
    if (event.target.matches("[data-bundle]")) {
      var members = event.target.getAttribute("data-bundle").split(",");
      boxes.forEach(function (b) { if (members.indexOf(b.value) >= 0) { b.checked = event.target.checked; } });
      if (boxes.length) { boxes[0].dispatchEvent(new Event("change", { bubbles: true })); }
      return;
    }
    form.querySelectorAll("[data-bundle]").forEach(function (pack) {
      pack.checked = pack.getAttribute("data-bundle").split(",").every(function (g) {
        return boxes.some(function (b) { return b.value === g && b.checked; }) || (form.querySelector("[data-current]") || form).getAttribute("data-current")?.split(",").indexOf(g) >= 0;
      });
    });
  }
  if (event.target.matches("[data-autosubmit]")) { if (!form.matches(".list-search")) { form.requestSubmit(); } return; }
  if (event.target.matches("input[name='groups[]']")) {
    refreshPlans(form, Array.from(form.querySelectorAll("input[name='groups[]']:checked"), function (box) { return box.value; }));
  }
  if (event.target.matches("input[name='groups[]'], input[name=months]")) { refreshSummary(form); }
});
function L(en, ar) { return document.documentElement.lang === "ar" ? ar : en; }
/* wide screens have room: show the folded sections */
if (window.matchMedia("(min-width: 901px)").matches) {
  document.querySelectorAll("details.fold").forEach(function (d) { d.open = true; });
}
/* language button */
document.addEventListener("click", function (event) {
  var button = event.target.closest("[data-lang]");
  if (!button) { return; }
  document.cookie = "lang=" + button.getAttribute("data-lang") + "; path=/; max-age=31536000; samesite=lax";
  location.reload();
});
/* prices page: every press adds one more empty bundle */
document.addEventListener("click", function (event) {
  var drop = event.target.closest("[data-drop-bundle]");
  if (drop) { drop.closest(".pcard").remove(); return; }
  if (!event.target.closest("[data-add-bundle]")) { return; }
  var list = document.getElementById("bundle-list");
  var next = Number(list.getAttribute("data-next"));
  list.setAttribute("data-next", next + 1);
  list.insertAdjacentHTML("beforeend", document.getElementById("bundle-blank").innerHTML.replace(/__i__/g, next));
  list.lastElementChild.querySelector("input").focus();
});

// "Edit username" needs "Edit password": keep the two permission boxes in step
document.addEventListener('change', (e) => {
  const box = e.target;
  if (box.name !== 'perms[]') return;
  const other = (value) => box.form.querySelector(`input[name="perms[]"][value="${value}"]`);
  if (box.value === 'rename' && box.checked) other('edit').checked = true;
  if (box.value === 'edit' && !box.checked) other('rename').checked = false;
});

/* ticking several clients: the action bar shows while at least one is ticked */
function refreshPicked() {
  var bar = document.getElementById("bulk");
  if (!bar) { return; }
  var boxes = Array.from(document.querySelectorAll(".pick"));
  var count = boxes.filter(function (b) { return b.checked; }).length;
  document.querySelectorAll("[data-pick-all]").forEach(function (all) {
    all.checked = count > 0 && count === boxes.length;
    all.indeterminate = count > 0 && count < boxes.length;
  });
  bar.hidden = !count;
  bar.querySelector("[data-picked]").textContent = count;
  var remove = bar.querySelector("[data-ask]");
  if (remove) { remove.setAttribute("data-confirm", remove.getAttribute("data-ask") + " (" + count + ")"); }
}
document.addEventListener("change", function (event) {
  if (event.target.matches("[data-pick-all]")) {
    document.querySelectorAll(".pick").forEach(function (b) { b.checked = event.target.checked; });
  }
  if (event.target.matches(".pick, [data-pick-all]")) { refreshPicked(); }
});
/* the browser may restore ticks after "back" */
window.addEventListener("pageshow", refreshPicked);

/* while an update installs: ask every few seconds, and reload once the panel answers that it is done */
if (document.querySelector("[data-waiting]")) {
  setInterval(function () {
    fetch(location.href, { cache: "no-store" }).then(function (r) { return r.ok ? r.text() : ""; }).then(function (html) {
      if (html && html.indexOf("data-waiting") < 0) { location.replace("/system"); }
    }).catch(function () {});
  }, 5000);
}

/* install as an app: register the worker and show a button when the browser allows it */
(function () {
  if ("serviceWorker" in navigator) { navigator.serviceWorker.register("/sw.js").catch(function () {}); }
  window.addEventListener("beforeinstallprompt", function (event) {
    event.preventDefault();
    var button = document.createElement("button");
    button.type = "button";
    button.className = "btn install-app";
    button.textContent = document.documentElement.lang === "ar" ? "تثبيت التطبيق" : "Install app";
    button.addEventListener("click", function () { button.remove(); event.prompt(); });
    var old = document.querySelector(".install-app");
    if (old) { old.remove(); }
    document.body.appendChild(button);
  });
})();
