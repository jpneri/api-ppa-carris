<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Estabelecimentos</h1>
      <p class="page-subtitle">Locais comerciais do Passa Por Aqui</p>
    </div>
    <button type="button" class="btn btn-primary btn-new-user" id="btn-novo"><i class="fas fa-plus me-1"></i> Novo</button>
  </div>
  <div class="filters-section">
    <div class="filter-row">
      <div class="filter-group"><label class="filter-label">Pesquisar</label><input class="filter-input" id="f-q" placeholder="Nome, morada, email"></div>
      <div class="filter-group"><label class="filter-label">Status</label><select class="filter-select" id="f-status"></select></div>
      <div class="filter-group"><label class="filter-label">Município</label><select class="filter-select" id="f-municipio"></select></div>
      <div class="filter-group"><label class="filter-label">Tem gerente</label><select class="filter-select" id="f-gerente"><option value="">Todos</option><option value="1">Sim</option><option value="0">Não</option></select></div>
      <div class="filter-actions"><button class="btn btn-primary btn-sm" id="btn-filtrar">Aplicar</button></div>
    </div>
  </div>
  <div class="table-section"><table class="data-table"><thead><tr>
    <th>ID</th><th>Nome</th><th>Município</th><th>Status</th><th>Gerente</th><th>Ações</th>
  </tr></thead><tbody id="tbody"></tbody></table></div>
  <div id="pager"></div>
</div>
<div class="offcanvas offcanvas-end wide-canvas" tabindex="-1" id="formCanvas">
  <div class="offcanvas-header"><h5 class="offcanvas-title" id="formTitle">Estabelecimento</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
  <div class="offcanvas-body">
    <form id="form">
      <input type="hidden" id="f-id">
      <div class="mb-2"><label class="form-label">Nome *</label><input class="form-control" id="f-nome" required placeholder="Nome do estabelecimento"></div>
      <div class="mb-2"><label class="form-label">Morada</label><input class="form-control" id="f-morada" placeholder="Rua, número, código postal"></div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Email</label><input class="form-control" id="f-email" type="email" placeholder="contacto@exemplo.pt"></div>
        <div class="col-6"><label class="form-label">Telefone</label><input class="form-control" id="f-telefone"></div>
      </div>
      <div class="mb-2"><label class="form-label">Município</label><select class="form-select" id="f-municipio-id"></select></div>
      <div class="mb-2"><label class="form-label">Categoria</label><select class="form-select" id="f-categoria-id"></select></div>
      <div class="mb-2"><label class="form-label">Status</label><select class="form-select" id="f-status-id"></select></div>
      <div class="mb-2"><label class="form-label">Descrição</label><textarea class="form-control" id="f-descricao" rows="3" placeholder="Breve descrição"></textarea></div>
      <div class="mb-2">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <label class="form-label mb-0">Localização</label>
          <a href="#" class="small" id="btn-open-osm" target="_blank" rel="noopener">Abrir no OpenStreetMap</a>
        </div>
        <div id="estab-form-map" class="poi-map"></div>
        <p class="map-hint">Clique no mapa ou arraste o marcador.</p>
        <div class="coord-row mt-2">
          <div><label class="form-label">Latitude</label><input class="form-control" id="f-lat" step="any"></div>
          <div><label class="form-label">Longitude</label><input class="form-control" id="f-lng" step="any"></div>
        </div>
      </div>
      <button class="btn btn-primary w-100" type="submit">Guardar</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
