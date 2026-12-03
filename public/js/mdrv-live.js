/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. Dispatch Live map + Routes panel (wp-admin). */
(function () {
  'use strict';
  var C = window.MdrvLive; if (!C) return;
  var K = window.MdrvLiveCore, cache = null, offset = 0, timers = [], fmt = window.MdrvLiveCore.makeFmt(C.tz), layers = [], map, markers = {}, lines = {}, panel = document.getElementById('mdrv-panel'), showOff = document.getElementById('mdrv-show-off');
  var selected = null;
  var COL = { green: '#0a7d3e', amber: '#d98b00', red: '#b42318', grey: '#8a919c' };
  function h(t, a, kids) { var e = document.createElement(t), x; for (x in (a || {})) { if (x === 'text') e.textContent = a[x]; else if (x === 'class') e.className = a[x]; else e.setAttribute(x, a[x]); } (kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); }); return e; }
  var api = K.makeApi({ root: C.root, nonce: C.nonce, ajax: C.ajax, fetch: function (u, o) { return fetch(u, o); }, onDead: function () { timers.forEach(clearInterval); document.getElementById('mdrv-live-age').textContent = 'Session expired: reload this page'; } });
  function get(p) { return api.call('GET', p); }
  function tm2(ms) { return fmt(ms); }
  function tm(i) { if (!i) return ''; var d = new Date(i); return isNaN(d) ? '' : fmt(d.getTime()); }
  function pinIcon(fill, scale) { return { path: google.maps.SymbolPath.CIRCLE, scale: scale || 11, fillColor: fill, fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2, labelOrigin: new google.maps.Point(0, 0) }; }
  function initMap() { if (!C.hasMap || !window.google || map) return; map = new google.maps.Map(document.getElementById('mdrv-map'), { center: { lat: C.center[0], lng: C.center[1] }, zoom: 11 }); }
  // Planned route: the road path from the server (one Google call per route), or straight lines if there is none. Numbered markers in the driver's colour; delivered stops grey, failed stops marked. The driven path is dotted.
  function drawRoute(d, r) {
    var col = K.routeColor(d.id), path = r.road_line ? K.decodePolyline(r.road_line) : K.routePath(r.stops_left), z = [];
    if (path.length > 1) layers.push(new google.maps.Polyline({ map: map, path: path, strokeColor: col, strokeOpacity: .85, strokeWeight: 3 }));
    (r.stops_left || []).forEach(function (s) { if (s.lat == null) return; var m = new google.maps.Marker({ map: map, position: { lat: +s.lat, lng: +s.lng }, label: { text: String(s.seq), color: '#fff', fontSize: '11px' }, icon: pinIcon(col, 10), title: d.name + ' stop ' + s.seq + ' (order ' + s.number + ')' }); layers.push(m); });
    (r.done || []).forEach(function (s) { if (s.lat == null) return; var bad = s.status === 'failed'; layers.push(new google.maps.Marker({ map: map, position: { lat: +s.lat, lng: +s.lng }, label: { text: bad ? '!' : '\u2713', color: '#fff', fontSize: '11px' }, icon: pinIcon(bad ? COL.red : COL.grey, 8), title: 'Order ' + s.number + (bad ? ' not delivered' : ' delivered') })); });
  }
  function select(id) { selected = id; if (map) map.__fit = false; if (cache) draw(cache.live, cache.routes); }
  function stopCard(s, done) {
    var items = (s.items || []).map(function (i) { return i.qty + ' x ' + i.name; }).join(', ');
    var status = done ? (s.status === 'failed' ? 'Not delivered' : 'Delivered') : (s.eta ? 'ETA ' + tm(s.eta) : '');
    return h('div', { class: 'mdrv-stop' }, [
      h('div', { class: 'mdrv-stop-top' }, [
        done ? null : (s.seq ? h('span', { class: 'mdrv-num', text: String(s.seq) }) : null),
        h('a', { class: 'mdrv-ord', href: s.edit || '#', target: '_blank', rel: 'noopener', text: 'Order #' + s.number }),
        status ? h('span', { class: 'mdrv-chip' + (s.status === 'failed' ? ' bad' : ''), text: status }) : null
      ]),
      s.address ? h('div', { class: 'mdrv-addr', text: s.address }) : null,
      (s.customer || s.phone) ? h('div', { class: 'mdrv-who' }, [s.customer || '', s.phone ? h('a', { href: 'tel:' + s.phone, text: s.phone }) : null]) : null,
      items ? h('div', { class: 'mdrv-items', text: items }) : null,
      (s.total || s.pay) ? h('div', { class: 'mdrv-money', text: [s.total, s.pay].filter(Boolean).join(' - ') }) : null,
      s.note ? h('div', { class: 'mdrv-note', text: 'Note: ' + s.note }) : null
    ]);
  }
  function detail(r) {
    var out = [];
    (r.stops_left || []).forEach(function (s) { out.push(stopCard(s)); });
    if ((r.assigned_orders || []).length) { out.push(h('h4', { text: 'Assigned, not out yet' })); r.assigned_orders.forEach(function (s) { out.push(stopCard(s, false)); }); }
    if ((r.done || []).length) { out.push(h('h4', { text: 'Finished on this route' })); r.done.forEach(function (s) { out.push(stopCard(s, true)); }); }
    if (!out.length) out.push(h('div', { text: 'No orders right now.' }));
    return h('div', { class: 'mdrv-detail' }, out);
  }
  function draw(live, routes) {
    cache = { live: live, routes: routes }; initMap(); var keepScroll = panel.scrollTop; panel.innerHTML = ''; layers.forEach(function (l) { l.setMap(null); }); layers = []; var nowMs = Date.now() + offset; /* the server clock, not the browser's */ var bounds = window.google && google.maps ? new google.maps.LatLngBounds() : null, any = false;
    var byId = {}; (routes.routes || []).forEach(function (r) { byId[r.id] = r; });
    (routes.routes || []).forEach(function (r) { if (r.finished_banner) panel.appendChild(h('div', { class: 'mdrv-banner', text: r.finished_banner })); });
    if (selected !== null && !live.drivers.some(function (x) { return x.id === selected; })) selected = null;
    if (selected !== null) { var back = h('button', { type: 'button', class: 'button mdrv-all', text: 'All drivers' }); back.addEventListener('click', function () { select(null); }); panel.appendChild(back); }
    live.drivers.forEach(function (d) {
      if (selected !== null && selected !== d.id) { if (markers[d.id]) { markers[d.id].setMap(null); delete markers[d.id]; } if (lines[d.id]) { lines[d.id].setMap(null); delete lines[d.id]; } return; }
      if (d.off_shift && !showOff.checked) { if (markers[d.id]) { markers[d.id].setMap(null); delete markers[d.id]; } return; }
      var bs = null, r = byId[d.id], kids = [h('small', { text: [[d.vehicle, d.plate].filter(Boolean).join(' '), d.clocked_in === null ? '' : (d.clocked_in ? 'Clocked in' : 'Clocked out')].filter(Boolean).join(' - ') })];
      var isSel = selected === d.id, summary = d.orders.length ? d.orders.length + (d.orders.length === 1 ? ' stop' : ' stops') + (d.orders[0].eta ? ', next ETA ' + tm(d.orders[0].eta) : '') + (r && r.finish ? ', done ' + tm(r.finish) : '') : (d.held ? d.held + ' held' : 'No stops');
      kids.push(h('div', { class: 'mdrv-sum', text: summary }));
      kids.push(h('div', { class: 'mdrv-ping', text: d.fix ? K.fixLine(d.fix, (window.MdrvLive || {}).units) : 'No location yet' }));
      if (d.final_approach) kids.push(h('div', { text: d.final_approach }));
      d.alerts.forEach(function (a) { kids.push(h('div', { class: 'mdrv-al', text: a })); });
      if (r) {
        if (isSel && r.reordered) kids.push(h('div', { text: r.reordered }));
        if (isSel && r.route_min != null) kids.push(h('div', { class: 'mdrv-sum', text: 'Route ' + r.route_min + ' min by ' + r.mode }));
        bs = K.backState(r.back, nowMs); if (bs) kids.push(h('div', { class: 'mdrv-back' + (bs.red ? ' late' : ''), text: bs.text }));
        if (r.flags && r.flags.length) kids.push(h('div', { class: 'mdrv-al', text: r.flags.join(', ').replace(/_/g, ' ') }));
      }
      if (selected === d.id) kids.push(r ? detail(r) : h('div', { text: 'No orders right now.' }));
      var card = h('div', { class: 'mdrv-d mdrv-pick ' + d.color, role: 'button', tabindex: '0', 'aria-pressed': selected === d.id ? 'true' : 'false' }, [h('h3', {}, [h('span', { class: 'mdrv-sw', style: 'background:' + K.routeColor(d.id) }), d.name])].concat(kids));
      (function (id) { function pick(ev) { if (ev && ev.target && ev.target.tagName === 'A') return; if (selected !== id) select(id); } card.addEventListener('click', pick); card.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') pick(ev); }); })(d.id);
      panel.appendChild(card);
      if (map && r) { drawRoute(d, r); if (selected === d.id) (r.stops_left || []).forEach(function (s) { if (s.lat != null) { any = true; bounds.extend({ lat: +s.lat, lng: +s.lng }); } }); }
      if (map && d.fix) {
        var pos = { lat: d.fix.lat, lng: d.fix.lng }; any = true; bounds.extend(pos);
        if (!markers[d.id]) markers[d.id] = new google.maps.Marker({ map: map, title: d.name });
        markers[d.id].setPosition(pos); markers[d.id].setLabel(d.initial);
        markers[d.id].setIcon({ path: google.maps.SymbolPath.CIRCLE, scale: 12, fillColor: bs && bs.red ? COL.red : COL[d.color], fillOpacity: 1, strokeColor: bs && bs.red ? COL.red : K.routeColor(d.id), strokeWeight: 3, labelOrigin: new google.maps.Point(0, 0) });
        markers[d.id].setTitle(d.name + ' - last ping ' + K.ageText(d.fix.age_s) + (bs ? ' - ' + bs.text : ''));
        if (lines[d.id]) lines[d.id].setMap(null);
        if (d.trail.length > 1) lines[d.id] = new google.maps.Polyline({ map: map, path: d.trail.map(function (p) { return { lat: p[0], lng: p[1] }; }), strokeOpacity: 0, icons: [{ icon: { path: 'M 0,-1 0,1', strokeColor: '#111827', strokeOpacity: .9, strokeWeight: 3, scale: 2 }, offset: '0', repeat: '11px' }], title: 'Path driven' });
      }
    });
    if (!live.drivers.length) panel.appendChild(h('p', { text: 'No active drivers.' }));
    panel.scrollTop = keepScroll;
    if (map && any && !map.__fit) { map.fitBounds(bounds, 60); map.__fit = true; google.maps.event.addListenerOnce(map, 'idle', function () { if (map.getZoom() > 14) map.setZoom(14); }); }
    document.getElementById('mdrv-live-age').textContent = 'Updated ' + fmt(Date.now() + offset); // site zone, server clock
  }
  function tick() { Promise.all([get('dispatch/live'), get('route/dispatch')]).then(function (a) { offset = a[1].server_ts ? a[1].server_ts * 1000 - Date.now() : 0; draw(a[0], a[1]); }).catch(function (e) { if (!(e && e.dead)) document.getElementById('mdrv-live-age').textContent = 'Could not refresh'; }); }
  showOff.addEventListener('change', tick); tick(); timers.push(setInterval(tick, (C.refresh || 12) * 1000));
  timers.push(setInterval(function () { if (cache) draw(cache.live, cache.routes); }, 15000)); // countdowns tick between refreshes, from stored times only
})();
