<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Pontos de Interesse</h1>
      <p class="page-subtitle">Gerir POIs com localização no OpenStreetMap</p>
    </div>
    <button type="button" class="btn btn-primary btn-new-user" id="btn-novo"><i class="fas fa-plus me-1"></i> Novo</button>
  </div>
  <div class="filters-section">
    <div class="filter-row">
      <div class="filter-group"><label class="filter-label">Pesquisar</label><input class="filter-input" id="f-q" placeholder="Nome, morada, email"></div>
      <div class="filter-group"><label class="filter-label">Status</label><select class="filter-select" id="f-status"></select></div>
      <div class="filter-group only-super"><label class="filter-label">Município</label><select class="filter-select" id="f-municipio"></select></div>
      <div class="filter-group"><label class="filter-label">Categoria</label><select class="filter-select" id="f-categoria"></select></div>
      <div class="filter-actions"><button class="btn btn-primary btn-sm" id="btn-filtrar">Aplicar</button></div>
    </div>
  </div>
  <div class="table-section"><table class="data-table"><thead><tr>
    <th>ID</th><th>Nome</th><th>Localização</th><th>Categoria</th><th>Status</th><th>Ações</th>
  </tr></thead><tbody id="tbody"></tbody></table></div>
  <div id="pager"></div>
</div>

<div class="offcanvas offcanvas-end wide-canvas" tabindex="-1" id="formCanvas">
  <div class="offcanvas-header">
    <h5 id="formTitle">Ponto de Interesse</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="form">
      <input type="hidden" id="f-id">
      <div class="mb-2"><label class="form-label">Nome *</label><input class="form-control" id="f-nome" required placeholder="Ex.: Miradouro da Senhora do Monte"></div>
      <div class="mb-2"><label class="form-label">Morada</label><input class="form-control" id="f-morada" placeholder="Rua, número, código postal"></div>
      <div class="mb-2 only-super"><label class="form-label">Município</label><select class="form-select" id="f-municipio-id"></select></div>
      <div class="mb-2"><label class="form-label">Categoria</label><select class="form-select" id="f-categoria-id"></select></div>
      <div class="mb-2"><label class="form-label">Status</label><select class="form-select" id="f-status-id"></select></div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Telefone</label><input class="form-control" id="f-telefone"></div>
        <div class="col-6"><label class="form-label">Email</label><input class="form-control" id="f-email" type="email" placeholder="contacto@exemplo.pt"></div>
      </div>

      <div class="mb-2">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <label class="form-label mb-0">Localização no mapa</label>
          <a href="#" class="small" id="btn-open-osm" target="_blank" rel="noopener">Abrir no OpenStreetMap</a>
        </div>
        <div id="poi-form-map" class="poi-map"></div>
        <p class="map-hint">Clique no mapa ou arraste o marcador para definir a posição.</p>
        <div class="coord-row mt-2">
          <div><label class="form-label">Latitude</label><input class="form-control" id="f-lat" step="any" placeholder="38.7223"></div>
          <div><label class="form-label">Longitude</label><input class="form-control" id="f-lng" step="any" placeholder="-9.1393"></div>
        </div>
      </div>

      <button class="btn btn-primary w-100" type="submit">Guardar</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
let page = 1, canvas, isSuper = true, mapPicker = null, defaultStatusId = '16';

document.addEventListener('DOMContentLoaded', async function () {
  const admin = await AdminApp.requireAuth();
  isSuper = admin.role === 'super_admin';
  canvas = new bootstrap.Offcanvas('#formCanvas');
  AdminApp.maskPhoneInput(document.getElementById('f-telefone'));

  const [status, mun, cat] = await Promise.all([
    AdminApi.get('/meta/status?categoria=Estabelecimento'),
    AdminApi.get('/meta/municipios'),
    AdminApi.get('/meta/categorias?tipo=ponto_interesse'),
  ]);
  fill('f-status', status.data, true);
  fill('f-status-id', status.data, false);
  fill('f-municipio', mun.data, true);
  fill('f-municipio-id', mun.data, true);
  fill('f-categoria', cat.data, true);
  fill('f-categoria-id', cat.data, true);

  const aprovado = (status.data || []).find(s => /aprov/i.test(s.nome_status || ''));
  if (aprovado) defaultStatusId = String(aprovado.id);

  document.getElementById('btn-filtrar').onclick = () => { page = 1; load(); };
  document.getElementById('btn-novo').onclick = () => openForm();
  document.getElementById('form').onsubmit = save;
  document.getElementById('f-lat').addEventListener('change', syncMapFromInputs);
  document.getElementById('f-lng').addEventListener('change', syncMapFromInputs);
  document.getElementById('formCanvas').addEventListener('shown.bs.offcanvas', () => {
    if (mapPicker) mapPicker.invalidate();
  });
  load();
});