let page = 1, canvas, mapPicker = null, defaultStatusId = '16';
document.addEventListener('DOMContentLoaded', async function () {
  await AdminApp.requireAuth();
  canvas = new bootstrap.Offcanvas('#formCanvas');
  AdminApp.maskPhoneInput(document.getElementById('f-telefone'));
  const [status, mun, cat] = await Promise.all([
    AdminApi.get('/meta/status?categoria=Estabelecimento'),
    AdminApi.get('/meta/municipios'),
    AdminApi.get('/meta/categorias?tipo=estabelecimento'),
  ]);
  fillSelect('f-status', status.data, true);
  fillSelect('f-municipio', mun.data, true);
  fillSelect('f-status-id', status.data, false);
  fillSelect('f-municipio-id', mun.data, true);
  fillSelect('f-categoria-id', cat.data, true);
  const aprovado = (status.data || []).find(s => /aprov/i.test(s.nome_status || ''));
  if (aprovado) defaultStatusId = String(aprovado.id);
  document.getElementById('btn-filtrar').onclick = () => { page = 1; load(); };
  document.getElementById('btn-novo').onclick = () => openForm();
  document.getElementById('form').onsubmit = save;
  document.getElementById('f-lat').addEventListener('change', syncMapFromInputs);
  document.getElementById('f-lng').addEventListener('change', syncMapFromInputs);
  document.getElementById('formCanvas').addEventListener('shown.bs.offcanvas', () => { if (mapPicker) mapPicker.invalidate(); });
  load();
});
function fillSelect(id, rows, empty) {
  const el = document.getElementById(id);
  el.innerHTML = (empty ? '<option value="">Todos</option>' : '') + (rows || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome || r.nome_status)}</option>`).join('');
}
function hasCoords(r) {
  return r && r.latitude != null && r.longitude != null && r.latitude !== '' && r.longitude !== '';
}
async function load() {
  const q = AdminApp.qs({
    page, per_page: 20,
    q: document.getElementById('f-q').value.trim(),
    status_id: document.getElementById('f-status').value,
    municipio_id: document.getElementById('f-municipio').value,
    tem_gerente: document.getElementById('f-gerente').value,
  });
  const res = await AdminApi.get('/estabelecimentos' + q);
  document.getElementById('tbody').innerHTML = (res.data || []).map(r => `<tr>
    <td>${r.id}</td>
    <td><div class="cell-stack"><span class="cell-title">${AdminApp.esc(r.nome)}</span><span class="item-meta">${AdminApp.esc(r.morada || '')}</span></div></td>
    <td>${AdminApp.esc(r.municipio_nome || '—')}</td>
    <td>${AdminApp.statusBadge(r.status_nome, r.status_id)}</td>
    <td><div class="cell-stack"><span>${AdminApp.esc(r.gerente_nome || '—')}</span><span>${r.gerente_status_nome ? AdminApp.statusBadge(r.gerente_status_nome, r.gerente_status_id) : ''}</span></div></td>
    <td class="actions-cell"><div class="action-btns">
      ${hasCoords(r) ? `<a class="btn-action is-info" title="Mapa" href="${AdminApp.osmUrl(r.latitude, r.longitude)}" target="_blank" rel="noopener"><i class="fas fa-map-marker-alt"></i></a>` : ''}
      <button class="btn-action is-outline" title="Editar" onclick='openForm(${JSON.stringify(r).replace(/'/g, '&#39;')})'><i class="fas fa-pen"></i></button>
      <button class="btn-action is-danger" title="Apagar" onclick="removeItem(${r.id})"><i class="fas fa-trash"></i></button>
    </div></td></tr>`).join('') || '<tr><td colspan="6" class="text-muted">Sem resultados</td></tr>';
  AdminApp.renderPagination(document.getElementById('pager'), res.pagination, p => { page = p; load(); });
}
function openForm(row) {
  document.getElementById('formTitle').textContent = row && row.id ? 'Editar estabelecimento' : 'Novo estabelecimento';
  document.getElementById('f-id').value = row && row.id ? row.id : '';
  document.getElementById('f-nome').value = row?.nome || '';
  document.getElementById('f-morada').value = row?.morada || '';
  document.getElementById('f-email').value = row?.email || '';
  document.getElementById('f-telefone').value = row?.telefone || '';
  document.getElementById('f-municipio-id').value = row?.municipio_id || '';
  document.getElementById('f-categoria-id').value = row?.categoria_id || '';
  document.getElementById('f-status-id').value = row?.status_id || defaultStatusId;
  document.getElementById('f-descricao').value = row?.descricao || '';
  document.getElementById('f-lat').value = hasCoords(row) ? row.latitude : '';
  document.getElementById('f-lng').value = hasCoords(row) ? row.longitude : '';
  const lat = hasCoords(row) ? row.latitude : AdminApp.DEFAULT_MAP.lat;
  const lng = hasCoords(row) ? row.longitude : AdminApp.DEFAULT_MAP.lng;
  document.getElementById('btn-open-osm').href = AdminApp.osmUrl(lat, lng);
  mapPicker = AdminApp.createMapPicker('estab-form-map', {
    lat, lng, editable: true, showDefaultMarker: true,
    onChange: function (la, ln) {
      document.getElementById('f-lat').value = la.toFixed(6);
      document.getElementById('f-lng').value = ln.toFixed(6);
      document.getElementById('btn-open-osm').href = AdminApp.osmUrl(la, ln);
    }
  });
  canvas.show();
}
function syncMapFromInputs() {
  const la = parseFloat(document.getElementById('f-lat').value);
  const ln = parseFloat(document.getElementById('f-lng').value);
  if (isNaN(la) || isNaN(ln) || !mapPicker) return;
  mapPicker.set(la, ln);
  document.getElementById('btn-open-osm').href = AdminApp.osmUrl(la, ln);
}
async function save(e) {
  e.preventDefault();
  const id = document.getElementById('f-id').value;
  const lat = document.getElementById('f-lat').value.trim();
  const lng = document.getElementById('f-lng').value.trim();
  const body = {
    nome: document.getElementById('f-nome').value.trim(),
    morada: document.getElementById('f-morada').value.trim(),
    email: document.getElementById('f-email').value.trim(),
    telefone: AdminApp.unmaskPhone(document.getElementById('f-telefone').value),
    municipio_id: document.getElementById('f-municipio-id').value || null,
    categoria_id: document.getElementById('f-categoria-id').value || null,
    status_id: document.getElementById('f-status-id').value || defaultStatusId,
    descricao: document.getElementById('f-descricao').value.trim(),
    latitude: lat === '' ? null : lat,
    longitude: lng === '' ? null : lng,
  };
  try {
    await AdminApp.withFeedback(async () => {
      if (id) await AdminApi.put('/estabelecimentos/' + id, body);
      else await AdminApi.post('/estabelecimentos', body);
    }, { loading: 'A guardar…', success: id ? 'Estabelecimento atualizado' : 'Estabelecimento criado' });
    canvas.hide();
    load();
  } catch (err) {}
}
async function removeItem(id) {
  const ok = await AdminApp.confirmDelete('o estabelecimento #' + id);
  if (!ok) return;
  try {
    await AdminApp.withFeedback(() => AdminApi.del('/estabelecimentos/' + id), {
      loading: 'A eliminar…', success: 'Estabelecimento eliminado'
    });
    load();
  } catch (err) {}
}
</script>
</body></html>
