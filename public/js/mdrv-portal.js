/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 * Driver portal: screens from the REST API; hooks are data-mdrv-* attributes, window.MdrvPortal and mdrv:* events. */
(function () {
  'use strict';
  var C = window.MDRV_CFG; if (!C) return;
  function T(s) { return (C.i18n && C.i18n[s]) || s; } // per-user map from the page config; empty for English
  var NOSIG = T('No signal. Try again when you have signal.'), NOTSENT = T('Not sent. Try again.');
  var S = { screen: '', counts: { claim: 0, assigned: 0, out: 0, delivered: 0, failed: 0 }, clock: C.clockState, busy: false, order: null, lists: {} };
  var listeners = {}, main = document.getElementById('mdrv-main'), msgEl = document.getElementById('mdrv-msg');
  // Add-on hooks: scripts printed before this one push function (P) {...} onto window.MDRV_PORTAL_ADDONS; each gets P below.
  var hooks = {};
  function hook(name) { var a = [].slice.call(arguments, 1), r = false; (hooks[name] || []).forEach(function (f) { try { r = f.apply(null, a) || r; } catch (e) {} }); return r; }

  // ---- events ---------------------------------------------------------------------------------------------------------
  function emit(name, detail) {
    var d = detail || {}, fs = listeners[name] || [];
    try { window.dispatchEvent(new CustomEvent(name, { detail: d })); } catch (e) {}
    hook('emit', name, d);
    fs.slice().forEach(function (f) { try { f(d); } catch (e) {} });
  }
  // ---- helpers --------------------------------------------------------------------------------------------------------
  function h(tag, attrs, kids) {
    var e = document.createElement(tag), k;
    for (k in (attrs || {})) { var v = attrs[k]; if (v === null || v === undefined || v === false) continue; if (k === 'text') e.textContent = v; else if (k === 'class') e.className = v; else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), v); else e.setAttribute(k, v === true ? '' : v); }
    (kids || []).forEach(function (c) { if (c === null || c === undefined || c === false) return; e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  var APP_EVENTS = ['mdrv:app-state'], APP_OBJECTS = ['MetroDriverApp']; // add-ons may add names
  function app() { for (var i = 0; i < APP_OBJECTS.length; i++) { if (window[APP_OBJECTS[i]]) return window[APP_OBJECTS[i]]; } return null; }
  function online() { var a = app(); return window.__mdrvOnline !== false && navigator.onLine !== false && !(a && a.online === false); }
  function setOnlineAttr() { document.body.setAttribute('data-mdrv-online', online() ? '1' : '0'); }
  function msg(text, kind) {
    msgEl.textContent = text || ''; msgEl.hidden = !text; msgEl.setAttribute('data-mdrv-message', kind || 'info');
    msgEl.className = 'mdrv-msg' + (kind === 'error' || kind === 'no-signal' ? ' mdrv-err' : '');
  }
  function guard(action) { if (online()) return true; msg(NOSIG, 'no-signal'); emit('mdrv:offline', { action: action }); return false; }
  function api(method, path, body) {
    var o = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Accept': 'application/json' } };
    if (body !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(C.root + path, o).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 401) { emit('mdrv:session-lost'); location.href = C.lost; throw { handled: true }; }
        if (!r.ok) { var e = { code: j.code || 'error', message: j.message || NOTSENT, status: r.status, retry: r.headers.get('Retry-After') }; throw e; }
        return j;
      });
    });
  }
  function net(e) { return !e || (!e.status && !e.handled); }
  function setCounts(c) { if (!c) return; S.counts = c; document.querySelectorAll('[data-mdrv-count]').forEach(function (n) { n.textContent = c[n.getAttribute('data-mdrv-count')] || 0; }); emit('mdrv:counts', c); }
  function setClock(s) {
    S.clock = s; document.body.setAttribute('data-mdrv-clock-state', s);
    hook('clock', s);
    var duty = document.getElementById('mdrv-duty'); if (duty) duty.hidden = !app() && s !== 'none';
    var a = app(); if (a) emit('mdrv:driver-state', { clocked_in: s === 'in' ? true : (s === 'out' ? false : null), out_for_delivery: S.counts.out > 0 });
  }
  function money(x) { return x; }
  function pay(o) { return h('span', { class: 'mdrv-chip mdrv-pay-' + o.pay.kind, 'data-mdrv-card': 'pay', text: o.pay.label.replace(/^(Collect|Due|Paid)/, T) }); }
  function time(iso) { if (!iso) return ''; var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); }

  // ---- screens --------------------------------------------------------------------------------------------------------
  var TITLES = { dashboard: T('Dashboard'), claim: T('Claim orders'), assigned: T('Assigned'), out: T('Out for delivery'), delivered: T('Delivered today'), failed: T('Not delivered today'), settings: T('Settings'), info: T('Info') };
  function show(name, arg) {
    if (!TITLES[name] && name !== 'order') name = 'dashboard';
    if (name === 'claim' && !C.perm.selfClaim) name = 'dashboard';
    S.screen = name; document.body.setAttribute('data-mdrv-screen', name); msg('');
    document.getElementById('mdrv-menu').hidden = true;
    location.hash = '#/' + name + (arg ? '/' + arg : '');
    main.innerHTML = '';
    var sec = h('section', { 'data-mdrv-screen': name, class: 'mdrv-screen' }, [name === 'order' ? null : h('h2', { text: TITLES[name] })]);
    if (arg) sec.setAttribute('data-mdrv-order-id', arg);
    main.appendChild(sec); setClock(S.clock);
    ({ dashboard: dash, claim: function (s) { list(s, 'claim'); }, assigned: function (s) { list(s, 'assigned'); }, out: function (s) { list(s, 'out'); }, delivered: function (s) { list(s, 'delivered'); }, failed: function (s) { list(s, 'failed'); }, order: function (s) { orderScreen(s, arg); }, settings: settings, info: info })[name](sec);
    emit('mdrv:screen', { screen: name }); try { main.focus(); } catch (e) {}
  }
  function pill(label, key, to) { return h('button', { type: 'button', class: 'mdrv-tile', 'data-mdrv-go': to, onclick: function () { show(to); } }, [h('b', { 'data-mdrv-count': key, text: String(S.counts[key] || 0) }), h('span', { text: T(label) })]); }
  function dash(sec) {
    var av = h('input', { type: 'checkbox', 'data-mdrv-action': 'availability', id: 'mdrv-av', onchange: function (e) { api('POST', 'availability', { on: e.target.checked }).catch(function () { e.target.checked = !e.target.checked; msg(NOTSENT, 'error'); }); } });
    av.checked = !!C.user.available;
    sec.appendChild(h('label', { class: 'mdrv-row', for: 'mdrv-av', id: 'mdrv-duty' }, [av, ' ' + T('On duty')]));
    sec.appendChild(h('div', { class: 'mdrv-card', 'data-mdrv-card': 'tracking', id: C.inApp ? 'lddfw_trackme' : null, role: 'switch', 'aria-checked': (app() && app().tracking) ? 'true' : 'false' }, [h('b', { text: T('Tracking') }), h('span', { class: 'mdrv-tr-on', text: ' ' + T('On') }), h('span', { class: 'mdrv-tr-off', text: ' ' + T('Off') })]));
    syncTracking();
    sec.appendChild(h('div', { class: 'mdrv-tiles' }, [C.perm.selfClaim ? pill('To claim', 'claim', 'claim') : null, pill('Assigned', 'assigned', 'assigned'), pill('Out for delivery', 'out', 'out'), pill('Delivered today', 'delivered', 'delivered'), pill('Not delivered today', 'failed', 'failed')]));
    refreshCounts();
  }
  function syncTracking() {
    var a = app(), el = document.querySelector('[data-mdrv-card="tracking"]'); if (!el) return;
    var on = !!(a && a.tracking); el.classList.toggle('is-on', on); el.setAttribute('aria-checked', on ? 'true' : 'false');
    var n = el.querySelector('.mdrv-tr-on'), f = el.querySelector('.mdrv-tr-off'); if (n) n.hidden = !on; if (f) f.hidden = on;
  }
  function refreshCounts() { if (!online()) return; api('GET', 'orders/counts').then(function (j) { setCounts(j.counts); }).catch(function () {}); }

  function card(o, kind) {
    var c = h('article', { class: 'mdrv-order', 'data-mdrv-card': 'order', 'data-mdrv-order-id': o.id, 'data-mdrv-status': kind }, [
      h('div', { class: 'mdrv-order-head' }, [h('b', { text: '#' + o.number }), pay(o)]),
      h('div', { class: 'mdrv-muted', text: [o.address || o.city, o.items + (o.items === 1 ? T(' item') : T(' items')), o.eta ? T('ETA ') + time(o.eta) : ''].filter(Boolean).join(' - ') })
    ]);
    if (kind === 'claim') { c.insertBefore(h('input', { type: 'checkbox', 'data-mdrv-select': o.id, 'aria-label': T('Select order ') + o.number }), c.firstChild); }
    if (kind === 'out' || kind === 'assigned') c.appendChild(h('button', { type: 'button', class: 'mdrv-btn mdrv-sm', 'data-mdrv-action': 'open', 'data-mdrv-order-id': o.id, text: T('Open'), onclick: function () { show('order', o.id); } }));
    if (kind === 'failed') c.appendChild(h('button', { type: 'button', class: 'mdrv-btn mdrv-sm mdrv-ghost', 'data-mdrv-action': 'redeliver', 'data-mdrv-order-id': o.id, text: T('Deliver again'), onclick: function () { if (!guard('redeliver')) return; api('POST', 'orders/' + o.id + '/redeliver', {}).then(function (j) { setCounts(j.counts); show('out'); msg(T('Out for delivery again')); }).catch(function (e) { if (e && e.handled) return; msg((e && e.message) || NOTSENT, 'error'); }); } }));
    return c;
  }
  function selected() { return [].map.call(document.querySelectorAll('[data-mdrv-select]:checked'), function (n) { return +n.getAttribute('data-mdrv-select'); }); }

  function list(sec, kind) {
    sec.appendChild(h('p', { class: 'mdrv-muted', text: T('Loading...') }));
    if (!online()) { msg(NOSIG, 'no-signal'); }
    api('GET', 'orders?list=' + kind).then(function (j) {
      setCounts(j.counts);
      if (j.clocked_in !== undefined) setClock(j.clocked_in === null ? 'none' : (j.clocked_in ? 'in' : 'out'));
      sec.querySelector('p.mdrv-muted').remove();
      if (!j.orders.length) sec.appendChild(h('p', { class: 'mdrv-muted', text: { claim: T('No orders to claim.'), assigned: T('Nothing assigned.'), out: T('Nothing out for delivery.'), delivered: T('None yet.'), failed: T('None.') }[kind] }));
      hook('list', sec, kind, j);
      j.orders.forEach(function (o) { sec.appendChild(card(o, kind)); });
      if (kind === 'claim' && j.orders.length && C.perm.selfClaim) {
        sec.appendChild(h('div', { class: 'mdrv-bar' }, [
          h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'claim', text: T('Claim selected'), onclick: function () { claim(selected()); } }),
          h('button', { type: 'button', class: 'mdrv-btn mdrv-ghost', 'data-mdrv-action': 'claim-all', text: T('Claim all'), onclick: function () { claim(j.orders.map(function (o) { return o.id; })); } })]));
      }
      if (kind === 'assigned' && j.orders.length) {
        hook('assignedBar', sec, j);
        sec.appendChild(h('div', { class: 'mdrv-bar' }, [h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'out-for-delivery', id: C.inApp ? 'lddfw_out_for_delivery_button' : null, text: T('Out for delivery'), onclick: function () { outForDelivery(selected()); } }),
          h('label', { class: 'mdrv-row' }, [h('input', { type: 'checkbox', id: 'mdrv-all', onchange: function (e) { document.querySelectorAll('[data-mdrv-select]').forEach(function (n) { n.checked = e.target.checked; }); } }), ' ' + T('Select all')])]));
        sec.querySelectorAll('.mdrv-order').forEach(function (c) { c.insertBefore(h('input', { type: 'checkbox', 'data-mdrv-select': c.getAttribute('data-mdrv-order-id'), 'aria-label': T('Select') }), c.firstChild); });
      }
    }).catch(function (e) { if (e && e.handled) return; sec.innerHTML = ''; sec.appendChild(h('p', { class: 'mdrv-err', text: online() ? NOTSENT : NOSIG })); sec.appendChild(retryBtn(function () { show(S.screen); })); });
  }
  function retryBtn(fn) { return h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'retry', text: T('Try again'), onclick: fn }); }

  function navLink(n, label) {
    var ua = navigator.userAgent, href = n.web;
    if (n.app === 'waze') href = n.waze; else if (/Android/i.test(ua)) href = n.android; else if (/iPhone|iPad/i.test(ua)) href = n.ios;
    return h('a', { class: 'mdrv-btn mdrv-sm', 'data-mdrv-action': 'navigate', href: href, text: label || T('Navigate') });
  }

  // ---- actions --------------------------------------------------------------------------------------------------------
  function busy(on) { S.busy = on; document.querySelectorAll('[data-mdrv-action]').forEach(function (b) { if (b.tagName === 'BUTTON') b.disabled = on; }); }
  function once(action, fn) { if (S.busy) return; if (!guard(action)) return; busy(true); var done = function () { busy(false); }; try { fn(done); } catch (e) { done(); } }
  function claim(ids) {
    if (!ids.length) { msg(T('Select an order first.'), 'error'); return; }
    once('claim', function (done) {
      api('POST', 'orders/claim', { ids: ids }).then(function (j) {
        var ok = [], bad = [];
        Object.keys(j.results).forEach(function (id) { (j.results[id].ok ? ok : bad).push(+id); });
        emit('mdrv:claimed', { order_ids: ok });
        done(); show('claim'); // show() clears the message line: the refusal goes on after it
        if (bad.length) msg(bad.length + T(' not claimed: ') + j.results[bad[0]].message, 'error');
      }).catch(function (e) {
        done();
        if (hook('claimError', e)) return;
        if (e && e.handled) return; msg(net(e) ? NOTSENT : e.message, 'error');
      });
    });
  }
  function outForDelivery(ids) {
    var sel = ids.length ? ids : null;
    once('out', function (done) {
      api('POST', 'orders/out', sel ? { ids: sel } : { all: true }).then(function (j) { emit('mdrv:out-for-delivery', { order_ids: j.moved || [] }); done(); show('out'); })
        .catch(function (e) { done(); if (e && e.handled) return; msg(net(e) ? NOTSENT : e.message, 'error'); });
    });
  }
  // Delivered / Not delivered: retry after 2, 5, 10 s, then a persistent Try again; a second failure reloads the page.
  function finish(kind, id, body) {
    var ladder = [2000, 5000, 10000], n = 0, again = 0;
    function attempt() {
      if (!online()) { msg(NOSIG, 'no-signal'); persist(); return; }
      busy(true);
      api('POST', 'orders/' + id + '/' + kind, body).then(function (j) {
        busy(false); setCounts(j.counts); S.busy = false;
        emit('mdrv:stop-done', { status: kind === 'delivered' ? 'delivered' : 'failed', order_id: id });
        closeSheet(); next();
      }).catch(function (e) {
        busy(false); if (e && e.handled) return;
        if (!net(e)) { msg(e.message, 'error'); return; }
        if (n < ladder.length) { msg(NOTSENT + ' ' + T('Retrying...'), 'error'); setTimeout(attempt, ladder[n++]); } else persist();
      });
    }
    function persist() {
      msg(NOTSENT, 'error');
      var b = retryBtn(function () { if (again++ >= 1) { location.reload(); return; } n = 0; attempt(); }); main.appendChild(b);
    }
    attempt();
  }
  function next() {
    var timer = setTimeout(fallback, 8000), settled = false;
    function fallback() { if (settled) return; settled = true; main.innerHTML = ''; main.appendChild(h('button', { type: 'button', class: 'mdrv-btn', text: T('Your deliveries'), onclick: function () { show('out'); } })); }
    api('GET', 'orders?list=out').then(function (j) { if (settled) return; settled = true; clearTimeout(timer); setCounts(j.counts); if (j.orders.length) show('order', j.orders[0].id); else show('out'); }).catch(function () { clearTimeout(timer); fallback(); });
  }
  function sheet(content) { var s = document.getElementById('mdrv-sheet'); s.innerHTML = ''; s.appendChild(h('div', { class: 'mdrv-sheet-in' }, content)); s.hidden = false; }
  function closeSheet() { var s = document.getElementById('mdrv-sheet'); s.hidden = true; s.innerHTML = ''; }
  function orderScreen(sec, id) {
    sec.appendChild(h('p', { class: 'mdrv-muted', text: T('Loading...') }));
    api('GET', 'orders/' + id).then(function (j) {
      var o = j.order; sec.innerHTML = '';
      sec.setAttribute('data-mdrv-order-id', o.id);
      sec.appendChild(h('button', { type: 'button', class: 'mdrv-link', text: T('< Back'), onclick: function () { show(o.status === 'assigned' ? 'assigned' : 'out'); } }));
      sec.appendChild(h('h2', { text: T('Order #') + o.number }));
      (o.alerts || []).forEach(function (a) { sec.appendChild(h('p', { class: 'mdrv-alert mdrv-alert-' + ({ danger: 'danger', warn: 'warn', info: 'info' }[a.tone] || 'warn'), 'data-mdrv-card': 'alert', role: 'alert', text: a.text })); });
      sec.appendChild(h('div', { class: 'mdrv-card', 'data-mdrv-card': 'order' }, [pay(o), h('p', { class: 'mdrv-addr', text: o.address }), o.first_name ? h('p', { text: o.first_name }) : null, o.note ? h('p', { class: 'mdrv-note', text: T('Note: ') + o.note }) : null,
        o.eta ? h('p', { 'data-mdrv-card': 'eta', text: T('ETA ') + time(o.eta) }) : null]));
      if (o.products) sec.appendChild(h('ul', { class: 'mdrv-items' }, o.products.map(function (p) { return h('li', { text: p.qty + ' x ' + p.name }); })));
      if (o.total !== undefined) sec.appendChild(h('p', { text: T('Total $').replace('$', C.currency || '$') + Number(o.total).toFixed(2) }));
      sec.appendChild(h('div', { class: 'mdrv-card' }, [h('b', { text: T('Pickup') }), h('p', { text: T(o.pickup) })]));
      var map = h('div', { class: 'mdrv-map', id: 'mdrv-omap', hidden: !(C.mapKey && o.dest) }); sec.appendChild(map);
      var bar = h('div', { class: 'mdrv-bar' });
      if (o.status === 'out') {
        bar.appendChild(h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'start', 'data-mdrv-order-id': o.id, text: o.started ? T('Started') : T('Start'), disabled: o.started, onclick: function () { once('start', function (d) { api('POST', 'orders/' + o.id + '/start', {}).then(function () { d(); show('order', o.id); }).catch(function (e) { d(); msg(net(e) ? NOTSENT : e.message, 'error'); }); }); } }));
        bar.appendChild(h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'delivered', 'data-mdrv-order-id': o.id, text: T('Delivered'), onclick: function () { if (!guard('delivered')) return; sheet([h('h3', { text: T('Mark delivered?') }), h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'delivered', 'data-mdrv-order-id': o.id, text: T('Confirm'), onclick: function () { finish('delivered', o.id, {}); } }), h('button', { type: 'button', class: 'mdrv-btn mdrv-ghost', text: T('Cancel'), onclick: closeSheet })]); } }));
        bar.appendChild(h('button', { type: 'button', class: 'mdrv-btn mdrv-ghost', 'data-mdrv-action': 'failed', 'data-mdrv-order-id': o.id, text: T('Not delivered'), onclick: function () { if (guard('failed')) failedSheet(o); } }));
      }
      if (o.nav) bar.appendChild(navLink(o.nav, T('Navigate')));
      if (o.phone) { bar.appendChild(h('a', { class: 'mdrv-btn mdrv-sm mdrv-ghost', 'data-mdrv-action': 'call-customer', 'data-mdrv-order-id': o.id, href: 'tel:' + o.phone.replace(/[^0-9+]/g, ''), text: T('Call') })); bar.appendChild(h('a', { class: 'mdrv-btn mdrv-sm mdrv-ghost', 'data-mdrv-action': 'text-customer', 'data-mdrv-order-id': o.id, href: 'sms:' + o.phone.replace(/[^0-9+]/g, ''), text: T('Text') })); }
      sec.appendChild(bar);
      if (!map.hidden) drawMap(map, o.dest);
    }).catch(function (e) { if (e && e.handled) return; sec.innerHTML = ''; sec.appendChild(h('p', { class: 'mdrv-err', text: e && e.status === 403 ? T('This order is not assigned to you.') : (online() ? NOTSENT : NOSIG) })); sec.appendChild(retryBtn(function () { show('out'); })); });
  }
  function failedSheet(o) {
    var sel = h('select', { id: 'mdrv-reason', 'aria-label': T('Reason') }, [h('option', { value: '', text: T('Choose a reason') })].concat(C.reasons.map(function (r) { return h('option', { value: r, text: r }); })));
    var note = h('textarea', { id: 'mdrv-note', maxlength: 500, rows: 3, placeholder: T('Note (optional)') });
    sheet([h('h3', { text: T('Not delivered') }), sel, note, h('button', { type: 'button', class: 'mdrv-btn', 'data-mdrv-action': 'failed-confirm', 'data-mdrv-order-id': o.id, text: T('Done'), onclick: function () { if (!sel.value) { msg(T('Choose a reason.'), 'error'); return; } finish('failed', o.id, { reason: sel.value, note: note.value }); } }), h('button', { type: 'button', class: 'mdrv-btn mdrv-ghost', text: T('Cancel'), onclick: closeSheet })]);
  }
  function drawMap(el, dest) {
    function go() {
      var f = app() && app().fix; var m = new google.maps.Map(el, { center: { lat: dest.lat, lng: dest.lng }, zoom: 14, disableDefaultUI: true });
      new google.maps.Marker({ position: { lat: dest.lat, lng: dest.lng }, map: m });
      if (f) { var p = { lat: f.lat, lng: f.lng }; new google.maps.Marker({ position: p, map: m, icon: { path: google.maps.SymbolPath.CIRCLE, scale: 7, fillColor: '#2563eb', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2 } }); var b = new google.maps.LatLngBounds(); b.extend(p); b.extend(dest); m.fitBounds(b); }
    }
    if (window.google && window.google.maps) return go();
    window.__mdrvMaps = go; var s = document.createElement('script'); s.async = true; s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(C.mapKey) + '&callback=__mdrvMaps'; document.head.appendChild(s);
  }
  function settings(sec) {
    var f = {}; function inp(k, label, v, type) { f[k] = h('input', { type: type || 'text', value: v || '', maxlength: 40, id: 'mdrv-s-' + k }); return h('label', {}, [label, f[k]]); }
    sec.appendChild(h('form', { onsubmit: function (e) { e.preventDefault(); if (!guard('profile')) return; api('POST', 'driver/profile', { name: f.name.value, phone: f.phone.value, vehicle: f.vehicle.value, plate: f.plate.value }).then(function () { msg(T('Saved')); }).catch(function () { msg(NOTSENT, 'error'); }); } },
      [inp('name', T('Name'), C.user.name), inp('phone', T('Phone'), C.user.phone, 'tel'), inp('vehicle', T('Vehicle'), C.user.vehicle), inp('plate', T('Plate'), C.user.plate), h('button', { class: 'mdrv-btn', type: 'submit', text: T('Save') })]));
    hook('settings', sec);
    sec.appendChild(h('a', { class: 'mdrv-btn mdrv-ghost', href: C.logout, text: T('Sign out') }));
  }
  function info(sec) {
    sec.appendChild(h('div', { class: 'mdrv-card' }, [C.dispatchPhone ? h('a', { class: 'mdrv-btn', href: 'tel:' + C.dispatchPhone.replace(/[^0-9+]/g, ''), text: T('Call dispatch ') + C.dispatchPhone }) : h('p', { text: T('No dispatch phone set.') }), h('p', { class: 'mdrv-muted', text: T('App version: ') + ((app() && app().appVersion) || 'web') })]));
  }

  // ---- menu, browser GPS, lifecycle -------------------------------------------------------------------------------------
  function buildMenu() {
    var m = document.getElementById('mdrv-menu');
    ['dashboard', 'claim', 'assigned', 'out', 'delivered', 'failed', 'settings', 'info'].filter(function (k) { return k !== 'claim' || C.perm.selfClaim; }).forEach(function (k) {
      m.appendChild(h('button', { type: 'button', class: 'mdrv-menu-item', 'data-mdrv-go': k, onclick: function () { show(k); } }, [TITLES[k], ['claim', 'assigned', 'out'].indexOf(k) >= 0 ? h('b', { class: 'mdrv-badge', 'data-mdrv-count': k, text: '0' }) : null]));
    });
    document.querySelector('[data-mdrv-action="menu"]').addEventListener('click', function (e) { m.hidden = !m.hidden; e.currentTarget.setAttribute('aria-expanded', String(!m.hidden)); });
  }
  function webGps() { // browser GPS only outside the app
    if (C.inApp || !navigator.geolocation) return;
    setInterval(function () {
      if (!online() || (S.counts.out + S.counts.assigned) < 1) return;
      navigator.geolocation.getCurrentPosition(function (p) { api('POST', 'location', { source: 'web', lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy, timestamp: Math.floor(p.timestamp / 1000) }).catch(function () {}); }, function () {}, { maximumAge: 30000, timeout: 15000 });
    }, Math.max(1, C.gpsMinutes) * 60000);
  }
  function live() { if (online() && S.screen) refreshCounts(); if (online()) api('GET', 'orders?list=claim').then(function (j) { setCounts(j.counts); setClock(j.clocked_in === null ? 'none' : (j.clocked_in ? 'in' : 'out')); }).catch(function () {}); }
  function route() { var m = /^#\/([a-z]+)(?:\/(\d+))?/.exec(location.hash || ''); var s = m ? m[1] : (C.initial === 'claim_orders' ? 'claim' : (C.initial || 'dashboard')); show(s, m && m[2] ? m[2] : null); }

  window.MdrvPortal = {
    version: 1, screen: function () { return S.screen; }, show: show, refresh: function () { show(S.screen, (location.hash.match(/\/(\d+)$/) || [])[1]); },
    state: function () { return { clockState: S.clock, online: online(), counts: S.counts, outForDelivery: S.counts.out > 0 }; },
    setClockState: function (s) { if (s === 'in' || s === 'out' || s === 'none') setClock(s); },
    on: function (n, f) { (listeners[n] = listeners[n] || []).push(f); }, off: function (n, f) { listeners[n] = (listeners[n] || []).filter(function (x) { return x !== f; }); }
  };
  var P = { C: C, S: S, T: T, h: h, api: api, msg: msg, guard: guard, show: show, emit: emit, setClock: setClock, app: app, navLink: navLink, time: time, NOTSENT: NOTSENT,
    appEvents: APP_EVENTS, appObjects: APP_OBJECTS, on: function (n, f) { (hooks[n] = hooks[n] || []).push(f); } };
  (window.MDRV_PORTAL_ADDONS || []).forEach(function (f) { try { f(P); } catch (e) {} });
  APP_EVENTS.forEach(function (ev) { window.addEventListener(ev, function (e) { window.__mdrvOnline = !(e.detail && e.detail.online === false); setOnlineAttr(); syncTracking(); }); });
  window.addEventListener('online', setOnlineAttr); window.addEventListener('offline', setOnlineAttr);
  window.addEventListener('focus', live); document.addEventListener('visibilitychange', function () { if (!document.hidden) live(); });
  window.addEventListener('hashchange', function () { if (location.hash.replace('#/', '').split('/')[0] !== S.screen) route(); });
  buildMenu(); setOnlineAttr(); route(); webGps(); emit('mdrv:ready', { screen: S.screen });
})();
