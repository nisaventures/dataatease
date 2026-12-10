/* Applies the appearance before first paint (no light/dark flash).
   Signed in: the user's saved choice from the database wins (meta dae-theme)
   and is copied to local storage. Signed out (sign-in pages): the last choice
   on this device, using the same key as dataatease.com. Dark is the default. */
(function () {
  // Printable pages (forms to sign) are always light.
  if (document.documentElement.hasAttribute('data-theme-fixed')) { return; }
  var theme = 'dark';
  var meta = document.querySelector('meta[name="dae-theme"]');
  var server = meta ? meta.getAttribute('content') : '';
  var saved = null;
  try { saved = window.localStorage.getItem('dae-theme'); } catch (e) { /* storage unavailable */ }

  if (server === 'light' || server === 'dark') {
    theme = server;
    try { window.localStorage.setItem('dae-theme', server); } catch (e) { /* storage unavailable */ }
  } else if (saved === 'light' || saved === 'dark') {
    theme = saved;
  }
  document.documentElement.setAttribute('data-theme', theme);
})();
