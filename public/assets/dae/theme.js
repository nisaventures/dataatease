/* Applies the saved appearance before first paint (no light/dark flash).
   Uses the same storage key as dataatease.com, so the choice carries over
   between the website and the platform. Dark is the default. */
(function () {
  var theme = 'dark';
  try {
    var saved = window.localStorage.getItem('dae-theme');
    if (saved === 'light' || saved === 'dark') { theme = saved; }
  } catch (e) { /* storage unavailable */ }
  document.documentElement.setAttribute('data-theme', theme);
})();