function fill(id, rows, empty) {
  const el = document.getElementById(id); if (!el) return;
  el.innerHTML = (empty ? '<option value="">Todos</option>' : '') + (rows || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome || r.nome_status)}</option>`).join('');
}

function hasCoords(r) {
  return r && r.latitude != null && r.longitude != null && r.latitude !== '' && r.longitude !== '';
}

async function load() {
  const params = {
    page, per_page: 20,
    q: document.getElementById('f-q').value.trim(),
    status_id: document.getElementById('f-status').value,
    categoria: document.getElementById('f-categoria').value,
  };
  if (isSuper) params.municipio = document.getElementById('f-municipio').value;
  const res = await AdminApi.get('/pontos-interesse' + AdminApp.qs(params));
  document.getElementById('tbody').innerHTML = (res.data || []).map(r => {
    const loc = hasCoords(r)
      ? `<a href="${AdminApp.osmUrl(r.latitude, r.longitude)}" target="_blank" rel="noopener" class="btn-action is-info" title="Ver no mapa"><i class="fas fa-map-marker-alt"></i><span>Mapa</span></a>`
      : '<span class="item-meta">Sem coordenadas</span>';
    return `<tr>
      <td>${r.id}</td>
      <td><div class="cell-stack"><span class="cell-title">${AdminApp.esc(r.nome)}</span><span class="item-meta">${AdminApp.esc(r.morada || '—')}</span></div></td>
      <td><div class="cell-stack"><span>${AdminApp.esc(r.municipio_nome || '—')}</span><div class="mt-1">${loc}</div></div></td>
      <td>${AdminApp.esc(r.categoria_nome || '—')}</td>
      <td>${AdminApp.statusBadge(r.status_nome, r.status_id)}</td>
      <td class="actions-cell"><div class="action-btns">
        <button class="btn-action is-outline" title="Editar" data-row='${JSON.stringify(r).replace(/'/g, '&#39;')}' onclick="openForm(JSON.parse(this.dataset.row))"><i class="fas fa-pen"></i></button>
        <button class="btn-action is-danger" title="Apagar" onclick="removeItem(${r.id})"><i class="fas fa-trash"></i></button>
      </div></td>
    </tr>`;
  }).join('') || '<tr><td colspan="6" class="text-muted">Sem resultados</td></tr>';
  AdminApp.renderPagination(document.getElementById('pager'), res.pagination, p => { page = p; load(); });
}

function openForm(row) {
  document.getElementById('formTitle').textContent = row && row.id ? 'Editar POI' : 'Novo POI';
  document.getElementById('f-id').value = row && row.id ? row.id : '';
  document.getElementById('f-nome').value = row?.nome || '';
  document.getElementById('f-morada').value = row?.morada || '';
  document.getElementById('f-municipio-id').value = row?.municipio || '';
  document.getElementById('f-categoria-id').value = row?.categoria || '';
  document.getElementById('f-status-id').value = row?.status_id || defaultStatusId;
  document.getElementById('f-telefone').value = row?.telefone || '';
  document.getElementById('f-email').value = row?.email || '';

  const lat = hasCoords(row) ? row.latitude : AdminApp.DEFAULT_MAP.lat;
  const lng = hasCoords(row) ? row.longitude : AdminApp.DEFAULT_MAP.lng;
  document.getElementById('f-lat').value = hasCoords(row) ? row.latitude : '';
  document.getElementById('f-lng').value = hasCoords(row) ? row.longitude : '';
  updateOsmLink(lat, lng);

  mapPicker = AdminApp.createMapPicker('poi-form-map', {
    lat: hasCoords(row) ? row.latitude : AdminApp.DEFAULT_MAP.lat,
    lng: hasCoords(row) ? row.longitude : AdminApp.DEFAULT_MAP.lng,
    editable: true,
    showDefaultMarker: true,
    onChange: function (la, ln) {
      document.getElementById('f-lat').value = la.toFixed(6);
      document.getElementById('f-lng').value = ln.toFixed(6);
      updateOsmLink(la, ln);
    }
  });
  canvas.show();
}

function syncMapFromInputs() {
  const la = parseFloat(document.getElementById('f-lat').value);
  const ln = parseFloat(document.getElementById('f-lng').value);
  if (isNaN(la) || isNaN(ln) || !mapPicker) return;
  mapPicker.set(la, ln);
  updateOsmLink(la, ln);
}

function updateOsmLink(lat, lng) {
  const a = document.getElementById('btn-open-osm');
  a.href = AdminApp.osmUrl(lat, lng);
}

async function save(e) {
  e.preventDefault();
  const id = document.getElementById('f-id').value;
  const lat = document.getElementById('f-lat').value.trim();
  const lng = document.getElementById('f-lng').value.trim();
  const body = {
    nome: document.getElementById('f-nome').value.trim(),
    morada: document.getElementById('f-morada').value.trim(),
    municipio: document.getElementById('f-municipio-id').value || null,
    categoria: document.getElementById('f-categoria-id').value || null,
    status_id: document.getElementById('f-status-id').value || defaultStatusId,
    telefone: AdminApp.unmaskPhone(document.getElementById('f-telefone').value),
    email: document.getElementById('f-email').value.trim(),
    latitude: lat === '' ? null : lat,
    longitude: lng === '' ? null : lng,
  };
  try {
    await AdminApp.withFeedback(async () => {
      if (id) await AdminApi.put('/pontos-interesse/' + id, body);
      else await AdminApi.post('/pontos-interesse', body);
    }, { loading: 'A guardar…', success: id ? 'POI atualizado' : 'POI criado' });
    canvas.hide();
    load();
  } catch (err) {}
}

async function removeItem(id) {
  const ok = await AdminApp.confirmDelete('o POI #' + id);
  if (!ok) return;
  try {
    await AdminApp.withFeedback(() => AdminApi.del('/pontos-interesse/' + id), {
      loading: 'A eliminar…', success: 'POI eliminado'
    });
    load();
  } catch (err) {}
}
</script>
</body></html>
