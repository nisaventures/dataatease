/*!
 * Data At Ease "Liquid Glass" interactions. Framework-free and progressive:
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

  // ------------------------------------------------------------ Collapsible sidebar sections (Operations Console)
  // Each section heading shows or hides its items; the choice is remembered. The section of the
  // page you are on always stays open, and a hidden section with an unread count shows a red dot.
  (function () {
    var heads = document.querySelectorAll('[data-nav-section]');
    if (!heads.length) { return; }
    var key = 'dae.nav.collapsed';
    var saved = [];
    try { saved = JSON.parse(store.get(key) || '[]') || []; } catch (err) { saved = []; }
    function groupOf(head) { return document.getElementById(head.getAttribute('aria-controls')); }
    function markAlert(head) {
      var group = groupOf(head);
      var alert = group && Array.prototype.some.call(group.querySelectorAll('.nav-count-alert'), function (b) { return !b.hidden && b.textContent.trim() !== ''; });
      head.classList.toggle('has-alert', head.classList.contains('is-collapsed') && !!alert);
    }
    function set(head, collapsed) {
      head.classList.toggle('is-collapsed', collapsed);
      head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      markAlert(head);
    }
    heads.forEach(function (head) {
      var group = groupOf(head);
      var current = group && group.querySelector('[aria-current="page"]');
      set(head, saved.indexOf(head.getAttribute('data-nav-section')) !== -1 && !current);
      head.addEventListener('click', function () {
        var collapse = !head.classList.contains('is-collapsed');
        set(head, collapse);
        var name = head.getAttribute('data-nav-section');
        saved = saved.filter(function (n) { return n !== name; });
        if (collapse) { saved.push(name); }
        store.set(key, JSON.stringify(saved));
      });
      // Keep the red dot in step with live counts (Team Chat unread).
      if (group && window.MutationObserver) {
        new MutationObserver(function () { markAlert(head); }).observe(group, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
      }
    });
  })();

  // ------------------------------------------------------------ Dropdown menus
  // A menu inside a scrolling table is moved to the page body while open, so the table
  // never clips it and a closed menu never makes a short table scroll.
  var floating = null;
  var floatOpenedAt = 0;
  function restoreFloating() {
    if (!floating) { return; }
    var f = floating;
    floating = null;
    f.menu.classList.remove('is-floating');
    f.menu.style.top = '';
    f.menu.style.left = '';
    f.home.insertBefore(f.menu, f.next);
  }
  function floatMenu(dd, toggle, menu) {
    floating = { menu: menu, home: menu.parentNode, next: menu.nextSibling };
    document.body.appendChild(menu);
    menu.classList.add('is-floating');
    var r = toggle.getBoundingClientRect();
    var left = Math.max(16, Math.min(r.right - menu.offsetWidth, document.documentElement.clientWidth - menu.offsetWidth - 16));
    menu.style.top = Math.round(r.bottom + 8 + window.scrollY) + 'px';
    menu.style.left = Math.round(left + window.scrollX) + 'px';
    floatOpenedAt = Date.now();
  }
  function closeDropdowns(except) {
    if (!except || !floating || floating.home.closest('.dropdown') !== except) { restoreFloating(); }
    document.querySelectorAll('.dropdown.is-open').forEach(function (d) {
      if (d !== except) {
        d.classList.remove('is-open');
        var t = d.querySelector('[data-dropdown-toggle]');
        if (t) { t.setAttribute('aria-expanded', 'false'); }
      }
    });
  }
  window.daeCloseMenus = function () { closeDropdowns(null); };
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-dropdown-toggle]');
    if (toggle) {
      var dd = toggle.closest('.dropdown');
      var willOpen = !dd.classList.contains('is-open');
      closeDropdowns(willOpen ? null : dd);
      if (!willOpen) { restoreFloating(); }
      dd.classList.toggle('is-open', willOpen);
      toggle.setAttribute('aria-expanded', String(willOpen));
      var menu = dd.querySelector(':scope > .menu');
      if (willOpen && menu && dd.closest('.table-scroll')) { floatMenu(dd, toggle, menu); }
      if (willOpen && menu) { var first = menu.querySelector('[data-menu-filter]') || menu.querySelector('.menu-item, [role=menuitem]'); if (first) { first.focus({ preventScroll: true }); } }
      return;
    }
    // Outside a menu, or on a link inside one (e.g. it opened a new tab): close the menus.
    if (!e.target.closest('.menu') || e.target.closest('.menu a[href]')) { closeDropdowns(null); }
  });
  // A floating menu would drift from its button when the table or window moves: close it instead.
  ['scroll', 'resize'].forEach(function (ev) {
    window.addEventListener(ev, function (e) {
      if (!floating || (e.target && e.target.closest && e.target.closest('.menu'))) { return; }
      if (Date.now() - floatOpenedAt < 300) { return; }
      closeDropdowns(null);
    }, true);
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

  // ------------------------------------------------------------ Edit an internal note (case Notes tab)
  document.addEventListener('click', function (e) {
    var edit = e.target.closest('[data-note-edit]');
    var cancel = e.target.closest('[data-note-edit-cancel]');
    var item = (edit || cancel) ? (edit || cancel).closest('li') : null;
    if (!item) { return; }
    var form = item.querySelector('form.note-edit');
    var body = item.querySelector('.message-body');
    var btn = item.querySelector('[data-note-edit]');
    if (!form) { return; }
    var open = !!edit;
    form.hidden = !open;
    if (body) { body.hidden = open; }
    if (btn) { btn.hidden = open; }
    var area = form.querySelector('textarea');
    if (open && area) { area.focus(); area.setSelectionRange(area.value.length, area.value.length); }
    if (!open && area && body) { area.value = body.textContent; var err = form.querySelector('.field-error'); if (err) { err.remove(); } }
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

/* Part 3: applicant form behaviour. Everything still works without JavaScript. */
(function () {
  'use strict';

  // ---- Show a field only when another answer allows it (data-show-when="field|op|value").
  function fieldValue(form, name) {
    var inputs = form.querySelectorAll('[name="' + name + '"]');
    var value = '';
    inputs.forEach(function (el) {
      if (el.type === 'checkbox') { if (el.checked) { value = el.value; } else if (value === '') { value = '0'; } }
      else if (el.type === 'radio') { if (el.checked) { value = el.value; } }
      else if (el.type !== 'hidden' || inputs.length === 1) { value = el.value; }
    });
    return value;
  }
  function applyConditions(form) {
    form.querySelectorAll('[data-show-when]').forEach(function (wrap) {
      var parts = wrap.getAttribute('data-show-when').split('|');
      var actual = fieldValue(form, parts[0]);
      var show = parts[1] === '!=' ? actual !== parts[2] : actual === parts[2];
      wrap.hidden = !show;
      wrap.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
    });
  }
  document.querySelectorAll('form').forEach(function (form) {
    if (!form.querySelector('[data-show-when]')) { return; }
    applyConditions(form);
    form.addEventListener('change', function () { applyConditions(form); });
  });

  // ---- Helpers for an address group (line1, city, state, postal_code, country_code).
  function part(group, name) { return group ? group.querySelector('[data-address-part="' + name + '"]') : null; }
  function setPart(group, name, value, onlyIfEmpty) {
    var el = part(group, name);
    if (!el || value == null || value === '') { return; }
    if (onlyIfEmpty && el.value && el.getAttribute('data-auto') !== '1') { return; }
    el.value = value;
    el.setAttribute('data-auto', '1');
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function getJson(url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; });
  }

  // ---- ZIP / postal code → city and state.
  document.querySelectorAll('[data-postal-lookup]').forEach(function (input) {
    var group = input.closest('[data-address-group]');
    var last = '';
    function lookup() {
      var code = input.value.trim();
      var country = part(group, 'country_code');
      var cc = country ? country.value : 'US';
      if (code.length < 3 || code + cc === last) { return; }
      if (cc === 'US' && code.replace(/\D/g, '').length < 5) { return; }
      last = code + cc;
      getJson(input.getAttribute('data-postal-lookup') + '?code=' + encodeURIComponent(code) + '&country=' + cc).then(function (res) {
        if (!res || !res.found) { return; }
        setPart(group, 'city', res.city, true);
        setPart(group, 'state', res.state, true);
      });
    }
    input.addEventListener('input', function () { if (input.value.replace(/\D/g, '').length === 5) { lookup(); } });
    input.addEventListener('change', lookup);
  });

  // ---- Accessible combobox: suggestions from a lookup URL, chosen with mouse or keyboard.
  // opts: url(q) → request URL, choose(result), note (last line of the list), minLength.
  function combobox(input, opts) {
    var list = document.getElementById(input.getAttribute('aria-controls'));
    var results = [];
    var active = -1;
    var timer = null;
    var disabled = false;

    function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; }
    function highlight(i) {
      active = i;
      list.querySelectorAll('[role="option"]').forEach(function (li, n) { li.setAttribute('aria-selected', String(n === i)); });
      var el = list.querySelector('[aria-selected="true"]');
      input.setAttribute('aria-activedescendant', el ? el.id : '');
    }
    function choose(i) {
      if (!results[i]) { return; }
      opts.choose(results[i]);
      close();
    }
    function render() {
      list.innerHTML = '';
      results.forEach(function (r, i) {
        var li = document.createElement('li');
        li.id = input.id + '-opt-' + i;
        li.setAttribute('role', 'option');
        li.textContent = r.label;
        if (r.kind) {
          var kind = document.createElement('span');
          kind.className = 'ac-kind';
          kind.textContent = r.kind;
          li.appendChild(kind);
        }
        li.addEventListener('mousedown', function (e) { e.preventDefault(); choose(i); });
        list.appendChild(li);
      });
      if (results.length) {
        var note = document.createElement('li');
        note.className = 'ac-note';
        note.textContent = opts.note;
        list.appendChild(note);
      }
      list.hidden = results.length === 0;
      input.setAttribute('aria-expanded', String(results.length > 0));
      active = -1;
    }
    input.addEventListener('input', function () {
      if (disabled) { return; }
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < opts.minLength) { close(); return; }
      timer = setTimeout(function () {
        getJson(opts.url(q)).then(function (res) {
          if (!res) { return; }
          if (res.enabled === false) { disabled = true; return; }
          if (input.value.trim() !== q) { return; } // a newer search is on its way
          results = res.results || [];
          render();
        });
      }, 250);
    });
    input.addEventListener('keydown', function (e) {
      if (list.hidden) { return; }
      if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(active + 1, results.length - 1)); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(active - 1, 0)); }
      else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(active); }
      else if (e.key === 'Escape') { close(); }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });
  }

  // ---- Address autocomplete (the server proxies Geoapify).
  document.querySelectorAll('[data-address-search]').forEach(function (input) {
    var group = input.closest('[data-address-group]');
    combobox(input, {
      minLength: 4,
      note: 'Not listed? Keep typing or enter the address manually.',
      url: function (q) {
        var country = part(group, 'country_code');
        return input.getAttribute('data-address-search') + '?q=' + encodeURIComponent(q) + (country && country.value ? '&country=' + country.value : '');
      },
      choose: function (r) {
        setPart(group, 'country_code', r.country_code, false);
        input.value = r.line1 || input.value;
        setPart(group, 'city', r.city, false);
        setPart(group, 'state', (r.country_code === 'US' ? r.state_code : r.state) || r.state, false);
        setPart(group, 'postal_code', r.postal_code, false);
        var next = part(group, 'line2');
        if (next) { next.focus(); }
      }
    });
  });

  // ---- School, college or university names (built-in list on the server).
  document.querySelectorAll('[data-school-search]').forEach(function (input) {
    var group = input.closest('[data-address-group]');
    combobox(input, {
      minLength: 3,
      note: 'Not listed? Enter the full name of your school.',
      url: function (q) {
        var country = part(group, 'country_code');
        return input.getAttribute('data-school-search') + '?q=' + encodeURIComponent(q) + (country && country.value ? '&country=' + country.value : '');
      },
      choose: function (r) {
        input.value = r.name;
        setPart(group, 'country_code', r.country_code, false);
        ['city', 'state'].forEach(function (name) {
          var el = part(group, name);
          if (r[name]) { setPart(group, name, r[name], false); }
          else if (el && el.getAttribute('data-auto') === '1') { el.value = ''; } // left over from an earlier choice
        });
        var next = group ? group.querySelector('[name="degree"]') : null;
        if (next) { next.focus(); }
      }
    });
  });
})();

