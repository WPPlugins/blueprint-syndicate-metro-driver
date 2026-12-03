/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. Customer tracking page: polls every 30 s. */
(function () {
  'use strict';
  var C = window.MDRV_TRK || {}, root = document.getElementById('trk');
  var k = (new URLSearchParams(location.search)).get('k') || '';
  var ORDER = ['received', 'ready', 'assigned', 'on_the_way', 'next', 'almost', 'outside', 'delivered'];
  var LABEL = { received: 'Order received', ready: 'Packed and ready', assigned: 'Driver assigned', on_the_way: 'On the way', next: "You're next", almost: 'Almost there', outside: 'Your driver is outside', delivered: 'Delivered' };
  var map, marker, gmapsLoading = false;
  function h(t, a, kids) { var e = document.createElement(t), x; for (x in (a || {})) { if (x === 'text') e.textContent = a[x]; else if (x === 'class') e.className = a[x]; else if (a[x] !== null && a[x] !== undefined) e.setAttribute(x, a[x]); } (kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); }); return e; }
  function t(iso) { var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }); }
  function render(d) {
    root.innerHTML = '';
    root.appendChild(h('h1', { text: d.label })); root.appendChild(h('p', { class: 'sub', text: 'Order #' + d.order + (d.store ? ' - ' + d.store : '') }));
    if (d.stage === 'cancelled' || d.stage === 'failed') { root.appendChild(h('div', { class: 'card' }, [h('p', { text: d.stage === 'failed' ? 'We could not deliver this order.' : 'This order was cancelled.' })])); }
    else {
      var idx = ORDER.indexOf(d.stage), ol = h('ol', { class: 'steps' });
      ORDER.forEach(function (s, i) { ol.appendChild(h('li', { class: i < idx ? 'done' : (i === idx ? 'done now' : ''), text: LABEL[s] })); });
      root.appendChild(h('div', { class: 'card' }, [ol]));
    }
    if (d.stops_before_text) root.appendChild(h('div', { class: 'card', text: d.stops_before_text }));
    if (d.window) root.appendChild(h('div', { class: 'card' }, [h('b', { text: 'Estimated arrival ' }), t(d.window.from) + ' - ' + t(d.window.to)]));
    if (d.pin) { root.appendChild(h('div', { class: 'card' }, [d.pin.area ? h('p', { text: 'Near ' + d.pin.area }) : null, h('p', { class: 'sub', text: d.pin.band }), h('div', { id: 'map', hidden: d.pin.browser_key ? null : 'hidden' })])); if (d.pin.browser_key) pin(d.pin); }
    if (d.driver) {
      var av = h('div', { class: 'av' }, [d.driver.photo ? h('img', { src: d.driver.photo, alt: '' }) : d.driver.initial]);
      root.appendChild(h('div', { class: 'card drv' }, [av, h('div', {}, [h('b', { text: d.driver.name }), h('div', { class: 'sub', text: [d.driver.vehicle, d.driver.plate].filter(Boolean).join(' - ') })])]));
      if (d.driver.phone) root.appendChild(h('a', { class: 'btn', href: 'tel:' + d.driver.phone, text: d.driver.call_label }));
    }
    if (d.store_phone) root.appendChild(h('a', { class: 'btn', href: 'tel:' + d.store_phone.replace(/[^0-9+]/g, ''), text: 'Call ' + (d.store || 'store') }));
  }
  function pin(p) {
    function go() { var c = { lat: p.lat, lng: p.lng }, el = document.getElementById('map'); if (!el) return; map = new google.maps.Map(el, { center: c, zoom: 15, disableDefaultUI: true, gestureHandling: 'cooperative' }); marker = new google.maps.Marker({ position: c, map: map }); }
    if (window.google && window.google.maps) return go();
    if (gmapsLoading) return; gmapsLoading = true; window.__mdrvT = go; var s = document.createElement('script'); s.async = true; s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(p.browser_key) + '&callback=__mdrvT'; document.head.appendChild(s);
  }
  function load() {
    fetch(C.api + '?k=' + encodeURIComponent(k), { credentials: 'omit', cache: 'no-store' }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (x) { if (!x.ok) { root.innerHTML = ''; root.appendChild(h('h1', { text: "We couldn't find this order" })); return; } render(x.j); }).catch(function () {});
  }
  // No tracking key (bare /tracking/): show the not-found state without calling the API (it 404s on an empty key).
  if (!k) { root.innerHTML = ''; root.appendChild(h('h1', { text: "We couldn't find this order" })); return; }
  load(); setInterval(load, (C.poll || 30) * 1000);
})();
