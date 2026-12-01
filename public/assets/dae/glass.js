/*!
 * Data@Ease "Liquid Glass" interactions. Framework-free and progressive:
 * every page works without JavaScript; this file only adds polish.
 */
(function () {
  'use strict';

  var store = {
    get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* storage unavailable */ } }
  };

  // ------------------------------------------------------------ Theme toggle (dark / light knob, as on dataatease.com)
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', String(theme === 'light'));
      btn.setAttribute('aria-label', theme === 'light' ? 'Switch to dark appearance' : 'Switch to light appearance');
    });
  }
  applyTheme(document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark');

  // Signed-in users: save the choice to their account so it follows them to every device.
  function saveTheme(theme) {
    var endpoint = document.querySelector('meta[name="dae-theme-endpoint"]');
    var token = document.querySelector('meta[name="csrf-token"]');
    if (!endpoint || !window.fetch) { return; }
    fetch(endpoint.getAttribute('content'), {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
      body: JSON.stringify({ theme: theme })
    }).catch(function () { /* offline: the device still remembers it */ });
  }

  // First sign-in after choosing a theme on the sign-in page: keep that choice.
  var serverTheme = document.querySelector('meta[name="dae-theme"]');
  if (serverTheme && serverTheme.getAttribute('content') === '') {
    saveTheme(document.documentElement.getAttribute('data-theme'));
  }

  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) { return; }
    var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    store.set('dae-theme', next);
    applyTheme(next);
    saveTheme(next);
  });

  // ------------------------------------------------------------ Sidebar collapse + mobile drawer
  var app = document.querySelector('.app');
  if (app && store.get('dae.sidebar') === 'collapsed') { app.setAttribute('data-sidebar', 'collapsed'); }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sidebar-toggle]') && app) {
      var collapsed = app.getAttribute('data-sidebar') === 'collapsed';
      app.setAttribute('data-sidebar', collapsed ? 'expanded' : 'collapsed');
      store.set('dae.sidebar', collapsed ? 'expanded' : 'collapsed');
    }
    if (e.target.closest('[data-mobile-nav-toggle]') && app) {
      var open = app.getAttribute('data-mobile-nav') === 'open';
      app.setAttribute('data-mobile-nav', open ? 'closed' : 'open');
    }
    if (e.target.closest('.scrim') && app) { app.setAttribute('data-mobile-nav', 'closed'); }

    var topnavToggle = e.target.closest('[data-topnav-toggle]');
    if (topnavToggle) {
      var nav = topnavToggle.closest('.topnav');
      nav.setAttribute('data-open', nav.getAttribute('data-open') === 'true' ? 'false' : 'true');
    }
  });

  // ------------------------------------------------------------ Dropdown menus
  function closeDropdowns(except) {
    document.querySelectorAll('.dropdown.is-open').forEach(function (d) {
      if (d !== except) {
        d.classList.remove('is-open');
        var t = d.querySelector('[data-dropdown-toggle]');
        if (t) { t.setAttribute('aria-expanded', 'false'); }
      }
    });
  }
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-dropdown-toggle]');
    if (toggle) {
      var dd = toggle.closest('.dropdown');
      var willOpen = !dd.classList.contains('is-open');
      closeDropdowns(dd);
      dd.classList.toggle('is-open', willOpen);
      toggle.setAttribute('aria-expanded', String(willOpen));
      if (willOpen) { var first = dd.querySelector('.menu-item'); if (first) { first.focus(); } }
      return;
    }
    if (!e.target.closest('.menu')) { closeDropdowns(null); }
  });

  // ------------------------------------------------------------ Modals (native <dialog>)
  document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-modal-open]');
    if (opener) {
      var dlg = document.getElementById(opener.getAttribute('data-modal-open'));
      if (dlg && dlg.showModal) { dlg.showModal(); }
    }
    var closer = e.target.closest('[data-modal-close]');
    if (closer) { var d = closer.closest('dialog'); if (d) { d.close(); } }
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('modal')) { e.target.close(); }
  });

  // ------------------------------------------------------------ Tabs
  document.addEventListener('click', function (e) {
    var tab = e.target.closest('[role="tab"]');
    if (!tab) { return; }
    var list = tab.closest('[role="tablist"]');
    list.querySelectorAll('[role="tab"]').forEach(function (t) {
      var selected = t === tab;
      t.setAttribute('aria-selected', String(selected));
      var panel = document.getElementById(t.getAttribute('aria-controls'));
      if (panel) { panel.hidden = !selected; }
    });
  });

  // ------------------------------------------------------------ Segmented controls (visual state)
  document.addEventListener('click', function (e) {
    var seg = e.target.closest('.segmented button');
    if (!seg) { return; }
    seg.parentElement.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b === seg)); });
  });

  // ------------------------------------------------------------ Escape closes overlays
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    closeDropdowns(null);
    if (app) { app.setAttribute('data-mobile-nav', 'closed'); }
  });

  // ------------------------------------------------------------ Toasts
  function toast(message, tone) {
    var host = document.querySelector('.toasts');
    if (!host) {
      host = document.createElement('div');
      host.className = 'toasts';
      host.setAttribute('role', 'status');
      host.setAttribute('aria-live', 'polite');
      document.body.appendChild(host);
    }
    var el = document.createElement('div');
    el.className = 'toast glass tone-' + (tone || 'neutral');
    el.textContent = message;
    host.appendChild(el);
    dismissLater(el);
  }
  function dismissLater(el) {
    window.setTimeout(function () {
      el.classList.add('is-leaving');
      window.setTimeout(function () { el.remove(); }, 260);
    }, 5000);
  }
  document.querySelectorAll('.toast').forEach(dismissLater);
  window.DAE = { toast: toast };

  // ------------------------------------------------------------ Show / hide password
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-password]');
    if (!btn) { return; }
    var input = btn.parentElement.querySelector('input');
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.setAttribute('aria-pressed', String(show));
  });

  // ------------------------------------------------------------ Copy to clipboard
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) { return; }
    var source = document.getElementById(btn.getAttribute('data-copy'));
    if (!source || !navigator.clipboard) { return; }
    navigator.clipboard.writeText(source.innerText.trim()).then(function () { toast('Copied to clipboard', 'success'); });
  });

  // ------------------------------------------------------------ Prevent double submit + confirm
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var message = form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) { e.preventDefault(); return; }
    var btn = form.querySelector('[type="submit"]');
    if (btn && !form.hasAttribute('data-no-loading')) {
      window.setTimeout(function () { btn.classList.add('is-loading'); }, 0);
    }
  });

  // ------------------------------------------------------------ One-time code inputs: digits only, auto-submit
  document.querySelectorAll('[data-otp]').forEach(function (input) {
    input.addEventListener('input', function () {
      input.value = input.value.replace(/\D/g, '').slice(0, 6);
      if (input.value.length === 6 && input.form && input.hasAttribute('data-autosubmit')) {
        input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit();
      }
    });
  });

  // ------------------------------------------------------------ Reveal recovery-code form
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-reveal]');
    if (!btn) { return; }
    var target = document.getElementById(btn.getAttribute('data-reveal'));
    if (target) { target.hidden = false; var f = target.querySelector('input'); if (f) { f.focus(); } btn.hidden = true; }
  });
})();

/* Design-system page helpers (preview only). */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-toast-demo]') && window.DAE) { window.DAE.toast('Report generated and ready to download', 'success'); }
  });
  document.addEventListener('submit', function (e) {
    if (e.target.hasAttribute('data-preview-only') || document.body.hasAttribute('data-preview-mode')) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
})();

/* Part 2: submit a filter form when its select changes. */
(function () {
  'use strict';
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-autosubmit-select]') && e.target.form) { e.target.form.submit(); }
  });
})();

/* Part 2: reopen a dialog after a failed submit (server marks it with data-open-modal). */
(function () {
  'use strict';
  document.querySelectorAll('[data-open-modal]').forEach(function (el) {
    var dlg = document.getElementById(el.getAttribute('data-open-modal'));
    if (dlg && dlg.showModal && !dlg.open) { dlg.showModal(); }
  });
})();
