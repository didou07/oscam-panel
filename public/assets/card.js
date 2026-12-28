(function () {
  "use strict";
  var root = document.getElementById("card-app");
  if (!root) return;
  var data = JSON.parse(root.getAttribute("data-card") || "{}");
  var holder = document.getElementById("card-canvas");
  var download = document.getElementById("card-download");
  var text = document.getElementById("card-text");
  var oldUrl = "";
  var share = document.getElementById("card-share");
  var file = null;
  share.addEventListener("click", function () {
    navigator.share({ files: [file] }).catch(function () {});
  });

  function expiryLabel(value) {
    if (!value) return "Unlimited";
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    return m ? m[3] + "/" + m[2] + "/" + m[1] : "Unlimited";
  }
  var SANS = 'system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif';
  var MONO = 'ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace';

  function draw(server) {
    var cv = document.createElement("canvas");
    cv.width = 900;
    cv.height = 600;
    var c = cv.getContext("2d");
    c.direction = "ltr"; // card text is Latin

    function write(txt, x, y, weight, size, family, color, room, align) {
      c.font = weight + " " + size + "px " + family;
      while (size > 18 && c.measureText(txt).width > room) c.font = weight + " " + --size + "px " + family;
      c.textAlign = align || "left";
      c.fillStyle = color;
      c.fillText(txt, x, y, room);
    }
    function arc(x, y, r, from, to) {
      c.beginPath();
      c.arc(x, y, r, from, to);
      c.stroke();
    }

    var background = c.createLinearGradient(0, 0, 900, 600);
    background.addColorStop(0, "#0f766e");
    background.addColorStop(1, "#1e3a8a");
    c.fillStyle = background;
    c.fillRect(0, 0, 900, 600);
    c.strokeStyle = "rgba(255,255,255,.08)";
    c.lineWidth = 40;
    [150, 250, 350].forEach(function (r) { arc(900, 0, r, 0, Math.PI * 2); });
    c.strokeStyle = "rgba(255,255,255,.35)";
    c.lineWidth = 3;
    c.strokeRect(20, 20, 860, 560);

    var title = server.name && server.name !== "CCcam" ? server.name : "";
    var pass = data.password === null ? "Hidden" : data.password;
    var until = /^(\d{4})-(\d{2})-(\d{2})$/.exec(data.expire_date || "");
    var expired = until && new Date(+until[1], until[2] - 1, +until[3]) < new Date().setHours(0, 0, 0, 0);
    [["CCcam", title], ["Host", server.host], ["Port", String(server.port)], ["Username", data.user], ["Password", pass],
      [expired ? "Expired on" : "Valid until", expiryLabel(data.expire_date || "")]].forEach(function (row, i) {
      var y = 48 + i * 84;
      write(row[0], 56, y + 52, "400", 28, SANS, "#bfe3ea", 220);
      write(row[1], 844, y + 54, "700", 42, MONO, "#ffffff", 540, "right");
      if (i < 5) {
        c.fillStyle = "rgba(255,255,255,.18)";
        c.fillRect(56, y + 80, 788, 2);
      }
    });
    return cv;
  }

  function render() {
    var server = data.server;
    if (!server) return;
    var password = data.password === null ? "Hidden" : data.password;
    var lines = ["Server: CCcam", "Host: " + server.host, "Port: " + server.port,
      "Username: " + data.user, "Password: " + password, "Valid until: " + expiryLabel(data.expire_date || "")];
    text.textContent = lines.join("\n");
    var canvas = draw(server);
    canvas.className = "card-canvas";
    holder.replaceChildren(canvas);
    canvas.toBlob(function (blob) {
      if (!blob) return;
      if (oldUrl) URL.revokeObjectURL(oldUrl);
      oldUrl = URL.createObjectURL(blob);
      var name = (data.user || "client").replace(/[^\w.-]+/g, "_") + "-subscription.png";
      try {
        file = new File([blob], name, { type: "image/png" });
        share.hidden = !(navigator.canShare && navigator.canShare({ files: [file] }));
        download.classList.toggle("primary", share.hidden);
      } catch (e) {}
      download.href = oldUrl;
      download.download = name;
    }, "image/png");
  }
  var copy = document.getElementById("card-copy");
  var label = copy.querySelector("span");
  var original = label.textContent;
  function copied() {
    label.textContent = copy.getAttribute("data-done");
    setTimeout(function () { label.textContent = original; }, 3000);
  }
  function oldCopy() {
    var range = document.createRange();
    range.selectNodeContents(text);
    var selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
    if (document.execCommand("copy")) {
      selection.removeAllRanges();
      copied();
    }
  }
  copy.addEventListener("click", function () {
    if (navigator.clipboard) navigator.clipboard.writeText(text.textContent).then(copied, oldCopy);
    else oldCopy();
  });
  render();
})();
