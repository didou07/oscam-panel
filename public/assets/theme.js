/* Applies the saved theme before the page paints, and toggles it. */
(function () {
  var root = document.documentElement;
  try { root.dataset.theme = localStorage.getItem("theme") || "light"; } catch (e) { root.dataset.theme = "light"; }
  document.addEventListener("click", function (event) {
    if (!event.target.closest("[data-theme-toggle]")) { return; }
    root.dataset.theme = root.dataset.theme === "light" ? "dark" : "light";
    try { localStorage.setItem("theme", root.dataset.theme); } catch (e) {}
  });
})();