/* New order: find searches by name, count what is selected. */
(function () {
  'use strict';
  document.querySelectorAll('[data-picker]').forEach(function (picker) {
    var filter = picker.querySelector('[data-picker-filter]');
    var count = picker.querySelector('[data-picker-count]');
    var empty = picker.querySelector('[data-picker-empty]');
    var groups = picker.querySelectorAll('[data-picker-group]');
    var wasOpen = Array.prototype.map.call(groups, function (g) { return g.open; });

    function updateCounts() {
      var total = 0;
      groups.forEach(function (g) {
        var n = g.querySelectorAll('input[type=checkbox]:checked').length;
        total += n;
        g.querySelector('[data-group-selected]').textContent = n ? n + ' selected ·' : '';
      });
      count.textContent = total + (total === 1 ? ' search selected' : ' searches selected');
    }
    function applyFilter() {
      var terms = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      var anyVisible = false;
      groups.forEach(function (g, i) {
        var visible = 0;
        g.querySelectorAll('[data-option]').forEach(function (opt) {
          var text = opt.getAttribute('data-option');
          var match = terms.every(function (t) { return text.indexOf(t) !== -1; });
          opt.hidden = !match;
          if (match) { visible++; }
        });
        g.hidden = visible === 0;
        g.open = terms.length ? visible > 0 : wasOpen[i];
        if (visible) { anyVisible = true; }
      });
      empty.hidden = anyVisible;
    }
    filter.addEventListener('input', applyFilter);
    filter.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
    picker.addEventListener('change', updateCounts);
    picker.querySelector('[data-picker-clear]').addEventListener('click', function () {
      picker.querySelectorAll('input[type=checkbox]:checked').forEach(function (c) { c.checked = false; });
      filter.value = ''; applyFilter(); updateCounts(); filter.focus();
    });
    groups.forEach(function (g, i) { g.addEventListener('toggle', function () { if (!filter.value.trim()) { wasOpen[i] = g.open; } }); });
    updateCounts();
  });
})();

/* Date fields in the system format (System settings): separators are added while typing,
   and the calendar button opens the browser's own picker and writes the date back. */
(function () {
  'use strict';
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fromIso(iso, format) {
    var p = iso.split('-');               // [Y, m, d?]
    var map = { Y: p[0], m: p[1], d: p[2] };
    var sep = format.indexOf('/') !== -1 ? '/' : '-';
    return format.split(sep).map(function (t) { return map[t]; }).join(sep);
  }
  function toIso(value, format, type) {
    var sep = format.indexOf('/') !== -1 ? '/' : '-';
    var parts = value.split(sep), tokens = format.split(sep), map = {};
    if (parts.length !== tokens.length) { return ''; }
    tokens.forEach(function (t, i) { map[t] = parts[i]; });
    if (!map.Y || map.Y.length !== 4) { return ''; }
    var iso = map.Y + '-' + pad(parseInt(map.m, 10));
    return type === 'month' ? iso : iso + '-' + pad(parseInt(map.d, 10));
  }
  document.querySelectorAll('[data-date-input]').forEach(function (wrap) {
    var type = wrap.getAttribute('data-date-input');
    var format = wrap.getAttribute('data-date-format');
    var input = wrap.querySelector('input[type=text]');
    var native = wrap.querySelector('[data-date-native]');
    var sep = format.indexOf('/') !== -1 ? '/' : '-';
    var lengths = format.split(sep).map(function (t) { return t === 'Y' ? 4 : 2; });

    input.addEventListener('input', function (e) {
      if (e.inputType && e.inputType.indexOf('delete') === 0) { return; }
      var digits = input.value.replace(/\D/g, '');
      var out = '', pos = 0;
      for (var i = 0; i < lengths.length && pos < digits.length; i++) {
        var chunk = digits.substr(pos, lengths[i]);
        out += (i ? sep : '') + chunk;
        pos += lengths[i];
        if (chunk.length === lengths[i] && i < lengths.length - 1 && pos === digits.length) { out += sep; }
      }
      input.value = out;
    });

    // Calendar button (round 23): our own calendar, the same in every browser. It opens under
    // the field, closes when a date is picked, on Escape or a click elsewhere, and only one is
    // open at a time. data-date-link="other-field-id" opens at the other field's date (End Date).
    var button = wrap.querySelector('[data-date-picker]');
    if (!button) { return; }
    button.addEventListener('click', function (e) {
      e.preventDefault();
      if (wrap.querySelector('.calendar-pop')) { closeCalendars(); return; }
      openCalendar(wrap, input, button, type, format);
    });
  });

  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
  function iso(y, m, d) { return y + '-' + pad(m + 1) + (d ? '-' + pad(d) : ''); }
  function closeCalendars() {
    document.querySelectorAll('.calendar-pop').forEach(function (p) { p.remove(); });
    document.querySelectorAll('[data-date-picker][aria-expanded="true"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
  }
  document.addEventListener('mousedown', function (e) {
    if (!e.target.closest('.calendar-pop') && !e.target.closest('[data-date-picker]')) { closeCalendars(); }
  });

  function openCalendar(wrap, input, button, type, format) {
    closeCalendars();
    var chosen = toIso(input.value, format, type);
    var linked = input.getAttribute('data-date-link') && document.getElementById(input.getAttribute('data-date-link'));
    var linkedIso = linked ? toIso(linked.value, format, type) : '';
    var start = chosen || linkedIso || '';
    var today = new Date(), todayIso = iso(today.getFullYear(), today.getMonth(), type === 'month' ? 0 : today.getDate());
    var view = start ? { y: +start.slice(0, 4), m: +start.slice(5, 7) - 1 } : { y: today.getFullYear(), m: today.getMonth() };
    var focusIso = chosen || start || todayIso;

    var pop = document.createElement('div');
    pop.className = 'calendar-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', type === 'month' ? 'Choose a month' : 'Choose a date');
    wrap.appendChild(pop);
    button.setAttribute('aria-expanded', 'true');

    function pick(value) {
      input.value = fromIso(value, format);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      closeCalendars();
      input.focus();
    }
    function cell(label, value, extra) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'calendar-day' + (extra || '');
      b.textContent = label;
      b.setAttribute('data-value', value);
      b.tabIndex = value === focusIso ? 0 : -1;
      if (value === chosen) { b.setAttribute('aria-pressed', 'true'); }
      if (value === todayIso) { b.setAttribute('aria-current', 'date'); }
      if (linkedIso && value === linkedIso && value !== chosen) { b.className += ' is-linked'; b.title = 'Start date'; }
      b.addEventListener('click', function () { pick(value); });
      return b;
    }
    function render() {
      pop.innerHTML = '';
      var head = document.createElement('div');
      head.className = 'calendar-head';
      var prev = document.createElement('button'), next = document.createElement('button'), title = document.createElement('strong');
      prev.type = next.type = 'button';
      prev.className = next.className = 'btn btn-ghost btn-sm calendar-nav';
      prev.textContent = '‹'; next.textContent = '›';
      prev.setAttribute('aria-label', type === 'month' ? 'Previous year' : 'Previous month');
      next.setAttribute('aria-label', type === 'month' ? 'Next year' : 'Next month');
      title.textContent = type === 'month' ? String(view.y) : MONTHS[view.m] + ' ' + view.y;
      title.setAttribute('aria-live', 'polite');
      prev.addEventListener('click', function () { move(-1); });
      next.addEventListener('click', function () { move(1); });
      head.appendChild(prev); head.appendChild(title); head.appendChild(next);
      pop.appendChild(head);

      var grid = document.createElement('div');
      grid.className = 'calendar-grid' + (type === 'month' ? ' is-months' : '');
      if (type === 'month') {
        MONTHS.forEach(function (name, i) { grid.appendChild(cell(name.slice(0, 3), iso(view.y, i, 0))); });
      } else {
        DAYS.forEach(function (d) { var h = document.createElement('span'); h.className = 'calendar-dow'; h.textContent = d; grid.appendChild(h); });
        var first = new Date(view.y, view.m, 1).getDay(), count = new Date(view.y, view.m + 1, 0).getDate();
        for (var i = 0; i < first; i++) { grid.appendChild(document.createElement('span')); }
        for (var d = 1; d <= count; d++) {
          var dow = new Date(view.y, view.m, d).getDay();
          grid.appendChild(cell(String(d), iso(view.y, view.m, d), dow === 0 ? ' is-sunday' : ''));
        }
      }
      pop.appendChild(grid);

      var foot = document.createElement('div');
      foot.className = 'calendar-foot';
      var now = document.createElement('button');
      now.type = 'button'; now.className = 'btn btn-ghost btn-sm';
      now.textContent = type === 'month' ? 'This Month' : 'Today';
      now.addEventListener('click', function () { pick(todayIso); });
      var close = document.createElement('button');
      close.type = 'button'; close.className = 'btn btn-ghost btn-sm';
      close.textContent = 'Close';
      close.addEventListener('click', function () { closeCalendars(); button.focus(); });
      foot.appendChild(now); foot.appendChild(close);
      pop.appendChild(foot);

      if (!grid.querySelector('[tabindex="0"]')) { var firstDay = grid.querySelector('.calendar-day'); if (firstDay) { firstDay.tabIndex = 0; } }
    }
    function move(step) {
      if (type === 'month') { view.y += step; } else { view.m += step; if (view.m < 0) { view.m = 11; view.y--; } if (view.m > 11) { view.m = 0; view.y++; } }
      render();
    }
    pop.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { e.preventDefault(); closeCalendars(); button.focus(); return; }
      var current = document.activeElement;
      if (!current || !current.classList.contains('calendar-day')) { return; }
      var steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: type === 'month' ? -3 : -7, ArrowDown: type === 'month' ? 3 : 7 };
      if (e.key === 'PageUp' || e.key === 'PageDown') { e.preventDefault(); move(e.key === 'PageUp' ? -1 : 1); var f = pop.querySelector('[tabindex="0"]'); if (f) { f.focus(); } return; }
      if (!(e.key in steps)) { return; }
      e.preventDefault();
      // Move the date (into the next or previous month or year when needed) and redraw.
      var v = current.getAttribute('data-value'), y = +v.slice(0, 4), m = +v.slice(5, 7) - 1, target;
      if (type === 'month') {
        var t = new Date(y, m + steps[e.key], 1);
        target = iso(t.getFullYear(), t.getMonth(), 0);
      } else {
        var t2 = new Date(y, m, +v.slice(8, 10) + steps[e.key]);
        target = iso(t2.getFullYear(), t2.getMonth(), t2.getDate());
      }
      view = { y: +target.slice(0, 4), m: +target.slice(5, 7) - 1 };
      focusIso = target;
      render();
      var next = pop.querySelector('[data-value="' + target + '"]');
      if (next) { next.focus(); }
    });
    render();
    placePop(pop);
    var f = pop.querySelector('[tabindex="0"]');
    if (f) { f.focus({ preventScroll: true }); }
  }

  // Keep the calendar inside what can show it (a dialog, a scrolling box or the window):
  // open it to the left or right of the field, and above it when there is no room below.
  function placePop(pop) {
    var bound = { left: 0, top: 0, right: document.documentElement.clientWidth, bottom: window.innerHeight };
    for (var el = pop.parentElement; el && el !== document.body; el = el.parentElement) {
      var cs = getComputedStyle(el);
      if (el.tagName === 'DIALOG' || cs.overflowX !== 'visible' || cs.overflowY !== 'visible') {
        var b = el.getBoundingClientRect();
        bound = { left: Math.max(bound.left, b.left), top: Math.max(bound.top, b.top), right: Math.min(bound.right, b.right), bottom: Math.min(bound.bottom, b.bottom) };
        break;
      }
    }
    var r = pop.getBoundingClientRect();
    if (r.left < bound.left + 8) { pop.classList.add('is-left'); r = pop.getBoundingClientRect(); }
    if (r.right > bound.right - 8 && pop.classList.contains('is-left')) { pop.classList.remove('is-left'); pop.classList.add('is-center'); }
    var field = pop.parentElement.getBoundingClientRect();
    if (r.bottom > bound.bottom - 8 && field.top - bound.top > r.height + 14) { pop.classList.add('is-up'); }
    else if (r.bottom > bound.bottom - 8) { pop.scrollIntoView({ block: 'nearest' }); }
  }
})();

