(function () {
  "use strict";
  var root = document.getElementById("card-app");
  if (!root) return;
  var data = JSON.parse(root.getAttribute("data-card") || "{}");
  var select = document.getElementById("card-server");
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
  function cline(server, password) {
    return "C: " + server.host + " " + server.port + " " + data.user + " " + password;
  }
  // card design from OSCam webif (GPL)
  var CARD_SANS = 'system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif';
  var CARD_MONO = 'ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace';

  function cardRR(c, x, y, w, h, r) {
    c.beginPath();
    c.moveTo(x + r, y);
    c.arcTo(x + w, y, x + w, y + h, r);
    c.arcTo(x + w, y + h, x, y + h, r);
    c.arcTo(x, y + h, x, y, r);
    c.arcTo(x, y, x + w, y, r);
    c.closePath();
  }
  function cardFit(c, txt, maxW, size, weight, family, min) {
    var s = size;
    c.font = weight + " " + s + "px " + family;
    while (s > min && c.measureText(txt).width > maxW) {
      s -= 2;
      c.font = weight + " " + s + "px " + family;
    }
    return s;
  }
  function cardExpiry(exp) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(exp || "");
    if (!m) return { kind: "none", date: "Unlimited", badge: "No expiry" };
    var d = new Date(+m[1], +m[2] - 1, +m[3]),
      t0 = new Date();
    t0 = new Date(t0.getFullYear(), t0.getMonth(), t0.getDate());
    var days = Math.round((d - t0) / 86400000);
    var txt = m[3] + "-" + m[2] + "-" + m[1];
    if (days < 0) return { kind: "expired", date: txt, badge: "Expired" };
    if (days === 0) return { kind: "soon", date: txt, badge: "Expires today" };
    return {
      kind: days <= 14 ? "soon" : "ok",
      date: txt,
      badge: days + (days === 1 ? " day left" : " days left"),
    };
  }

  function cardHexA(h, a) {
    var n = parseInt(h.slice(1), 16);
    return "rgba(" + (n >> 16) + "," + ((n >> 8) & 255) + "," + (n & 255) + "," + a + ")";
  }
  function cardSpacing(c, px) {
    if ("letterSpacing" in c) c.letterSpacing = px + "px";
  }

  function cardIcon(c, kind, cx, cy, col) {
    c.save();
    c.translate(cx, cy);
    c.strokeStyle = col;
    c.fillStyle = col;
    c.lineWidth = 2.8;
    c.lineCap = "round";
    c.lineJoin = "round";
    var i, t;
    switch (kind) {
      case "globe":
        c.beginPath();
        c.arc(0, 0, 12, 0, Math.PI * 2);
        c.stroke();
        c.beginPath();
        c.ellipse(0, 0, 5.5, 12, 0, 0, Math.PI * 2);
        c.stroke();
        c.beginPath();
        c.moveTo(-12, 0);
        c.lineTo(12, 0);
        c.stroke();
        break;
      case "port":
        c.beginPath();
        c.moveTo(0, -6);
        c.lineTo(0, 1);
        c.moveTo(0, 1);
        c.lineTo(-8, 7);
        c.moveTo(0, 1);
        c.lineTo(8, 7);
        c.stroke();
        [
          [0, -9],
          [-9, 9],
          [9, 9],
        ].forEach(function (q) {
          c.beginPath();
          c.arc(q[0], q[1], 3.6, 0, Math.PI * 2);
          c.stroke();
        });
        break;
      case "user":
        c.beginPath();
        c.arc(0, -6, 6, 0, Math.PI * 2);
        c.fill();
        c.beginPath();
        c.moveTo(-12, 13);
        c.bezierCurveTo(-12, 1, 12, 1, 12, 13);
        c.closePath();
        c.fill();
        break;
      case "lock":
        cardRR(c, -10, -1, 20, 15, 4);
        c.fill();
        c.beginPath();
        c.arc(0, -2, 6.5, Math.PI, 0);
        c.stroke();
        c.fillStyle = "rgba(0,0,0,.55)";
        c.beginPath();
        c.arc(0, 6, 2.2, 0, Math.PI * 2);
        c.fill();
        break;
      case "key":
        c.beginPath();
        c.arc(-7, 0, 6, 0, Math.PI * 2);
        c.stroke();
        c.beginPath();
        c.moveTo(-1, 0);
        c.lineTo(13, 0);
        c.moveTo(8, 0);
        c.lineTo(8, 6);
        c.moveTo(13, 0);
        c.lineTo(13, 5);
        c.stroke();
        break;
      case "cal":
        cardRR(c, -13, -10, 26, 23, 5);
        c.stroke();
        c.beginPath();
        c.moveTo(-13, -3);
        c.lineTo(13, -3);
        c.moveTo(-6, -14);
        c.lineTo(-6, -8);
        c.moveTo(6, -14);
        c.lineTo(6, -8);
        c.stroke();
        for (i = 0; i < 6; i++) {
          c.beginPath();
          c.arc(-6 + (i % 3) * 6, 3 + Math.floor(i / 3) * 6, 1.5, 0, Math.PI * 2);
          c.fill();
        }
        break;
      case "inf":
        c.lineWidth = 3.4;
        c.beginPath();
        for (t = 0; t <= Math.PI * 2 + 0.05; t += 0.08) {
          var dn = 1 + Math.sin(t) * Math.sin(t),
            x = (15 * Math.cos(t)) / dn,
            y = (15 * Math.sin(t) * Math.cos(t)) / dn;
          if (t === 0) c.moveTo(x, y);
          else c.lineTo(x, y);
        }
        c.closePath();
        c.stroke();
        break;
      case "dish":
        c.scale(1.12, 1.12);
        c.lineWidth = 2.6;
        c.beginPath();
        c.moveTo(-17, 24);
        c.lineTo(1, 24);
        c.moveTo(-8, 24);
        c.lineTo(-8, 11);
        c.stroke();
        c.save();
        c.rotate(0.75);
        c.beginPath();
        c.moveTo(-22, 0);
        c.quadraticCurveTo(0, 30, 22, 0);
        c.closePath();
        c.globalAlpha = 0.9;
        c.fill();
        c.globalAlpha = 1;
        c.beginPath();
        c.moveTo(0, 8);
        c.lineTo(0, -16);
        c.stroke();
        c.beginPath();
        c.arc(0, -18, 3.4, 0, Math.PI * 2);
        c.fill();
        c.restore();
        for (i = 1; i <= 2; i++) {
          c.beginPath();
          c.arc(12.5, -13.5, 3 + i * 7, -1.25, -0.3);
          c.stroke();
        }
        break;
    }
    c.restore();
  }
  function cardRing(c, kind, cx, cy, r, col) {
    c.beginPath();
    c.arc(cx, cy, r, 0, Math.PI * 2);
    c.fillStyle = cardHexA(col, 0.14);
    c.fill();
    c.lineWidth = 2.5;
    c.strokeStyle = cardHexA(col, 0.9);
    c.stroke();
    cardIcon(c, kind, cx, cy, col);
  }

  function cardTypeTag(c, d, acc, rightX, cy) {
    var h = 64,
      sk = 0.3,
      off = 8,
      g;
    c.font = "800 32px " + CARD_SANS;
    var tw = c.measureText(d.typeLabel).width,
      w = tw + 76,
      x = rightX - w - off - (sk * h) / 2;
    c.save();
    c.translate(off, cy + off);
    c.transform(1, 0, -sk, 1, 0, 0);
    cardRR(c, x, -h / 2, w, h, 14);
    c.restore();
    c.lineWidth = 2.5;
    c.strokeStyle = cardHexA(acc[0], 0.75);
    c.stroke();
    c.save();
    c.translate(0, cy);
    c.transform(1, 0, -sk, 1, 0, 0);
    c.shadowColor = cardHexA(acc[0], 0.55);
    c.shadowBlur = 28;
    cardRR(c, x, -h / 2, w, h, 14);
    g = c.createLinearGradient(x, 0, x + w, 0);
    g.addColorStop(0, acc[0]);
    g.addColorStop(1, acc[1]);
    c.fillStyle = g;
    c.fill();
    c.shadowBlur = 0;
    c.save();
    cardRR(c, x, -h / 2, w, h, 14);
    c.clip();
    g = c.createLinearGradient(0, -h / 2, 0, h / 2);
    g.addColorStop(0, "rgba(255,255,255,.38)");
    g.addColorStop(0.5, "rgba(255,255,255,.05)");
    g.addColorStop(1, "rgba(0,0,0,.2)");
    c.fillStyle = g;
    c.fillRect(x, -h / 2, w, h);
    c.fillStyle = "rgba(255,255,255,.22)";
    c.fillRect(x + 14, -h / 2, 8, h);
    c.fillRect(x + 28, -h / 2, 3, h);
    c.restore();
    cardRR(c, x, -h / 2, w, h, 14);
    c.lineWidth = 2;
    c.strokeStyle = "rgba(255,255,255,.7)";
    c.stroke();
    c.restore();
    c.textAlign = "center";
    c.textBaseline = "middle";
    c.save();
    c.shadowColor = "rgba(0,0,0,.35)";
    c.shadowBlur = 6;
    c.shadowOffsetY = 2;
    c.font = "800 32px " + CARD_SANS;
    c.fillStyle = "#fff";
    c.fillText(d.typeLabel, x + w / 2 + 12, cy + 1);
    c.restore();
    c.textBaseline = "alphabetic";
  }

  function cardChip(c, x, y) {
    var g = c.createLinearGradient(x, y, x + 78, y + 58);
    cardRR(c, x, y, 78, 58, 11);
    g.addColorStop(0, "#f7dc8c");
    g.addColorStop(0.5, "#d9a93d");
    g.addColorStop(1, "#b9821f");
    c.fillStyle = g;
    c.fill();
    c.strokeStyle = "rgba(70,40,0,.45)";
    c.lineWidth = 2;
    c.beginPath();
    c.moveTo(x, y + 19);
    c.lineTo(x + 78, y + 19);
    c.moveTo(x, y + 39);
    c.lineTo(x + 78, y + 39);
    c.moveTo(x + 39, y);
    c.lineTo(x + 39, y + 19);
    c.moveTo(x + 39, y + 39);
    c.lineTo(x + 39, y + 58);
    c.stroke();
    cardRR(c, x + 22, y + 19, 34, 20, 6);
    c.stroke();
  }

  function drawCard(d) {
    var W = 900,
      X = 20,
      Y = 20,
      CW = W - 40,
      BH = 104,
      GAP = 14;
    var rows = d.key ? 3 : 2;
    var chipY = Y + 142,
      fx = X + 28,
      fw = CW - 56,
      r1y = Y + 236;
    var footY = r1y + rows * BH + (rows - 1) * GAP + 22,
      footH = 116;
    var CH = footY + footH + 28 - Y,
      H = Y + CH + 20;
    var acc = {
      cccam: ["#38bdf8", "#4f6df5"],
      newcamd: ["#c084fc", "#f472b6"],
      cs378x: ["#fb923c", "#fbbf24"],
    }[d.type] || ["#38bdf8", "#4f6df5"];
    var cv = document.createElement("canvas");
    cv.width = W;
    cv.height = H;
    cv.getContext("2d").direction = "ltr"; // card text is Latin
    var c = cv.getContext("2d"),
      g,
      i,
      k;
    c.fillStyle = "#07080c";
    c.fillRect(0, 0, W, H);

    cardRR(c, X, Y, CW, CH, 40);
    g = c.createLinearGradient(X, Y, X + CW, Y + CH);
    g.addColorStop(0, "#1c1f2b");
    g.addColorStop(1, "#0c0d13");
    c.fillStyle = g;
    c.fill();
    c.save();
    cardRR(c, X, Y, CW, CH, 40);
    c.clip();
    function glow(px, py, r, col, a) {
      var rg = c.createRadialGradient(px, py, 0, px, py, r);
      rg.addColorStop(0, cardHexA(col, a));
      rg.addColorStop(1, cardHexA(col, 0));
      c.fillStyle = rg;
      c.fillRect(X, Y, CW, CH);
    }
    glow(X + 60, Y + 30, 420, "#fbbf24", 0.13);
    glow(X + CW - 40, Y + 40, 460, acc[0], 0.26);
    glow(X + CW, Y + CH * 0.62, 480, "#a78bfa", 0.2);
    glow(X, Y + CH, 460, "#2dd4bf", 0.16);
    c.lineWidth = 1.5;
    for (k = 0; k < 8; k++) {
      c.beginPath();
      for (i = 0; i <= CW; i += 6) {
        var yy = Y + 170 + k * 16 + Math.sin(i / 90 + k * 0.5) * 12;
        if (i === 0) c.moveTo(X + i, yy);
        else c.lineTo(X + i, yy);
      }
      c.strokeStyle = "rgba(255,255,255," + (k % 2 ? 0.018 : 0.03) + ")";
      c.stroke();
    }
    g = c.createLinearGradient(X, 0, X + CW, 0);
    g.addColorStop(0, "#38bdf8");
    g.addColorStop(0.34, "#a78bfa");
    g.addColorStop(0.67, "#f472b6");
    g.addColorStop(1, "#fbbf24");
    c.fillStyle = g;
    c.fillRect(X, Y, CW, 7);
    c.restore();
    cardRR(c, X, Y, CW, CH, 40);
    c.lineWidth = 2;
    c.strokeStyle = "rgba(255,255,255,.14)";
    c.stroke();

    cardIcon(c, "dish", X + 72, Y + 70, "#e8f1ff");
    c.textAlign = "left";
    c.textBaseline = "alphabetic";
    cardFit(c, d.name, CW - 480, 48, "800", CARD_SANS, 24);
    c.fillStyle = "#f7f9ff";
    c.fillText(d.name, X + 120, Y + 76);
    cardSpacing(c, 4);
    c.font = "700 15px " + CARD_SANS;
    c.fillStyle = "#8d97ad";
    c.fillText("SUBSCRIPTION CARD", X + 122, Y + 106);
    cardSpacing(c, 0);
    cardTypeTag(c, d, acc, X + CW - 40, Y + 68);

    cardChip(c, X + 40, chipY);
    var lx = X + 150,
      lw = X + CW - 40 - lx,
      lh = 58;
    var pre = d.prefix != null ? d.prefix : d.type === "cccam" ? "C:" : d.type === "newcamd" ? "N:" : "";
    var base = d.host + " " + d.port + " " + d.user + " " + d.pass;
    var line =
      base + (d.key ? " " + String(d.key).replace(/\s+/g, "") : "");
    cardRR(c, lx, chipY, lw, lh, 18);
    c.fillStyle = "rgba(255,255,255,.05)";
    c.fill();
    c.lineWidth = 2;
    c.strokeStyle = cardHexA(acc[0], 0.5);
    c.stroke();
    var avail = lw - 36 - (pre ? 44 : 0),
      sz = cardFit(c, line, avail, 24, "700", CARD_MONO, 15);
    if (c.measureText(line).width > avail) {
      line = base;
      cardFit(c, line, avail, 24, "700", CARD_MONO, 15);
    }
    c.textBaseline = "middle";
    c.textAlign = "left";
    var tx0 = lx + 18;
    if (pre) {
      c.fillStyle = acc[0];
      c.fillText(pre, tx0, chipY + lh / 2 + 1);
      tx0 += 44;
    }
    c.fillStyle = "#dfe6f5";
    c.fillText(line, tx0, chipY + lh / 2 + 1);
    c.textBaseline = "alphabetic";

    function box(label, val, icon, col, bx, by, bw, size) {
      cardRR(c, bx, by, bw, BH, 26);
      c.fillStyle = "rgba(255,255,255,.04)";
      c.fill();
      c.lineWidth = 2;
      c.strokeStyle = cardHexA(col, 0.55);
      c.stroke();
      cardRing(c, icon, bx + 52, by + BH / 2, 29, col);
      var tx = bx + 100;
      cardSpacing(c, 3);
      c.font = "700 16px " + CARD_SANS;
      c.fillStyle = col;
      c.textAlign = "left";
      c.fillText(label, tx, by + 38);
      cardSpacing(c, 0);
      var room = bx + bw - 24 - tx,
        lines = [String(val)];
      cardFit(c, val, room, size || 40, "700", CARD_MONO, 26);
      if (c.measureText(val).width > room) {
        var cut = Math.ceil(lines[0].length / 2),
          dots = [],
          i;
        for (i = 1; i < lines[0].length; i++) if (".-_".indexOf(lines[0][i - 1]) >= 0) dots.push(i);
        dots.sort(function (a, b) {
          return Math.abs(a - cut) - Math.abs(b - cut);
        });
        if (dots.length) cut = dots[0];
        lines = [lines[0].slice(0, cut), lines[0].slice(cut)];
        var longest = lines[0].length > lines[1].length ? lines[0] : lines[1];
        cardFit(c, longest, room, 26, "700", CARD_MONO, 14);
      }
      c.fillStyle = "#f7f9ff";
      if (lines.length === 1) c.fillText(val, tx, by + 83);
      else {
        c.fillText(lines[0], tx, by + 66);
        c.fillText(lines[1], tx, by + 91);
      }
    }
    var wl = Math.round((fw - 14) * 0.6),
      wr = fw - 14 - wl,
      xr = fx + wl + 14;
    box("HOST", d.host, "globe", "#2dd4bf", fx, r1y, wl);
    box("PORT", d.port, "port", "#a78bfa", xr, r1y, wr);
    box("USER", d.user, "user", "#fbbf24", fx, r1y + BH + GAP, wl);
    box("PASSWORD", d.pass, "lock", "#fb7185", xr, r1y + BH + GAP, wr);
    if (d.key) box("DES KEY", d.key, "key", "#fb923c", fx, r1y + (BH + GAP) * 2, fw, 36);

    var pal = {
      ok: ["#0f9d58", "#34d399"],
      soon: ["#c2570c", "#fbbf24"],
      expired: ["#991b1b", "#f43f5e"],
      none: ["#6d28d9", "#d946ef"],
    }[d.exp.kind];
    cardRR(c, fx, footY, fw, footH, 32);
    g = c.createLinearGradient(fx, footY, fx + fw, footY + footH);
    g.addColorStop(0, pal[0]);
    g.addColorStop(1, pal[1]);
    c.save();
    c.shadowColor = cardHexA(pal[1], 0.45);
    c.shadowBlur = 24;
    c.fillStyle = g;
    c.fill();
    c.restore();
    c.save();
    cardRR(c, fx, footY, fw, footH, 32);
    c.clip();
    g = c.createLinearGradient(0, footY, 0, footY + footH * 0.5);
    g.addColorStop(0, "rgba(255,255,255,.28)");
    g.addColorStop(1, "rgba(255,255,255,0)");
    c.fillStyle = g;
    c.fillRect(fx, footY, fw, footH * 0.5);
    c.fillStyle = "rgba(255,255,255,.14)";
    for (i = 0; i < 2; i++) {
      var sx = fx + fw - 120 + i * 34;
      c.beginPath();
      c.moveTo(sx + 40, footY);
      c.lineTo(sx + 72, footY);
      c.lineTo(sx + 32, footY + footH);
      c.lineTo(sx, footY + footH);
      c.closePath();
      c.fill();
    }
    c.restore();
    cardRR(c, fx, footY, fw, footH, 32);
    c.lineWidth = 2;
    c.strokeStyle = "rgba(255,255,255,.4)";
    c.stroke();
    var icx = fx + 66,
      icy = footY + footH / 2;
    c.beginPath();
    c.arc(icx, icy, 38, 0, Math.PI * 2);
    c.fillStyle = "rgba(255,255,255,.2)";
    c.fill();
    c.lineWidth = 2.5;
    c.strokeStyle = "rgba(255,255,255,.85)";
    c.stroke();
    cardIcon(c, d.exp.kind === "none" ? "inf" : "cal", icx, icy, "#fff");
    c.fillStyle = "rgba(255,255,255,.45)";
    c.fillRect(fx + 128, footY + 24, 3, footH - 48);
    c.textAlign = "left";
    cardSpacing(c, 5);
    c.font = "700 18px " + CARD_SANS;
    c.fillStyle = "rgba(255,255,255,.92)";
    c.fillText(
      d.exp.kind === "expired" ? "EXPIRED ON" : d.exp.kind === "none" ? "VALIDITY" : "VALID UNTIL",
      fx + 152,
      footY + 34,
    );
    cardSpacing(c, 0);
    var fam = d.exp.kind === "none" ? CARD_SANS : CARD_MONO;
    cardFit(c, d.exp.date, fw - 152 - 150, 54, "800", fam, 30);
    c.fillStyle = "#fff";
    c.fillText(d.exp.date, fx + 152, footY + 92);
    return cv;
  }

  function draw(server) {
    return drawCard({
      name: server.name || "CCcam", type: "cccam", typeLabel: "CCcam", prefix: null, key: "",
      host: server.host, port: String(server.port), user: data.user,
      pass: data.password === null ? "Hidden" : data.password,
      exp: cardExpiry(data.expire_date || "")
    });
  }
  function render() {
    var server = data.servers[select ? select.selectedIndex : 0];
    if (!server) return;
    var password = data.password === null ? "Hidden" : data.password;
    var lines = [cline(server, password), "", "Server: " + server.name, "Host: " + server.host, "Port: " + server.port,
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
      } catch (e) {}
      download.href = oldUrl;
      download.download = name;
    }, "image/png");
  }
  if (select) select.addEventListener("change", render);
  document.getElementById("card-copy").addEventListener("click", function () {
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text.textContent);
  });
  render();
})();
