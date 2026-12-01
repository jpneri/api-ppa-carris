window.AdminApp = (function () {
  var DEFAULT_MAP = { lat: 38.7223, lng: -9.1393, zoom: 12 };
  var logoutWired = false;

  function wireLogout() {
    if (logoutWired) return;
    logoutWired = true;
    document.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('#btn-logout') : null;
      if (!btn) return;
      e.preventDefault();
      e.stopPropagation();
      doLogout();
    });
  }

  async function doLogout() {
    var ok = await askConfirm({
      icon: 'question',
      title: 'Terminar sessão?',
      text: 'Vai sair do painel administrativo.',
      confirmText: 'Sair',
      cancelText: 'Cancelar'
    });
    if (!ok) return;
    // Não bloquear no pedido à API — limpa sessão e sai sempre
    try { AdminApi.logout(); } catch (e) {}
    AdminApi.clearAuth();
    location.href = ((window.PPA_ADMIN && window.PPA_ADMIN.basePath) || '') + '/admin/login';
  }

  async function requireAuth() {
    wireLogout();
    if (!AdminApi.getToken()) {
      location.href = ((window.PPA_ADMIN && window.PPA_ADMIN.basePath) || '') + '/admin/login';
      throw new Error('not authenticated');
    }
    let admin = AdminApi.getAdmin();
    try {
      const me = await AdminApi.me();
      admin = me.admin;
      AdminApi.setAdmin(admin);
    } catch (e) {
      throw e;
    }
    applyRoleUI(admin);
    const label = document.getElementById('admin-user-label');
    if (label) {
      label.textContent = admin.email || admin.role || '';
    }
    const nameEl = document.getElementById('admin-user-name');
    if (nameEl) {
      nameEl.textContent = admin.nome || 'Admin';
    }
    return admin;
  }

  function applyRoleUI(admin) {
    const isSuper = admin && admin.role === 'super_admin';
    document.querySelectorAll('.only-super').forEach(function (el) {
      el.style.display = isSuper ? '' : 'none';
    });
  }

  function qs(params) {
    const p = new URLSearchParams();
    Object.keys(params || {}).forEach(function (k) {
      if (params[k] !== '' && params[k] !== null && params[k] !== undefined) p.set(k, params[k]);
    });
    const s = p.toString();
    return s ? ('?' + s) : '';
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function renderPagination(el, pagination, onPage) {
    if (!el || !pagination) return;
    const totalPages = pagination.total_pages || 1;
    const page = pagination.page || 1;
    el.innerHTML = `
      <div class="pagination-section d-flex justify-content-between align-items-center mt-3">
        <div class="pagination-info text-muted small">Total: ${pagination.total || 0}</div>
        <div class="pagination-controls">
          <button class="page-btn btn btn-sm btn-light" data-p="${page - 1}" ${page <= 1 ? 'disabled' : ''}>&lt;</button>
          <span class="mx-2 small">${page} / ${totalPages}</span>
          <button class="page-btn btn btn-sm btn-light" data-p="${page + 1}" ${page >= totalPages ? 'disabled' : ''}>&gt;</button>
        </div>
      </div>`;
    el.querySelectorAll('[data-p]').forEach(function (b) {
      b.addEventListener('click', function () {
        const p = parseInt(b.getAttribute('data-p'), 10);
        if (p >= 1 && p <= totalPages) onPage(p);
      });
    });
  }

  function badge(text, ok) {
    const cls = ok === true ? 'status-active' : (ok === false ? 'status-inactive' : 'status-neutral');
    return `<span class="status-badge ${cls}">${esc(text || '—')}</span>`;
  }

  function statusBadge(name, id) {
    const n = String(name || '').toLowerCase();
    let cls = 'status-neutral';
    if (id == 10 || id == 16 || /aprov|ativo|sim/.test(n)) cls = 'status-active';
    else if (id == 9 || /an[aá]lise|pendente/.test(n)) cls = 'status-warn';
    else if (id == 11 || /reprov|inativ|rejeit/.test(n)) cls = 'status-inactive';
    return `<span class="status-badge ${cls}">${esc(name || '—')}</span>`;
  }

  function actionBtn(opts) {
    return `<button type="button" class="btn-action ${opts.cls || ''}" title="${esc(opts.title || '')}" onclick="${opts.onclick}">
      <i class="${opts.icon}"></i>${opts.label ? `<span>${esc(opts.label)}</span>` : ''}
    </button>`;
  }

  function maskPhoneInput(el) {
    if (!el || el.dataset.masked) return;
    el.dataset.masked = '1';
    el.setAttribute('placeholder', el.getAttribute('placeholder') || '9XX XXX XXX');
    el.setAttribute('inputmode', 'tel');
    el.addEventListener('input', function () {
      var digits = el.value.replace(/\D/g, '').slice(0, 9);
      if (digits.length > 6) el.value = digits.replace(/(\d{3})(\d{3})(\d{0,3})/, '$1 $2 $3').trim();
      else if (digits.length > 3) el.value = digits.replace(/(\d{3})(\d{0,3})/, '$1 $2').trim();
      else el.value = digits;
    });
  }

  function unmaskPhone(v) {
    return String(v || '').replace(/\D/g, '');
  }

  function osmUrl(lat, lng, zoom) {
    zoom = zoom || 17;
    return 'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=' + zoom + '/' + lat + '/' + lng;
  }

  function createMapPicker(containerId, options) {
    options = options || {};
    var el = document.getElementById(containerId);
    if (!el || typeof L === 'undefined') return null;

    var lat = parseFloat(options.lat);
    var lng = parseFloat(options.lng);
    var hasCoords = !isNaN(lat) && !isNaN(lng);
    if (!hasCoords) {
      lat = DEFAULT_MAP.lat;
      lng = DEFAULT_MAP.lng;
    }

    if (el._ppaMap) {
      el._ppaMap.remove();
      el._ppaMap = null;
      el._ppaMarker = null;
    }

    var map = L.map(el, { scrollWheelZoom: true }).setView([lat, lng], hasCoords ? 16 : (options.zoom || DEFAULT_MAP.zoom));
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    var marker = null;
    function setMarker(la, ln, silent) {
      lat = la; lng = ln;
      if (!marker) {
        marker = L.marker([la, ln], { draggable: !!options.editable }).addTo(map);
        if (options.editable) {
          marker.on('dragend', function () {
            var p = marker.getLatLng();
            setMarker(p.lat, p.lng, false);
          });
        }
      } else {
        marker.setLatLng([la, ln]);
      }
      map.setView([la, ln], map.getZoom());
      if (!silent && typeof options.onChange === 'function') {
        options.onChange(la, ln);
      }
      el._ppaMarker = marker;
    }

    if (hasCoords || options.showDefaultMarker) {
      setMarker(lat, lng, true);
    }

    if (options.editable) {
      map.on('click', function (e) {
        setMarker(e.latlng.lat, e.latlng.lng, false);
      });
    }

    setTimeout(function () { map.invalidateSize(); }, 200);
    el._ppaMap = map;

    return {
      map: map,
      set: function (la, ln) { setMarker(parseFloat(la), parseFloat(ln), true); },
      get: function () { return { lat: lat, lng: lng }; },
      invalidate: function () { setTimeout(function () { map.invalidateSize(); }, 150); }
    };
  }

  function chartColors() {
    return ['#337ab7', '#5cb85c', '#f0ad4e', '#d9534f', '#5bc0de', '#777', '#9b59b6', '#1abc9c'];
  }

  function renderDonut(el, labels, series, title) {
    if (!el || typeof ApexCharts === 'undefined') return null;
    el.innerHTML = '';
    var chart = new ApexCharts(el, {
      chart: { type: 'donut', height: 280, fontFamily: 'inherit' },
      labels: labels,
      series: series.map(Number),
      colors: chartColors(),
      title: title ? { text: title, style: { fontSize: '14px', fontWeight: 600 } } : undefined,
      legend: { position: 'bottom' },
      dataLabels: { enabled: true },
      plotOptions: { pie: { donut: { size: '62%' } } }
    });
    chart.render();
    return chart;
  }

  function renderBar(el, categories, series, title) {
    if (!el || typeof ApexCharts === 'undefined') return null;
    el.innerHTML = '';
    var chart = new ApexCharts(el, {
      chart: { type: 'bar', height: 280, fontFamily: 'inherit', toolbar: { show: false } },
      series: [{ name: series.name || 'Total', data: series.data.map(Number) }],
      xaxis: { categories: categories },
      colors: ['#337ab7'],
      title: title ? { text: title, style: { fontSize: '14px', fontWeight: 600 } } : undefined,
      plotOptions: { bar: { borderRadius: 4, columnWidth: '45%' } },
      dataLabels: { enabled: false },
      grid: { strokeDashArray: 4 }
    });
    chart.render();
    return chart;
  }

  function statCard(label, value, icon, tone) {
    return `<div class="col-sm-6 col-xl-3 mb-3">
      <div class="stat-card tone-${tone || 'blue'}">
        <div class="stat-card-icon"><i class="${icon || 'fas fa-chart-line'}"></i></div>
        <div class="stat-card-body">
          <div class="stat-card-label">${esc(label)}</div>
          <div class="stat-card-value">${value == null ? 0 : value}</div>
        </div>
      </div>
    </div>`;
  }

  var SWAL_DEFAULTS = {
    confirmButtonColor: '#337ab7',
    cancelButtonColor: '#6c757d',
    buttonsStyling: true,
    reverseButtons: true,
    customClass: { popup: 'ppa-swal' }
  };

  function hasSwal() {
    return typeof Swal !== 'undefined';
  }

  function toast(message, icon) {
    if (!hasSwal()) return;
    Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      toast: true,
      position: 'top-end',
      icon: icon || 'success',
      title: message,
      showConfirmButton: false,
      timer: 2200,
      timerProgressBar: true
    }));
  }

  function success(title, text) {
    if (!hasSwal()) return Promise.resolve();
    return Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      icon: 'success',
      title: title || 'Sucesso',
      text: text || '',
      timer: 1800,
      showConfirmButton: false
    }));
  }

  function error(title, text) {
    if (!hasSwal()) {
      window.alert((title || 'Erro') + (text ? '\n' + text : ''));
      return Promise.resolve();
    }
    return Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      icon: 'error',
      title: title || 'Erro',
      text: text || 'Ocorreu um problema.',
      confirmButtonText: 'OK'
    }));
  }

  function warning(title, text) {
    if (!hasSwal()) {
      window.alert((title || 'Atenção') + (text ? '\n' + text : ''));
      return Promise.resolve();
    }
    return Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      icon: 'warning',
      title: title || 'Atenção',
      text: text || '',
      confirmButtonText: 'OK'
    }));
  }

  function info(title, text) {
    if (!hasSwal()) {
      window.alert((title || '') + (text ? '\n' + text : ''));
      return Promise.resolve();
    }
    return Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      icon: 'info',
      title: title || '',
      text: text || '',
      confirmButtonText: 'OK'
    }));
  }

  function askConfirm(opts) {
    opts = opts || {};
    if (!hasSwal()) {
      return Promise.resolve(window.confirm(opts.text || opts.title || 'Confirmar?'));
    }
    return Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      icon: opts.icon || 'question',
      title: opts.title || 'Confirmar',
      text: opts.text || '',
      showCancelButton: true,
      focusCancel: true,
      confirmButtonText: opts.confirmText || 'Confirmar',
      cancelButtonText: opts.cancelText || 'Cancelar',
      confirmButtonColor: opts.danger ? '#c5221f' : SWAL_DEFAULTS.confirmButtonColor
    })).then(function (res) {
      return !!(res && (res.isConfirmed || res.value === true));
    });
  }

  function confirmDelete(itemLabel) {
    return askConfirm({
      icon: 'warning',
      title: 'Eliminar?',
      text: itemLabel
        ? ('Vai eliminar ' + itemLabel + '. Esta ação não pode ser anulada.')
        : 'Esta ação não pode ser anulada.',
      confirmText: 'Eliminar',
      cancelText: 'Cancelar',
      danger: true
    });
  }

  function loading(title) {
    if (!hasSwal()) return;
    Swal.fire(Object.assign({}, SWAL_DEFAULTS, {
      title: title || 'A processar…',
      allowOutsideClick: false,
      allowEscapeKey: false,
      showConfirmButton: false,
      didOpen: function () { Swal.showLoading(); }
    }));
  }

  function close() {
    if (hasSwal()) Swal.close();
  }

  async function withFeedback(action, messages) {
    messages = messages || {};
    try {
      loading(messages.loading || 'A processar…');
      var result = await action();
      close();
      if (messages.success !== false) {
        toast(messages.success || 'Operação concluída', 'success');
      }
      return result;
    } catch (err) {
      close();
      await error(messages.errorTitle || 'Operação falhou', (err && err.message) || 'Tente novamente.');
      throw err;
    }
  }

  return {
    requireAuth, applyRoleUI, qs, esc, renderPagination, badge, statusBadge,
    actionBtn, maskPhoneInput, unmaskPhone, osmUrl, createMapPicker,
    renderDonut, renderBar, statCard, DEFAULT_MAP,
    toast, success, error, warning, info,
    confirm: askConfirm, askConfirm, confirmDelete, loading, close, withFeedback,
    wireLogout, doLogout
  };
})();

// Logout disponível mesmo se requireAuth falhar a meio
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', function () { AdminApp.wireLogout(); });
} else {
  AdminApp.wireLogout();
}