/* Print button on printable pages. */
document.addEventListener('click', function (e) { if (e.target.closest('[data-print]')) { window.print(); } });

/* Parts 5–6: select-all checkboxes, selected count, reveal the full SSN on request. */
(function () {
  'use strict';
  document.addEventListener('change', function (e) {
    var all = e.target.closest('[data-check-all]');
    var group = all ? all.getAttribute('data-check-all') : (e.target.getAttribute('data-check-group') || null);
    if (all) {
      document.querySelectorAll('[data-check-group="' + group + '"]').forEach(function (c) { c.checked = all.checked; });
    }
    if (group) {
      var n = document.querySelectorAll('[data-check-group="' + group + '"]:checked').length;
      document.querySelectorAll('[data-selected-count]').forEach(function (el) { el.textContent = n + ' selected'; });
    }
  });
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-reveal-id]');
    if (!btn) { return; }
    var token = document.querySelector('meta[name="csrf-token"]');
    fetch(btn.getAttribute('data-reveal-id'), { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (res) {
        if (!res) { return; }
        var target = document.getElementById(btn.getAttribute('aria-controls'));
        if (target) { target.textContent = res.value || '—'; }
        btn.hidden = true;
      });
  });
})();

/* Remove-search form: post to the selected search. */
document.addEventListener('submit', function (e) {
  var form = e.target.closest('[data-remove-search]');
  if (!form) { return; }
  var select = form.querySelector('[data-remove-target]');
  var opt = select && select.options[select.selectedIndex];
  if (opt) { form.action = opt.getAttribute('data-action'); }
}, true);

/* Keyboard shortcuts in the Operations Console (Part 9). "?" lists them. */
(function () {
  var help = document.querySelector('[data-shortcuts-help]');
  if (!help) { return; }
  var pendingG = false, gTimer = null, current = -1;

  function typing(el) {
    return el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
  }
  function rows() {
    return Array.prototype.filter.call(document.querySelectorAll('main .table tbody tr'), function (tr) {
      return tr.querySelector('a[href]') && tr.offsetParent !== null;
    });
  }
  function highlight(i) {
    var list = rows();
    if (!list.length) { return; }
    current = Math.max(0, Math.min(list.length - 1, i));
    list.forEach(function (tr, n) { tr.classList.toggle('is-kbd-current', n === current); });
    list[current].scrollIntoView({ block: 'nearest' });
  }

  document.addEventListener('keydown', function (e) {
    if (e.ctrlKey || e.metaKey || e.altKey || typing(e.target) || document.querySelector('dialog[open]:not([data-shortcuts-help])')) { return; }
    var key = e.key;

    if (pendingG) {
      pendingG = false;
      clearTimeout(gTimer);
      var link = document.querySelector('[data-hotkey="g ' + key.toLowerCase() + '"]');
      if (link) { e.preventDefault(); window.location.href = link.href; }
      return;
    }
    if (key === 'g') { pendingG = true; gTimer = setTimeout(function () { pendingG = false; }, 1200); return; }
    if (key === '?') { e.preventDefault(); if (help.open) { help.close(); } else { help.showModal(); } return; }
    if (key === '/') {
      var search = document.querySelector('main input[type="search"]') || document.querySelector('.global-search input');
      if (search) { e.preventDefault(); search.focus(); search.select(); }
      return;
    }
    if (key === 'j' || key === 'ArrowDown' && current >= 0) { e.preventDefault(); highlight(current + 1); return; }
    if (key === 'k' || key === 'ArrowUp' && current >= 0) { e.preventDefault(); highlight(current - 1); return; }
    var list = rows();
    if (current < 0 || !list[current]) { return; }
    if (key === 'Enter' || key === 'o') {
      e.preventDefault();
      list[current].querySelector('a[href]').click();
    } else if (key === 'x') {
      var box = list[current].querySelector('input[type="checkbox"]');
      if (box) { e.preventDefault(); box.click(); }
    }
  });
})();

/* Hand-drawn signature pad on the applicant's signature page. */
(function () {
  document.querySelectorAll('[data-sign-pad]').forEach(function (pad) {
    var canvas = pad.querySelector('canvas');
    var form = pad.closest('form');
    var output = form.querySelector('[data-sign-output]');
    var ctx = canvas.getContext('2d');
    var drawing = false, last = null, strokes = 0;

    function resize() {
      var ratio = Math.max(window.devicePixelRatio || 1, 1);
      var data = strokes ? canvas.toDataURL('image/png') : null;
      canvas.width = Math.round(canvas.offsetWidth * ratio);
      canvas.height = Math.round(canvas.offsetHeight * ratio);
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111827';
      if (data) { var img = new Image(); img.onload = function () { ctx.drawImage(img, 0, 0, canvas.offsetWidth, canvas.offsetHeight); }; img.src = data; }
    }
    function point(e) {
      var r = canvas.getBoundingClientRect();
      return { x: e.clientX - r.left, y: e.clientY - r.top };
    }
    canvas.addEventListener('pointerdown', function (e) {
      e.preventDefault(); drawing = true; last = point(e);
      canvas.setPointerCapture(e.pointerId);
      ctx.beginPath(); ctx.arc(last.x, last.y, 1.1, 0, Math.PI * 2); ctx.fillStyle = '#111827'; ctx.fill();
    });
    canvas.addEventListener('pointermove', function (e) {
      if (!drawing) { return; }
      e.preventDefault();
      var p = point(e);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      last = p;
    });
    function end() {
      if (!drawing) { return; }
      drawing = false; strokes++;
      pad.classList.add('has-ink');
      output.value = canvas.toDataURL('image/png');
    }
    canvas.addEventListener('pointerup', end);
    canvas.addEventListener('pointercancel', end);
    canvas.addEventListener('pointerleave', end);

    var clear = form.querySelector('[data-sign-clear]');
    if (clear) {
      clear.addEventListener('click', function () {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        strokes = 0; output.value = ''; pad.classList.remove('has-ink');
      });
    }
    form.addEventListener('submit', function (e) {
      if (!output.value) {
        e.preventDefault();
        pad.closest('.field').classList.add('has-error');
        pad.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }
    });
    // Redraw at the right size when the pad is shown (it may start in a hidden panel) or resized.
    if (window.ResizeObserver) { new ResizeObserver(function () { if (canvas.offsetWidth) { resize(); } }).observe(canvas); }
    else { window.addEventListener('resize', resize); }
    resize();
  });
})();

/* Two ways to do one thing (for example sign on screen or upload): show the chosen panel. */
document.querySelectorAll('[data-panel-switch]').forEach(function (group) {
  var scope = group.parentElement;
  function apply() {
    var checked = group.querySelector('input[type="radio"]:checked');
    scope.querySelectorAll('[data-switch-panel]').forEach(function (panel) {
      panel.hidden = !checked || panel.getAttribute('data-switch-panel') !== checked.value;
    });
  }
  group.addEventListener('change', apply);
  apply();
});

/* New order: show the package list or the à la carte picker. */
document.querySelectorAll('[data-mode-switch]').forEach(function (group) {
  var form = group.closest('form');
  function apply() {
    var checked = group.querySelector('input[type="radio"]:checked');
    var mode = checked ? checked.value : null;
    form.querySelectorAll('[data-mode-panel]').forEach(function (panel) {
      var on = panel.getAttribute('data-mode-panel') === mode;
      panel.hidden = !on;
      panel.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
    });
  }
  group.addEventListener('change', apply);
  apply();
});

/* Verification email templates: insert a placeholder at the cursor. */
document.addEventListener('click', function (e) {
  var chip = e.target.closest('[data-insert-placeholder]');
  if (!chip) { return; }
  var box = document.getElementById(chip.getAttribute('data-insert-target'));
  if (!box) { return; }
  var text = chip.getAttribute('data-insert-placeholder');
  var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
  var end = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
  box.value = box.value.slice(0, start) + text + box.value.slice(end);
  box.focus();
  box.selectionStart = box.selectionEnd = start + text.length;
});

/* Reopen a dialog after its form came back with errors. */
document.querySelectorAll('dialog[data-open-on-load]').forEach(function (d) { if (d.showModal) { d.showModal(); } });

/* Two-column forms: when a label wraps onto two lines, give the label beside it
   the same height so both boxes in the row stay level. */
(function () {
  var grids = document.querySelectorAll('.form-grid');
  if (!grids.length) { return; }
  function level() {
    grids.forEach(function (grid) {
      var rows = {};
      Array.prototype.forEach.call(grid.children, function (cell) {
        var label = cell.querySelector('.label');
        if (!label) { return; }
        label.style.minHeight = '';
        if (cell.hidden || !cell.offsetParent) { return; }
        (rows[cell.offsetTop] = rows[cell.offsetTop] || []).push(label);
      });
      Object.keys(rows).forEach(function (top) {
        var labels = rows[top];
        if (labels.length < 2) { return; }
        var tallest = Math.max.apply(null, labels.map(function (l) { return l.getBoundingClientRect().height; }));
        labels.forEach(function (l) { if (l.getBoundingClientRect().height < tallest) { l.style.minHeight = tallest + 'px'; } });
      });
    });
  }
  var timer;
  window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(level, 100); });
  document.addEventListener('change', function () { setTimeout(level, 0); });
  level();
})();

/* Result form: a button that writes a standard sentence into the Comment box ("Contact Not Authorized"). */
document.addEventListener('click', function (e) {
  var btn = e.target.closest('[data-fill-text]');
  if (!btn) { return; }
  var box = document.getElementById(btn.getAttribute('data-fill-text'));
  if (!box) { return; }
  var text = btn.getAttribute('data-text');
  if (box.value.indexOf(text) === -1) { box.value = box.value ? box.value.replace(/\s*$/, '') + '\n' + text : text; }
  box.focus();
  box.dispatchEvent(new Event('input', { bubbles: true }));
});

/* Submit a filter form as soon as its select changes (data-auto-submit), round 16. */
document.addEventListener('change', function (e) {
  var select = e.target.closest('select[data-auto-submit]');
  if (select && select.form) { select.form.submit(); }
});

/*
 * Phone numbers and SSNs tidy themselves when the field is left (round 17):
 * phones as +CC-123-456-1234 or 123-456-1234, US SSNs as 123-45-6789.
 * The server applies the same rules, so this is only for the eye.
 */
