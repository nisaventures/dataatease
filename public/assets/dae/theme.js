/* Applies the saved appearance before first paint to avoid a light/dark flash. */
(function () {
  try {
    var t = window.localStorage.getItem('dae.theme');
    if (t === 'light' || t === 'dark') { document.documentElement.setAttribute('data-theme', t); }
  } catch (e) { /* storage unavailable */ }
})();