(function () {
  function phone(value) {
    var text = value.trim(), ext = '';
    var m = text.match(/^(.*?\d.*?)\s*(?:,|ext\.?|extension|x|#)\s*(\d{1,6})$/i);
    if (m && m[1].replace(/\D/g, '').length >= 10) { text = m[1].trim(); ext = ' ext. ' + m[2]; }
    if (/[^0-9+().\-\s\/]/.test(text)) { return value; }
    var plus = text.charAt(0) === '+' || text.indexOf('00') === 0;
    var digits = text.replace(/\D/g, '');
    if (text.indexOf('00') === 0) { digits = digits.slice(2); }
    if (digits.length < 10 || digits.length > 15 || (!plus && digits.length > 10 && digits.charAt(0) === '0')) { return value; }
    var local = digits.slice(-10), code = digits.slice(0, -10);
    return (code ? '+' + code + '-' : '') + local.slice(0, 3) + '-' + local.slice(3, 6) + '-' + local.slice(6) + ext;
  }
  function ssn(input) {
    var country = input.form && input.form.querySelector('[name="id_country"]');
    if (country && country.value && country.value !== 'US') { return input.value; }
    var digits = input.value.replace(/\D/g, '');
    return digits.length === 9 ? digits.slice(0, 3) + '-' + digits.slice(3, 5) + '-' + digits.slice(5) : input.value;
  }
  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!(el instanceof HTMLInputElement) || !el.value) { return; }
    if (el.type === 'tel') { el.value = phone(el.value); }
    else if (el.getAttribute('data-format') === 'ssn') { el.value = ssn(el); }
  });
  /* As you type (cursor at the end): 404-555-1234 and 123-45-6789 appear while typing.
     Numbers with a + country code are finished when the field is left. */
  function grouped(digits, sizes) {
    var out = [], i = 0;
    sizes.forEach(function (n, k) {
      if (i >= digits.length) { return; }
      out.push(digits.slice(i, k === sizes.length - 1 ? undefined : i + n));
      i += n;
    });
    return out.join('-');
  }
  document.addEventListener('input', function (e) {
    var el = e.target;
    if (!(el instanceof HTMLInputElement) || (e.inputType && e.inputType.indexOf('delete') === 0)) { return; }
    if (el.selectionStart !== el.value.length) { return; }
    var isTel = el.type === 'tel', isSsn = el.getAttribute('data-format') === 'ssn';
    if (!isTel && !isSsn) { return; }
    if (!/^[0-9\-\s().]*$/.test(el.value)) { return; }
    if (isSsn) {
      var country = el.form && el.form.querySelector('[name="id_country"]');
      if (country && country.value && country.value !== 'US') { return; }
    }
    var digits = el.value.replace(/\D/g, '');
    if (digits.length > (isTel ? 10 : 9) || (isTel && digits.charAt(0) === '0')) { return; }
    el.value = grouped(digits, isTel ? [3, 3, 4] : [3, 2, 4]);
  });
}());

/*
 * Live search (round 18): a list form with data-live-search="#results"
 * refreshes its results as you type or clear the search box, without
 * pressing Enter. The page address is kept in step so links and Back work.
 */
(function () {
  document.querySelectorAll('form[data-live-search]').forEach(function (form) {
    var target = document.querySelector(form.getAttribute('data-live-search'));
    var box = form.querySelector('input[type="search"]');
    if (!target || !box || !window.fetch) { return; }
    var timer = null, last = box.value, controller = null;
    function run() {
      if (box.value === last) { return; }
      last = box.value;
      var params = new URLSearchParams(new FormData(form));
      params.delete('page');
      Array.from(params.keys()).forEach(function (k) { if (params.get(k) === '') { params.delete(k); } });
      var url = form.action + (params.toString() ? '?' + params.toString() : '');
      if (controller) { controller.abort(); }
      controller = new AbortController();
      target.classList.add('is-refreshing');
      fetch(url, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin', signal: controller.signal })
        .then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var fresh = doc.querySelector(form.getAttribute('data-live-search'));
          if (fresh) { target.innerHTML = fresh.innerHTML; }
          history.replaceState(null, '', url);
          form.querySelectorAll('[data-keep-query] a, .segmented a').forEach(function (a) {
            var u = new URL(a.href, location.href);
            if (box.value) { u.searchParams.set(box.name, box.value); } else { u.searchParams.delete(box.name); }
            a.href = u.toString();
          });
        })
        .catch(function () {})
        .then(function () { target.classList.remove('is-refreshing'); });
    }
    box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 300); });
    box.addEventListener('search', function () { clearTimeout(timer); run(); });
    form.addEventListener('submit', function (e) { if (document.activeElement === box) { e.preventDefault(); clearTimeout(timer); run(); } });
  });
}());

/*
 * Edit Report (round 19): the report is shown in a frame that runs no scripts
 * of its own. This makes its marked parts (data-region) editable, keeps the
 * frame as tall as the report, and copies the edited text into the form when
 * it is saved. Pasted text arrives as plain text.
 */
(function () {
  var frame = document.querySelector('[data-report-frame]');
  var form = document.querySelector('[data-report-form]');
  if (!frame || !form) { return; }
  var changed = form.querySelector('[data-report-changed]');
  var status = form.querySelector('[data-report-status]');
  var dirty = false;

  function doc() { try { return frame.contentDocument; } catch (e) { return null; } }
  function fit() {
    var d = doc();
    if (d && d.documentElement) { frame.style.height = (d.documentElement.scrollHeight + 8) + 'px'; }
  }
  function markDirty() {
    if (!dirty) { dirty = true; changed.value = '1'; if (status) { status.textContent = 'Unsaved changes.'; } }
    fit();
  }

  frame.addEventListener('load', function () {
    var d = doc();
    if (!d) { return; }
    d.querySelectorAll('[data-region]').forEach(function (el) {
      el.setAttribute('contenteditable', 'true');
      el.setAttribute('spellcheck', 'true');
    });
    try { d.execCommand('styleWithCSS', false, false); } catch (e) {}
    d.addEventListener('input', markDirty);
    d.addEventListener('paste', function (e) {
      e.preventDefault();
      var text = (e.clipboardData || window.clipboardData).getData('text/plain');
      d.execCommand('insertText', false, text);
    });
    d.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); form.querySelector('#report-reason').focus(); }
    });
    fit();
    setTimeout(fit, 300);
  });
  window.addEventListener('resize', fit);

  form.querySelectorAll('[data-report-cmd]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    btn.addEventListener('click', function () {
      var d = doc();
      if (!d) { return; }
      d.execCommand(btn.getAttribute('data-report-cmd'), false, null);
      markDirty();
    });
  });

  form.addEventListener('submit', function () {
    var d = doc();
    if (!d) { return; }
    form.querySelectorAll('[data-report-region]').forEach(function (input) {
      var el = d.querySelector('[data-region="' + input.getAttribute('data-report-region') + '"]');
      input.value = el ? el.innerHTML : '';
    });
    dirty = false;
  });

  window.addEventListener('beforeunload', function (e) {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
}());

/* Reporting Templates (round 20): picking a template adds its text to the findings box at the cursor. */
document.addEventListener('change', function (e) {
  var select = e.target.closest('[data-insert-template]');
  if (!select || !select.value) { return; }
  var box = document.getElementById(select.getAttribute('data-insert-template'));
  if (box) {
    var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
    var end = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
    var before = box.value.slice(0, start);
    var text = (before && !/\s$/.test(before) ? '\n' : '') + select.value;
    box.value = before + text + box.value.slice(end);
    box.focus();
    box.selectionStart = box.selectionEnd = start + text.length;
    box.dispatchEvent(new Event('input', { bubbles: true }));
  }
  select.value = '';
});

/* Records Found card: a period applies at once; "Custom Dates" shows the From and To boxes first. */
(function () {
  var form = document.querySelector('[data-records-period]');
  if (!form) { return; }
  var select = form.querySelector('[data-records-select]');
  var custom = form.querySelector('[data-records-custom]');
  select.addEventListener('change', function () {
    if (select.value === 'custom') {
      custom.hidden = false;
      var first = custom.querySelector('input[type="text"]');
      if (first) { first.focus(); }
      return;
    }
    custom.querySelectorAll('input').forEach(function (i) { i.disabled = true; });
    form.submit();
  });
}());

/*
 * Staff member access (round 21): the role's permissions are ticked and fixed;
 * extra ones can be ticked on top. "Custom Access" frees every box; Owner hides
 * the list (Owners can do everything).
 */
(function () {
  var select = document.querySelector('select[data-access-role]');
  var list = document.querySelector('[data-access-list]');
  if (!select || !list) { return; }
  var boxes = Array.prototype.slice.call(list.querySelectorAll('input[type="checkbox"]'));
  // Only this person's own permissions count as extras, so changing the role does not carry the old role's over.
  var extra = {}, wasCustom = select.value === 'custom', lastGranted = [];
  boxes.forEach(function (b) { extra[b.value] = b.hasAttribute('data-direct') || (wasCustom && b.checked); });
  function note(which) {
    list.querySelectorAll('[data-access-note]').forEach(function (n) { n.hidden = n.getAttribute('data-access-note') !== which; });
  }
  function apply() {
    var option = select.options[select.selectedIndex];
    var granted = (option.getAttribute('data-permissions') || '').split(',').filter(Boolean);
    var owner = granted.indexOf('*') !== -1;
    var custom = select.value === 'custom';
    if (custom && !wasCustom) { lastGranted.forEach(function (p) { extra[p] = true; }); } // start Custom Access from the previous role
    wasCustom = custom;
    lastGranted = owner ? [] : granted;
    list.querySelector('[data-access-groups]').hidden = owner;
    note(owner ? 'owner' : (custom ? 'custom' : 'role'));
    boxes.forEach(function (b) {
      var fromRole = !custom && granted.indexOf(b.value) !== -1;
      b.disabled = owner || fromRole;
      b.checked = fromRole || (!owner && extra[b.value]);
      b.closest('label').querySelector('.access-from').hidden = !fromRole;
    });
  }
  boxes.forEach(function (b) { b.addEventListener('change', function () { extra[b.value] = b.checked; }); });
  select.addEventListener('change', apply);
  apply();
}());

/* Package picker on New Order (round 21): filter by package or search name. The chosen card lists all its searches (CSS). */
(function () {
  document.querySelectorAll('[data-package-picker]').forEach(function (picker) {
    var filter = picker.querySelector('[data-package-filter]');
    var options = Array.prototype.slice.call(picker.querySelectorAll('[data-option]'));
    var empty = picker.querySelector('[data-package-empty]');
    filter.addEventListener('input', function () {
      var words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      var shown = 0;
      options.forEach(function (o) {
        var text = o.getAttribute('data-option');
        var match = words.every(function (w) { return text.indexOf(w) !== -1; });
        o.hidden = !match;
        if (match) { shown++; }
      });
      empty.hidden = shown !== 0;
      var count = picker.querySelector('[data-package-count]'), total = +count.getAttribute('data-total');
      count.textContent = words.length ? shown + ' of ' + total + ' packages' : total + (total === 1 ? ' package' : ' packages');
    });
  });
}());

/*
 * Team Chat (round 22).
 *  - The sidebar badge refreshes every 30 seconds on every page.
 *  - In a conversation: Enter sends (Shift+Enter: new line) without reloading the page,
 *    new messages appear every 5 seconds, and typing "@" and an Order ID or a name
 *    offers cases to link ("@DAE-A-3").
 */
(function () {
  // New-message indicator (round 25): red count on Team Chat (a dot when the sidebar is collapsed),
  // a dot on the phone menu button, "(2)" in the tab title, and live counts in the conversation list.
  var badge = document.querySelector('[data-chat-badge]');
  var dot = document.querySelector('[data-chat-dot]');
  var baseTitle = document.title.replace(/^\(\d+\+?\) /, '');
  var shown = badge && !badge.hidden ? parseInt(badge.textContent, 10) || 0 : 0;
  function showUnread(n, byConversation) {
    if (!badge) { return; }
    badge.textContent = n > 99 ? '99+' : (n ? String(n) : '');
    badge.hidden = !n;
    badge.setAttribute('aria-label', n + (n === 1 ? ' unread message' : ' unread messages'));
    if (n > shown) { badge.classList.remove('is-new'); void badge.offsetWidth; badge.classList.add('is-new'); }
    shown = n;
    if (dot) { dot.hidden = !n; }
    document.title = (n ? '(' + (n > 99 ? '99+' : n) + ') ' : '') + baseTitle;
    if (!byConversation) { return; }
    document.querySelectorAll('[data-chat-item]').forEach(function (item) {
      var c = byConversation[item.getAttribute('data-chat-item')] || 0;
      var count = item.querySelector('[data-chat-item-count]');
      if (item.getAttribute('aria-current') === 'page') { c = 0; } // the open conversation is being read
      item.classList.toggle('is-unread', c > 0);
      count.textContent = c ? String(c) : '';
      count.hidden = !c;
    });
  }
  if (badge) { showUnread(shown, null); }
  if (badge && window.fetch) {
    var refreshBadge = function () {
      if (document.hidden) { return; }
      fetch(badge.getAttribute('data-url'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) { if (d) { showUnread(d.unread, d.conversations); } })
        .catch(function () {});
    };
    setInterval(refreshBadge, 10000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { refreshBadge(); } });
  }

  var list = document.querySelector('[data-chat-messages]');
  var form = document.querySelector('[data-chat-form]');
  if (!list || !form || !window.fetch) { return; }
  var input = form.querySelector('[data-chat-input]');
  var suggest = form.querySelector('[data-chat-suggest]');
  var lastId = +list.getAttribute('data-last-id') || 0;
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function nearBottom() { return list.scrollHeight - list.scrollTop - list.clientHeight < 120; }
  function toBottom() { list.scrollTop = list.scrollHeight; }
  function append(html, id, force) {
    if (!html) { return; }
    var stick = force || nearBottom();
    var empty = list.querySelector('[data-chat-empty]');
    if (empty) { empty.remove(); }
    var box = document.createElement('div');
    box.innerHTML = html;
    var added = null;
    Array.prototype.slice.call(box.children).forEach(function (el) {
      if (!document.getElementById(el.id)) { list.appendChild(el); added = el; }
    });
    if (added) { wireImages(list); }
    // A new reply: update (or add) the "N Replies" link on the message it answers.
    var parentId = added && added.getAttribute('data-reply-parent');
    var parent = parentId && !list.hasAttribute('data-in-thread') && document.getElementById('message-' + parentId);
    if (parent) {
      var actions = parent.querySelector('.chat-actions');
      var link = actions.querySelector('.chat-replies-link');
      var n = link ? (parseInt(link.textContent, 10) || 0) + 1 : 1;
      if (!link) {
        link = document.createElement('a');
        link.className = 'chat-replies-link';
        link.href = list.getAttribute('data-thread-url').replace('__ID__', parentId);
        actions.appendChild(link);
      }
      link.textContent = n + (n === 1 ? ' Reply' : ' Replies');
    }
    // Keep the conversation list in step: latest message under this conversation's name.
    var snippet = added && document.querySelector('[data-chat-snippet="' + list.getAttribute('data-uuid') + '"]');
    if (snippet) {
      var who = added.getAttribute('data-author'), text = (added.querySelector('.chat-text') || {}).textContent || '';
      var prefix = who === 'You' ? 'You: ' : (snippet.getAttribute('data-group') === '1' ? who + ': ' : '');
      snippet.textContent = prefix + text.trim().replace(/\s+/g, ' ').slice(0, 70);
    }
    if (id) { lastId = Math.max(lastId, id); }
    if (stick) { toBottom(); }
  }

  // Open at the newest message, or at the message in the address (#message-12).
  var target = location.hash && document.getElementById(location.hash.slice(1));
  if (target) { target.classList.add('is-target'); target.scrollIntoView({ block: 'center' }); } else { toBottom(); }

  function swapReactions(id, html) {
    var bar = list.querySelector('[data-chat-reactions="' + id + '"]');
    if (!bar || !html) { return; }
    var box = document.createElement('div');
    box.innerHTML = html;
    if (box.firstElementChild && bar.innerHTML !== box.firstElementChild.innerHTML) { bar.replaceWith(box.firstElementChild); }
  }
  function poll() {
    if (document.hidden) { return; }
    fetch(list.getAttribute('data-poll') + (list.getAttribute('data-poll').indexOf('?') === -1 ? '?' : '&') + 'after=' + lastId, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d) { return; }
        append(d.html, d.last_id, false);
        Object.keys(d.reactions || {}).forEach(function (id) { swapReactions(id, d.reactions[id]); });
        Object.keys(d.edits || {}).forEach(function (id) {
          var article = list.querySelector('.chat-message[data-message-id="' + id + '"]');
          if (article && !article.classList.contains('is-editing') && article.getAttribute('data-edited') !== String(d.edits[id].at)) { replaceArticle(article, d.edits[id].html); }
        });
        showTyping(d.typing);
        showReads(d.reads || {});
      })
      .catch(function () {});
  }
  setInterval(poll, 3000);

  // "Megha is typing…" under the messages (round 26).
  var typingBar = document.querySelector('[data-chat-typing]');
  function showTyping(text) {
    if (!typingBar) { return; }
    var stick = nearBottom();
    typingBar.hidden = !text;
    if (text) { typingBar.querySelector('[data-chat-typing-text]').textContent = text; }
    if (stick) { toBottom(); }
  }
  // "Read by Megha" at the bottom of my latest message each colleague has read.
  function showReads(reads) {
    list.querySelectorAll('[data-chat-read]').forEach(function (p) {
      var text = reads[p.getAttribute('data-chat-read')];
      if (!text) { p.hidden = true; return; }
      if (p.hidden || p.getAttribute('data-text') !== text) {
        p.setAttribute('data-text', text);
        p.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg> ';
        p.appendChild(document.createTextNode(text));
        p.hidden = false;
      }
    });
  }
  // While I type, tell the others every few seconds; say "stopped" when the box is emptied.
  var typingUrl = input.getAttribute('data-typing'), lastPing = 0;
  function ping(stopped) {
    if (!typingUrl) { return; }
    var body = new FormData();
    if (stopped) { body.append('stopped', '1'); }
    fetch(typingUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } }).catch(function () {});
  }
  input.addEventListener('input', function () {
    if (!input.value.trim()) { if (lastPing) { lastPing = 0; ping(true); } return; }
    if (Date.now() - lastPing > 3000) { lastPing = Date.now(); ping(false); }
  });
  form.addEventListener('submit', function () { lastPing = 0; });

  // Messages are sent one after another: one typed while another is still sending is sent next,
  // and only the text that was sent is cleared from the box.
  var sending = false, queued = false;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var fileInput = form.querySelector('[data-chat-files]');
    var hasFiles = fileInput && fileInput.files && fileInput.files.length > 0;
    if (!input.value.trim() && !hasFiles) { return; }
    if (sending) { queued = true; return; }
    sending = true;
    var data = new FormData(form);
    var sent = input.value;
    input.value = '';
    if (hasFiles) { clearFiles(); }
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } })
      .then(function (r) {
        if (r.status === 422) { return r.json().then(function (b) { var k = Object.keys(b.errors || {}); alert(k.length ? b.errors[k[0]][0] : 'The message could not be sent.'); input.value = sent; return null; }); }
        if (!r.ok) { throw new Error('send'); }
        return r.json();
      })
      .then(function (d) { if (d) { append(d.html, d.last_id, true); cancelReply(); } })
      .catch(function () { input.value = sent + (input.value ? '\n' + input.value : ''); form.submit(); }) // fall back to a normal post
      .then(function () {
        sending = false;
        input.focus();
        if (queued) { queued = false; if (input.value.trim()) { form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); } }
      });
  });

  // Edit your own message (round 25): the text turns into a box; Enter saves, Esc cancels.
  function stopEditing(article) {
    var f = article.querySelector('[data-chat-edit-form]');
    if (!f) { return; }
    var box = f.querySelector('textarea');
    box.value = box.defaultValue;
    f.hidden = true;
    article.classList.remove('is-editing');
  }
  function replaceArticle(article, html) {
    var holder = document.createElement('div');
    holder.innerHTML = html;
    var fresh = holder.querySelector('.chat-message');
    if (fresh) { article.replaceWith(fresh); wireImages(fresh); }
  }
  list.addEventListener('click', function (e) {
    var edit = e.target.closest('[data-chat-edit]');
    var cancel = e.target.closest('[data-chat-edit-cancel]');
    if (edit) {
      var article = edit.closest('.chat-message');
      var f = article.querySelector('[data-chat-edit-form]');
      if (!f) { return; }
      article.classList.add('is-editing');
      f.hidden = false;
      var box = f.querySelector('textarea');
      box.focus();
      box.setSelectionRange(box.value.length, box.value.length);
    } else if (cancel) {
      stopEditing(cancel.closest('.chat-message'));
    }
  });
  list.addEventListener('keydown', function (e) {
    var box = e.target.closest('[data-chat-edit-form] textarea');
    if (!box) { return; }
    if (e.key === 'Escape') { e.preventDefault(); stopEditing(box.closest('.chat-message')); }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); box.form.requestSubmit(); }
  });
  list.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-chat-edit-form]');
    if (!f) { return; }
    e.preventDefault();
    var article = f.closest('.chat-message');
    fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } })
      .then(function (r) {
        if (r.status === 422) { return r.json().then(function (b) { var k = Object.keys(b.errors || {}); alert(k.length ? b.errors[k[0]][0] : 'The message could not be saved.'); return null; }); }
        if (!r.ok) { throw new Error('edit'); }
        return r.json();
      })
      .then(function (d) { if (d) { replaceArticle(article, d.html); } })
      .catch(function () { f.submit(); });
  });

  // An image that cannot be shown becomes a link to open or download it.
  function wireImages(root) {
    Array.prototype.forEach.call(root.querySelectorAll('img[data-chat-img]'), function (img) {
      function broken() {
        var a = img.closest('.chat-image');
        if (!a || a.classList.contains('is-broken')) { return; }
        a.classList.add('is-broken');
        a.textContent = 'Open image: ' + (img.getAttribute('alt') || 'attachment');
      }
      if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) { broken(); }
      img.addEventListener('error', broken);
    });
  }
  wireImages(list);

  // Reactions (round 25): toggled without reloading.
  list.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-chat-react]');
    if (!f) { return; }
    e.preventDefault();
    fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d) { swapReactions(f.closest('[data-chat-reactions]').getAttribute('data-chat-reactions'), d.html); } })
      .catch(function () { f.submit(); });
  });

  // Attachments (round 25): chosen files are listed under the box; a pasted screenshot is attached too.
  var files = form.querySelector('[data-chat-files]');
  var picked = form.querySelector('[data-chat-picked]');
  function showPicked() {
    if (!files || !picked) { return; }
    picked.innerHTML = '';
    Array.prototype.forEach.call(files.files, function (f, i) {
      var li = document.createElement('li');
      li.textContent = f.name + ' (' + (f.size > 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + ')';
      var x = document.createElement('button');
      x.type = 'button'; x.className = 'btn btn-ghost btn-sm'; x.textContent = 'Remove';
      x.setAttribute('aria-label', 'Remove ' + f.name);
      x.addEventListener('click', function () { removeFile(i); });
      li.appendChild(x);
      picked.appendChild(li);
    });
    picked.hidden = files.files.length === 0;
  }
  function setFiles(list) {
    if (!window.DataTransfer) { return; }
    var dt = new DataTransfer();
    list.forEach(function (f) { dt.items.add(f); });
    files.files = dt.files;
    showPicked();
  }
  function removeFile(i) { var l = Array.prototype.slice.call(files.files); l.splice(i, 1); setFiles(l); }
  function clearFiles() { if (files) { files.value = ''; showPicked(); } }
  if (files) {
    files.addEventListener('change', showPicked);
    input.addEventListener('paste', function (e) {
      var items = (e.clipboardData && e.clipboardData.files) ? Array.prototype.slice.call(e.clipboardData.files) : [];
      if (!items.length) { return; }
      e.preventDefault();
      setFiles(Array.prototype.slice.call(files.files).concat(items.map(function (f, i) {
        return f.name && f.name !== 'image.png' ? f : new File([f], 'Screenshot ' + new Date().toLocaleString().replace(/[/:,]/g, '-') + (i ? ' ' + (i + 1) : '') + '.png', { type: f.type || 'image/png' });
      })));
    });
  }

  // Replies (round 24): "Reply" on a message answers it in its thread; the bar above the box says to whom.
  var replyTo = form.querySelector('[data-chat-reply-to]');
  var replying = form.querySelector('[data-chat-replying]');
  function cancelReply() {
    if (!replyTo) { return; }
    replyTo.value = replyTo.getAttribute('data-thread') || '';
    replying.hidden = true;
  }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-chat-reply]');
    if (!b || !replyTo) { return; }
    replyTo.value = b.getAttribute('data-chat-reply');
    replying.querySelector('[data-chat-replying-text]').textContent = 'Replying to ' + b.getAttribute('data-reply-author') + ': ' + b.getAttribute('data-reply-text');
    replying.hidden = false;
    input.focus();
  });
  var cancel = form.querySelector('[data-chat-reply-cancel]');
  if (cancel) { cancel.addEventListener('click', function () { cancelReply(); input.focus(); }); }

  // Mentions: "@" then part of a colleague's name (people in this conversation), an Order ID or an applicant's name.
  var options = [], active = -1, timer = null;
  function mentionQuery() {
    var before = input.value.slice(0, input.selectionStart);
    var m = before.match(/(^|\s)@([^\s@]{1,40}(?: [^\s@]{1,40})?)$/);
    return m ? m[2] : null;
  }
  function closeSuggest() { suggest.hidden = true; suggest.innerHTML = ''; options = []; active = -1; input.setAttribute('aria-expanded', 'false'); }
  function choose(i) {
    var o = options[i];
    if (!o) { return; }
    var pos = input.selectionStart, before = input.value.slice(0, pos), after = input.value.slice(pos);
    var start = before.lastIndexOf('@');
    var text = o.type === 'person' ? '@' + o.name + ' ' : '@' + o.reference + (o.name ? ' (' + o.name + ')' : '') + ' ';
    input.value = before.slice(0, start) + text + after;
    var caret = start + text.length;
    input.setSelectionRange(caret, caret);
    closeSuggest();
    input.focus();
  }
  function highlight(i) {
    active = i;
    Array.prototype.forEach.call(suggest.children, function (li, k) { li.setAttribute('aria-selected', k === i ? 'true' : 'false'); });
  }
  input.addEventListener('input', function () {
    var q = mentionQuery();
    clearTimeout(timer);
    if (!q) { closeSuggest(); return; }
    timer = setTimeout(function () {
      var url = input.getAttribute('data-mentions');
      fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (rows) {
          options = rows || [];
          suggest.innerHTML = '';
          options.forEach(function (o, i) {
            var li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.id = 'chat-suggest-' + i;
            var ref = document.createElement('strong'); ref.textContent = o.type === 'person' ? o.name : o.reference;
            var name = document.createElement('span'); name.textContent = o.type === 'person' ? 'Colleague' : (o.name || '');
            li.appendChild(ref); li.appendChild(name);
            li.addEventListener('mousedown', function (ev) { ev.preventDefault(); choose(i); });
            suggest.appendChild(li);
          });
          suggest.hidden = options.length === 0;
          input.setAttribute('aria-expanded', options.length ? 'true' : 'false');
          highlight(options.length ? 0 : -1);
        }).catch(closeSuggest);
    }, 200);
  });
  input.addEventListener('keydown', function (e) {
    if (!suggest.hidden && options.length) {
      if (e.key === 'ArrowDown') { e.preventDefault(); highlight((active + 1) % options.length); return; }
      if (e.key === 'ArrowUp') { e.preventDefault(); highlight((active - 1 + options.length) % options.length); return; }
      if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); choose(active < 0 ? 0 : active); return; }
      if (e.key === 'Escape') { closeSuggest(); return; }
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
  });
  input.addEventListener('blur', function () { setTimeout(closeSuggest, 150); });
}());

/*
 * File uploads (round 24): checked in the browser first (type and size), sent by the page
 * with an "Uploading…" state, and retried once automatically if the connection drops
 * (Safari can reuse a connection the server has already closed while the page sat idle).
 */
(function () {
  document.querySelectorAll('form[data-upload-form]').forEach(function (form) {
    var button = form.querySelector('[data-upload-button]');
    var error = form.querySelector('[data-upload-error]');
    var input = form.querySelector('input[type="file"]');
    var maxKb = +form.getAttribute('data-max-kb') || 10240;
    var types = (form.getAttribute('data-types') || '').split(',');
    var label = button ? button.innerHTML : '';
    function fail(message) {
      error.textContent = message;
      error.hidden = false;
      if (input) { input.setAttribute('aria-invalid', 'true'); }
      if (button) { button.disabled = false; button.innerHTML = label; }
    }
    form.addEventListener('submit', function (e) {
      if (!window.fetch || !window.FormData) { return; }
      e.preventDefault();
      error.hidden = true;
      var files = input && input.files ? Array.prototype.slice.call(input.files) : [];
      var maxFiles = +form.getAttribute('data-max-files') || 1;
      // Round 25: a form marked data-note-or-files also accepts a message without files.
      var note = form.querySelector('textarea[name="note"]');
      if (!files.length && !(form.hasAttribute('data-note-or-files') && note && note.value.trim() !== '')) {
        fail(form.hasAttribute('data-note-or-files') ? 'Attach a file or write a message.' : 'Choose a file first.');
        return;
      }
      if (files.length > maxFiles) { fail('Send up to ' + maxFiles + ' files at a time.'); return; }
      for (var i = 0; i < files.length; i++) {
        var ext = (files[i].name.split('.').pop() || '').toLowerCase();
        if (types.indexOf(ext) === -1) { fail(files[i].name + ': upload a photo (JPG, PNG, HEIC, WEBP) or a PDF.'); return; }
        if (files[i].size > maxKb * 1024) { fail(files[i].name + ' is too large (' + Math.round(maxKb / 1024) + ' MB maximum).'); return; }
      }
      button.disabled = true;
      button.textContent = files.length ? 'Uploading…' : 'Sending…';
      var data = new FormData(form);
      function send(attempt) {
        return fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
          .catch(function (err) {
            if (attempt === 1) { return new Promise(function (r) { setTimeout(r, 400); }).then(function () { return send(2); }); }
            throw err;
          });
      }
      send(1).then(function (res) {
        if (res.status === 413) { fail('The file is too large to upload.'); return; }
        if (res.status === 419) { fail('Your session has expired. Please reload the page and upload the file again.'); return; }
        return res.json().catch(function () { return {}; }).then(function (body) {
          if (res.ok && body.redirect) { window.location.assign(body.redirect); return; }
          var first = body.errors && Object.keys(body.errors).length ? body.errors[Object.keys(body.errors)[0]][0] : 'The file could not be uploaded. Please try again.';
          fail(first);
        });
      }).catch(function () { fail('The connection was interrupted. Please check your connection and press Upload again.'); });
    });
  });
}());

/*
 * Dashboard widgets (round 25): drag the grip to move a widget (or use the arrow keys on it),
 * drag the right edge, bottom edge or corner to resize (widths snap to a 12-column grid),
 * double-click the bottom edge for automatic height, and collapse with the arrow.
 * Every change is saved for this person (PUT …/dashboard/layout).
 */
(function () {
  var grid = document.querySelector('[data-dashboard]');
  if (!grid) { return; }
  var url = grid.getAttribute('data-dashboard');
  var tokenMeta = document.querySelector('meta[name="csrf-token"]');
  var token = tokenMeta ? tokenMeta.getAttribute('content') : '';
  var widgets = function () { return Array.prototype.slice.call(grid.querySelectorAll(':scope > [data-widget]')); };
  var small = function () { return window.matchMedia('(max-width: 900px)').matches; };

  function setCols(w, n) {
    n = Math.max(3, Math.min(12, n));
    w.className = w.className.replace(/\bspan-c\d+\b/, 'span-c' + n);
    w.setAttribute('data-cols', String(n));
  }
  function setHeight(w, h) {
    if (h) {
      w.style.height = h + 'px';
      w.setAttribute('data-height', String(h));
      w.classList.add('has-height');
    } else {
      w.style.height = '';
      w.removeAttribute('data-height');
      w.classList.remove('has-height');
    }
  }
  widgets().forEach(function (w) { var h = parseInt(w.getAttribute('data-height') || '', 10); if (h) { setHeight(w, h); } });

  var timer = null;
  function save() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var data = { widgets: widgets().map(function (w) {
        return { key: w.getAttribute('data-widget'), cols: parseInt(w.getAttribute('data-cols'), 10), height: w.getAttribute('data-height') ? parseInt(w.getAttribute('data-height'), 10) : null, collapsed: w.classList.contains('is-collapsed') };
      }) };
      fetch(url, { method: 'PUT', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(data) });
    }, 400);
  }

  // Collapse and expand.
  grid.addEventListener('click', function (e) {
    var b = e.target.closest('[data-widget-collapse]');
    if (!b) { return; }
    var w = b.closest('[data-widget]');
    var body = w.querySelector('.widget-body');
    var collapsed = !w.classList.contains('is-collapsed');
    w.classList.toggle('is-collapsed', collapsed);
    body.hidden = collapsed;
    var title = w.querySelector('h3') ? w.querySelector('h3').textContent.trim() : '';
    b.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    b.setAttribute('aria-label', (collapsed ? 'Expand ' : 'Collapse ') + title);
    save();
  });

  // Resize by dragging an edge or the corner.
  grid.addEventListener('pointerdown', function (e) {
    var handle = e.target.closest('[data-widget-resize]');
    if (!handle || small()) { return; }
    e.preventDefault();
    var w = handle.closest('[data-widget]');
    var mode = handle.getAttribute('data-widget-resize');
    var gap = parseFloat(getComputedStyle(grid).columnGap) || 20;
    var col = (grid.getBoundingClientRect().width - gap * 11) / 12;
    var rect = w.getBoundingClientRect();
    w.classList.add('is-resizing');
    handle.setPointerCapture(e.pointerId);
    function move(ev) {
      if (mode !== 'y') { setCols(w, Math.round((ev.clientX - rect.left + gap) / (col + gap))); }
      if (mode !== 'x') { setHeight(w, Math.max(140, Math.min(1600, Math.round(ev.clientY - rect.top)))); }
    }
    function up() {
      handle.removeEventListener('pointermove', move);
      handle.removeEventListener('pointerup', up);
      handle.removeEventListener('pointercancel', up);
      w.classList.remove('is-resizing');
      save();
    }
    handle.addEventListener('pointermove', move);
    handle.addEventListener('pointerup', up);
    handle.addEventListener('pointercancel', up);
  });
  grid.addEventListener('dblclick', function (e) {
    var handle = e.target.closest('[data-widget-resize="y"], [data-widget-resize="xy"]');
    if (!handle) { return; }
    setHeight(handle.closest('[data-widget]'), null);
    save();
  });

  // Move: drag the grip onto another widget, or use the arrow keys on the grip.
  var dragging = null;
  function clearMarks() { widgets().forEach(function (w) { w.classList.remove('drop-before', 'drop-after'); }); }
  grid.addEventListener('dragstart', function (e) {
    var grip = e.target.closest('[data-widget-grip]');
    if (!grip) { return; }
    dragging = grip.closest('[data-widget]');
    dragging.classList.add('is-dragging');
    e.dataTransfer.effectAllowed = 'move';
    try { e.dataTransfer.setData('text/plain', dragging.id); e.dataTransfer.setDragImage(dragging, 20, 20); } catch (err) { /* older browsers */ }
  });
  grid.addEventListener('dragover', function (e) {
    if (!dragging) { return; }
    var target = e.target.closest('[data-widget]');
    if (!target || target === dragging) { return; }
    e.preventDefault();
    var r = target.getBoundingClientRect();
    var before = (e.clientX - r.left) < r.width / 2;
    clearMarks();
    target.classList.add(before ? 'drop-before' : 'drop-after');
  });
  grid.addEventListener('drop', function (e) {
    if (!dragging) { return; }
    var target = e.target.closest('[data-widget]');
    e.preventDefault();
    if (target && target !== dragging) {
      var before = target.classList.contains('drop-before') && !target.hasAttribute('data-widget-locked');
      grid.insertBefore(dragging, before ? target : target.nextSibling);
      save();
    }
  });
  grid.addEventListener('dragend', function () {
    if (dragging) { dragging.classList.remove('is-dragging'); }
    dragging = null;
    clearMarks();
  });
  grid.addEventListener('keydown', function (e) {
    var grip = e.target.closest('[data-widget-grip]');
    if (!grip) { return; }
    var w = grip.closest('[data-widget]');
    var list = widgets();
    var i = list.indexOf(w);
    if ((e.key === 'ArrowUp' || e.key === 'ArrowLeft') && i > 0 && !list[i - 1].hasAttribute('data-widget-locked')) {
      grid.insertBefore(w, list[i - 1]);
    } else if ((e.key === 'ArrowDown' || e.key === 'ArrowRight') && i < list.length - 1) {
      grid.insertBefore(w, list[i + 1].nextSibling);
    } else {
      return;
    }
    e.preventDefault();
    grip.focus();
    save();
  });
}());

/*
 * Tag columns (round 25): in every table, a column whose cells hold only a tag (status badge,
 * days badge) or nothing is centered, heading included, so the heading lines up with the tags.
 * Runs again when a list refreshes (live search, polling).
 */
(function () {
  function isTag(cell) {
    var kids = Array.prototype.filter.call(cell.childNodes, function (n) { return n.nodeType === 1 || (n.nodeType === 3 && n.textContent.trim() !== ''); });
    if (kids.length === 0) { return null; }
    if (kids.length === 1 && kids[0].nodeType === 3 && /^[—–-]$/.test(kids[0].textContent.trim())) { return null; }
    return kids.length === 1 && kids[0].nodeType === 1 && kids[0].matches('.badge, .days-badge');
  }
  function align(table) {
    var head = table.tHead && table.tHead.rows[0];
    var body = table.tBodies[0];
    if (!head || !body) { return; }
    for (var c = 0; c < head.cells.length; c++) {
      var tags = 0, other = 0;
      Array.prototype.forEach.call(body.rows, function (row) {
        if (row.cells.length !== head.cells.length) { return; } // empty-state rows span the table
        var t = isTag(row.cells[c]);
        if (t === true) { tags++; } else if (t === false) { other++; }
      });
      var center = tags > 0 && other === 0;
      head.cells[c].classList.toggle('col-center', center);
      Array.prototype.forEach.call(body.rows, function (row) { if (row.cells[c] && row.cells.length === head.cells.length) { row.cells[c].classList.toggle('col-center', center); } });
    }
  }
  function run() { document.querySelectorAll('table.table').forEach(align); }
  run();
  var pending = null;
  new MutationObserver(function (list) {
    if (!list.some(function (m) { return m.target.closest && m.target.closest('table, .table-wrap, [id$="-results"]'); })) { return; }
    clearTimeout(pending);
    pending = setTimeout(run, 50);
  }).observe(document.body, { childList: true, subtree: true });
}());

/* Needs Your Attention (round 25): dismiss an item without reloading the page. */
document.addEventListener('submit', function (e) {
  var form = e.target.closest('[data-attention-dismiss]');
  if (!form) { return; }
  e.preventDefault();
  var row = form.closest('.attention-row');
  fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(function (r) {
      if (!r.ok) { throw new Error('dismiss'); }
      var list = row.parentNode;
      row.remove();
      if (!list.querySelector('.attention-row')) {
        list.innerHTML = '<div class="empty"><p>Nothing needs your attention.</p></div>';
      }
    })
    .catch(function () { form.submit(); });
});

/* Customize View (round 25): Up and Down buttons reorder the widget list before saving. */
(function () {
  var list = document.querySelector('[data-customize-list]');
  if (!list) { return; }
  function refresh() {
    var rows = list.querySelectorAll('[data-customize-row]');
    rows.forEach(function (row, i) {
      row.querySelector('[data-customize-up]').disabled = i === 0;
      row.querySelector('[data-customize-down]').disabled = i === rows.length - 1;
    });
  }
  list.addEventListener('click', function (e) {
    var up = e.target.closest('[data-customize-up]');
    var down = e.target.closest('[data-customize-down]');
    if (!up && !down) { return; }
    var row = e.target.closest('[data-customize-row]');
    if (up && row.previousElementSibling) { list.insertBefore(row, row.previousElementSibling); }
    if (down && row.nextElementSibling) { list.insertBefore(row.nextElementSibling, row); }
    refresh();
    row.classList.add('is-moved');
    setTimeout(function () { row.classList.remove('is-moved'); }, 600);
    var again = row.querySelector(up ? '[data-customize-up]' : '[data-customize-down]');
    (again && !again.disabled ? again : row.querySelector('input[type=checkbox]')).focus();
  });
  refresh();
}());

/*
 * File viewer (round 25): images, PDFs and other files open on the same screen, over a dark
 * backdrop, with the file name, a Download button and a close (×) button. Images show as they
 * are; PDFs in the browser's PDF reader; other files (Word, Excel…) cannot be shown, so the
 * viewer offers the download. Escape or a click outside closes it; the arrow keys (or the side
 * buttons) go to the previous or next file on the page.
 * Hooks: <a data-preview="image|pdf|file" href="(shown in the page)" data-download="…" data-name="…" data-meta="…">
 */
(function () {
  var box = null, stage, name, download, prev, next, items = [], index = 0;
  function icon(d) { return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + d + '</svg>'; }
  var DOWNLOAD = '<path d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M5 19.5h14"/>';
  function build() {
    box = document.createElement('dialog');
    box.className = 'lightbox';
    box.setAttribute('aria-label', 'File preview');
    box.innerHTML =
      '<div class="lightbox-bar">' +
        '<span class="lightbox-name"></span>' +
        '<a class="lightbox-btn" data-lightbox-download download title="Download">' + icon(DOWNLOAD) + '<span class="sr-only">Download</span></a>' +
        '<button type="button" class="lightbox-btn" data-lightbox-close title="Close">' + icon('<path d="M6 6l12 12M18 6 6 18"/>') + '<span class="sr-only">Close</span></button>' +
      '</div>' +
      '<button type="button" class="lightbox-nav lightbox-prev" data-lightbox-prev title="Previous">' + icon('<path d="m14.5 6-6 6 6 6"/>') + '<span class="sr-only">Previous</span></button>' +
      '<div class="lightbox-stage"></div>' +
      '<button type="button" class="lightbox-nav lightbox-next" data-lightbox-next title="Next">' + icon('<path d="m9.5 6 6 6-6 6"/>') + '<span class="sr-only">Next</span></button>';
    document.body.appendChild(box);
    stage = box.querySelector('.lightbox-stage');
    name = box.querySelector('.lightbox-name');
    download = box.querySelector('[data-lightbox-download]');
    prev = box.querySelector('[data-lightbox-prev]');
    next = box.querySelector('[data-lightbox-next]');
    box.addEventListener('click', function (e) {
      if (e.target.closest('[data-lightbox-close]') || e.target === box || e.target === stage) { box.close(); }
      if (e.target.closest('[data-lightbox-prev]')) { show(index - 1); }
      if (e.target.closest('[data-lightbox-next]')) { show(index + 1); }
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') { e.preventDefault(); show(index - 1); }
      if (e.key === 'ArrowRight') { e.preventDefault(); show(index + 1); }
    });
    box.addEventListener('close', function () { stage.innerHTML = ''; document.body.classList.remove('has-lightbox'); });
  }
  function show(i) {
    if (i < 0 || i >= items.length) { return; }
    index = i;
    var link = items[i];
    var kind = link.getAttribute('data-preview');
    var label = link.getAttribute('data-name') || link.textContent.trim();
    var file = link.getAttribute('data-download') || link.getAttribute('href');
    stage.innerHTML = '';
    stage.className = 'lightbox-stage is-' + kind;
    if (kind === 'image') {
      var img = document.createElement('img');
      img.src = link.getAttribute('href');
      img.alt = label;
      stage.appendChild(img);
    } else if (kind === 'pdf') {
      var frame = document.createElement('iframe');
      frame.src = link.getAttribute('href');
      frame.title = label;
      stage.appendChild(frame);
    } else {
      var card = document.createElement('div');
      card.className = 'lightbox-file';
      card.innerHTML = icon('<path d="M6.5 3.5h7l4 4v13h-11z"/><path d="M13.5 3.5v4h4"/>');
      var t = document.createElement('strong'); t.textContent = label; card.appendChild(t);
      var m = document.createElement('span'); m.textContent = (link.getAttribute('data-meta') || '') + (link.getAttribute('data-meta') ? ' · ' : '') + 'This file type cannot be shown here.'; card.appendChild(m);
      var a = document.createElement('a'); a.className = 'btn btn-primary'; a.href = file; a.setAttribute('download', label); a.innerHTML = icon(DOWNLOAD) + ' Download'; card.appendChild(a);
      stage.appendChild(card);
    }
    name.textContent = label;
    download.href = file;
    download.setAttribute('download', label);
    prev.hidden = i === 0;
    next.hidden = i === items.length - 1;
  }
  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[data-preview]');
    if (!link || link.classList.contains('is-broken') || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) { return; }
    e.preventDefault();
    if (!box) { build(); }
    items = Array.prototype.filter.call(document.querySelectorAll('a[data-preview]'), function (a) { return !a.classList.contains('is-broken'); });
    show(Math.max(0, items.indexOf(link)));
    document.body.classList.add('has-lightbox');
    if (box.showModal) { box.showModal(); } else { box.setAttribute('open', ''); }
    box.querySelector('[data-lightbox-close]').focus();
  });
}());

/* Work Queues (round 25): the Assigned column shows the report's assignee or the searches' assignees; the choice is remembered. */
(function () {
  var table = document.querySelector('.col-assigned') && document.querySelector('.col-assigned').closest('.table-wrap');
  if (!table) { return; }
  function apply(mode) {
    table.setAttribute('data-assigned-mode', mode);
    var label = table.querySelector('[data-assigned-label]');
    if (label) { label.textContent = mode === 'search' ? 'Search Assigned' : 'Report Assigned'; }
    document.querySelectorAll('[data-assigned-view]').forEach(function (b) { b.setAttribute('aria-checked', b.getAttribute('data-assigned-view') === mode ? 'true' : 'false'); });
  }
  var saved = 'report';
  try { saved = localStorage.getItem('dae-assigned-view') || 'report'; } catch (e) { /* private mode */ }
  apply(saved);
  // The list refreshes in place (live search): keep the chosen view.
  var results = table.querySelector('#cases-results');
  if (results && window.MutationObserver) {
    new MutationObserver(function () { apply(table.getAttribute('data-assigned-mode') || 'report'); }).observe(results, { childList: true });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-assigned-view]');
    if (!b) { return; }
    var mode = b.getAttribute('data-assigned-view');
    try { localStorage.setItem('dae-assigned-view', mode); } catch (err) { /* private mode */ }
    apply(mode);
    if (window.daeCloseMenus) { window.daeCloseMenus(); }
  });
}());

// Atlanta clock in the Operations Console account menu (round 25): Tue, 12/31, 9:05 AM.
(function () {
  var els = document.querySelectorAll('[data-atlanta-clock]');
  if (!els.length || !window.Intl) { return; }
  var fmt = new Intl.DateTimeFormat('en-US', { timeZone: 'America/New_York', weekday: 'short', month: '2-digit', day: '2-digit', hour: 'numeric', minute: '2-digit', hour12: true });
  function tick() {
    var p = {};
    fmt.formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
    var text = p.weekday + ', ' + p.month + '/' + p.day + ', ' + p.hour + ':' + p.minute + ' ' + (p.dayPeriod || '').toUpperCase();
    els.forEach(function (el) { el.textContent = text; });
  }
  tick();
  setInterval(tick, 15000);
}());

// Filter a menu's list as you type (round 25: View As Client on the dashboard).
document.addEventListener('input', function (e) {
  var box = e.target.closest('[data-menu-filter]');
  if (!box) { return; }
  var menu = box.closest('.menu');
  var q = box.value.trim().toLowerCase();
  var shown = 0;
  menu.querySelectorAll('[data-menu-filter-item]').forEach(function (row) {
    var match = !q || row.getAttribute('data-menu-filter-item').indexOf(q) !== -1;
    row.hidden = !match;
    if (match) { shown++; }
  });
  var none = menu.querySelector('[data-menu-filter-empty]');
  if (none) { none.hidden = shown > 0; }
});

/* Resizable table columns (round 26): drag the right edge of a column heading in a list table.
   Widths are remembered per page and table on this device; double-click an edge to reset. */
(function () {
  'use strict';
  var MIN = 56;
  function key(table) {
    var heads = Array.prototype.map.call(table.tHead.rows[0].cells, function (th) { return th.textContent.trim().toLowerCase().replace(/\s+/g, ' '); });
    return 'dae-cols:' + location.pathname + ':' + heads.join('|');
  }
  function cells(table) { return Array.prototype.slice.call(table.tHead.rows[0].cells); }
  function read(table) { try { return JSON.parse(localStorage.getItem(key(table)) || 'null'); } catch (e) { return null; } }
  function save(table) {
    try { localStorage.setItem(key(table), JSON.stringify(cells(table).map(function (th) { return Math.round(th.getBoundingClientRect().width); }))); } catch (e) { /* private mode */ }
  }
  function apply(table, widths) {
    var total = 0;
    cells(table).forEach(function (th, i) { var w = Math.max(MIN, widths[i] || th.getBoundingClientRect().width); th.style.width = w + 'px'; total += w; });
    table.style.width = total + 'px';
    table.style.minWidth = '100%';
    table.classList.add('is-resized');
  }
  function reset(table) {
    try { localStorage.removeItem(key(table)); } catch (e) { /* private mode */ }
    cells(table).forEach(function (th) { th.style.width = ''; });
    table.style.width = '';
    table.style.minWidth = '';
    table.classList.remove('is-resized');
  }
  function init(table) {
    if (table.dataset.colsReady || !table.tHead || !table.tHead.rows.length) { return; }
    var heads = cells(table);
    if (heads.length < 3 || heads.some(function (th) { return th.colSpan > 1; })) { return; }
    table.dataset.colsReady = '1';
    heads.forEach(function (th, i) {
      if (i === heads.length - 1 || th.querySelector('input[type="checkbox"]')) { return; }
      var grip = document.createElement('span');
      grip.className = 'col-resizer';
      grip.setAttribute('aria-hidden', 'true');
      grip.title = 'Drag to resize. Double-click to reset.';
      th.appendChild(grip);
    });
    var saved = read(table);
    if (saved && saved.length === heads.length && window.matchMedia('(min-width: 601px)').matches) { apply(table, saved); }
  }
  function initAll(root) {
    if (!window.matchMedia('(min-width: 601px)').matches) { return; }
    (root || document).querySelectorAll('.table-scroll > table.table:not(.matrix):not(.prefs-table):not([data-no-resize])').forEach(init);
  }

  // The narrowest each column can be without cutting off a badge or button (its min-content width).
  function minWidths(table) {
    var keep = [table.style.width, table.style.minWidth, table.style.tableLayout], had = table.classList.contains('is-resized');
    table.classList.add('is-resized');
    var heads = cells(table), olds = heads.map(function (th) { return th.style.width; });
    heads.forEach(function (th) { th.style.width = ''; });
    table.style.width = '1px'; table.style.minWidth = '0'; table.style.tableLayout = 'auto';
    var mins = heads.map(function (th) { return Math.max(MIN, Math.ceil(th.getBoundingClientRect().width)); });
    heads.forEach(function (th, i) { th.style.width = olds[i]; });
    table.style.width = keep[0]; table.style.minWidth = keep[1]; table.style.tableLayout = keep[2];
    if (!had) { table.classList.remove('is-resized'); }
    return mins;
  }

  // Dragging moves the edge between two columns: the columns to its right give up (or take) the
  // space, so the table keeps the width of the page; it only grows when they are all at their narrowest.
  var drag = null;
  document.addEventListener('pointerdown', function (e) {
    var grip = e.target.closest('.col-resizer');
    if (!grip || e.button !== 0) { return; }
    e.preventDefault();
    var th = grip.parentElement, table = th.closest('table'), heads = cells(table);
    var widths = heads.map(function (c) { return c.getBoundingClientRect().width; });
    var mins = minWidths(table);
    apply(table, widths);
    drag = { table: table, heads: heads, i: heads.indexOf(th), x: e.clientX, widths: widths, mins: mins, moved: false };
    grip.setPointerCapture(e.pointerId);
    document.documentElement.classList.add('is-col-resizing');
  });
  document.addEventListener('pointermove', function (e) {
    if (!drag) { return; }
    var d = drag, w = d.widths.slice(), i = d.i;
    w[i] = Math.max(d.mins[i], d.widths[i] + e.clientX - d.x);
    var delta = w[i] - d.widths[i];
    if (delta > 0) {
      for (var j = i + 1; j < w.length && delta > 0; j++) { var take = Math.min(delta, w[j] - d.mins[j]); if (take > 0) { w[j] -= take; delta -= take; } }
    } else if (i + 1 < w.length) {
      w[i + 1] -= delta;
    }
    var total = 0;
    d.heads.forEach(function (th, k) { th.style.width = Math.round(w[k]) + 'px'; total += Math.round(w[k]); });
    d.table.style.width = total + 'px';
    d.moved = true;
  });
  function end() {
    if (!drag) { return; }
    if (drag.moved) { save(drag.table); }
    drag = null;
    document.documentElement.classList.remove('is-col-resizing');
  }
  document.addEventListener('pointerup', end);
  document.addEventListener('pointercancel', end);
  // A drag that ends over a sortable heading must not also sort the column.
  document.addEventListener('click', function (e) { if (e.target.closest('.col-resizer')) { e.preventDefault(); e.stopPropagation(); } }, true);
  document.addEventListener('dblclick', function (e) {
    var grip = e.target.closest('.col-resizer');
    if (grip) { e.preventDefault(); reset(grip.closest('table')); }
  });

  initAll();
  // Lists that refresh in place (live search) bring a new table.
  if (window.MutationObserver) {
    var pending = false;
    new MutationObserver(function () {
      if (pending) { return; }
      pending = true;
      requestAnimationFrame(function () { pending = false; initAll(); });
    }).observe(document.body, { childList: true, subtree: true });
  }
}());

/* Tables: no horizontal scrollbar for a table that fits. Safari (with "always show scroll bars")
   draws one for an overflow of a fraction of a pixel; only a real overflow (over 3px) scrolls. */
(function () {
  function check(box) {
    box.classList.remove('is-fit');
    if (box.scrollWidth - box.clientWidth <= 3) { box.classList.add('is-fit'); }
  }
  function all() { document.querySelectorAll('.table-scroll').forEach(check); }
  var ro = window.ResizeObserver ? new ResizeObserver(function (entries) { entries.forEach(function (e) { check(e.target.closest('.table-scroll') || e.target); }); }) : null;
  function watch() {
    document.querySelectorAll('.table-scroll').forEach(function (box) {
      if (box.dataset.fitWatched) { return; }
      box.dataset.fitWatched = '1';
      if (ro) { ro.observe(box); var t = box.querySelector('table'); if (t) { ro.observe(t); } }
    });
    all();
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', watch); } else { watch(); }
  window.addEventListener('load', all);
  window.addEventListener('resize', all);
  if (window.MutationObserver) {
    var pending = null;
    new MutationObserver(function () { clearTimeout(pending); pending = setTimeout(watch, 50); }).observe(document.body || document.documentElement, { childList: true, subtree: true });
  }
})();

/* Error pages (round 27): "Go Back" returns to the previous page, or the site's start page with no history. */
document.addEventListener('click', function (e) {
  if (!e.target.closest('[data-history-back]')) { return; }
  if (history.length > 1 && document.referrer) { history.back(); } else { location.href = document.querySelector('.error-card a.btn') ? document.querySelector('.error-card a.btn').href : '/'; }
});

/* Round 27: a popup opened from another page (data-close-href) goes back there when it is closed
   with X, Cancel or Escape. Submitting its form does not. */
document.querySelectorAll('dialog[data-close-href]').forEach(function (d) {
  var submitting = false;
  d.addEventListener('submit', function () { submitting = true; });
  d.addEventListener('close', function () { if (!submitting) { location.href = d.getAttribute('data-close-href'); } });
});

/*
 * Client Portal quick search (round 27): as you type, the top matching orders and actions appear under
 * the box. Arrow keys move through them, Enter opens the chosen one (or all results), Escape closes.
 */
(function () {
  document.querySelectorAll('form[data-quick-search]').forEach(function (form) {
    var box = form.querySelector('[data-quick-search-input]');
    var panel = form.querySelector('[data-quick-search-panel]');
    if (!box || !panel || !window.fetch) { return; }
    var timer = null, controller = null, last = '';
    function items() { return Array.prototype.slice.call(panel.querySelectorAll('[data-quick-search-item]')); }
    function close() { panel.hidden = true; box.setAttribute('aria-expanded', 'false'); }
    function open() { panel.hidden = false; box.setAttribute('aria-expanded', 'true'); }
    function run() {
      var q = box.value.trim();
      if (q.length < 2) { last = q; close(); return; }
      if (q === last && !panel.hidden) { return; }
      last = q;
      if (controller) { controller.abort(); }
      controller = new AbortController();
      fetch(form.action + '?dropdown=1&q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin', signal: controller.signal })
        .then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); })
        .then(function (html) { panel.innerHTML = html; open(); })
        .catch(function () {});
    }
    box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 200); });
    box.addEventListener('focus', function () { if (panel.innerHTML && box.value.trim().length >= 2) { open(); } });
    form.addEventListener('keydown', function (e) {
      var list = items(), i = list.indexOf(document.activeElement);
      if (e.key === 'ArrowDown' && list.length) { e.preventDefault(); if (panel.hidden) { open(); } (list[i + 1] || list[0]).focus(); }
      else if (e.key === 'ArrowUp' && list.length) { e.preventDefault(); if (i <= 0) { box.focus(); } else { list[i - 1].focus(); } }
      else if (e.key === 'Escape') { close(); box.focus(); }
    });
    document.addEventListener('click', function (e) { if (!form.contains(e.target)) { close(); } });
  });
}());
