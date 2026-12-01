<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Contas de Municípios</h1>
      <p class="page-subtitle">Acesso limitado aos POIs do município associado</p>
    </div>
    <button type="button" class="btn btn-primary" id="btn-novo"><i class="fas fa-plus me-1"></i> Novo</button>
  </div>
  <div class="filters-section"><div class="filter-row">
    <div class="filter-group"><label class="filter-label">Pesquisar</label><input class="filter-input" id="f-q" placeholder="Nome ou email"></div>
    <div class="filter-group"><label class="filter-label">Município</label><select class="filter-select" id="f-municipio"></select></div>
    <div class="filter-group"><label class="filter-label">Ativo</label><select class="filter-select" id="f-ativo"><option value="">Todos</option><option value="1">Sim</option><option value="0">Não</option></select></div>
    <button class="btn btn-primary btn-sm" id="btn-filtrar">Aplicar</button>
  </div></div>
  <div class="table-section">
    <table class="data-table"><thead><tr><th>ID</th><th>Nome</th><th>Email</th><th>Município</th><th>Ativo</th><th>Ações</th></tr></thead><tbody id="tbody"></tbody></table>
  </div>
  <div id="pager"></div>
</div>
<div class="offcanvas offcanvas-end" tabindex="-1" id="formCanvas">
  <div class="offcanvas-header"><h5 id="formTitle">Conta Município</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button></div>
  <div class="offcanvas-body"><form id="form">
    <input type="hidden" id="f-id">
    <div class="mb-2"><label class="form-label">Nome</label><input class="form-control" id="f-nome" required placeholder="Nome do responsável"></div>
    <div class="mb-2"><label class="form-label">Email</label><input type="email" class="form-control" id="f-email" required placeholder="municipio@exemplo.pt"></div>
    <div class="mb-2"><label class="form-label">Senha</label><input type="password" class="form-control" id="f-password" placeholder="Mín. 8 caracteres · vazio = manter" autocomplete="new-password"></div>
    <div class="mb-2"><label class="form-label">Município</label><select class="form-select" id="f-municipio-id" required></select></div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="f-ativo-chk" checked><label class="form-check-label" for="f-ativo-chk">Conta ativa</label></div>
    <button class="btn btn-primary w-100">Guardar</button>
  </form></div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
let page = 1, canvas;
document.addEventListener('DOMContentLoaded', async () => {
  await AdminApp.requireAuth();
  canvas = new bootstrap.Offcanvas('#formCanvas');
  const mun = await AdminApi.get('/meta/municipios');
  document.getElementById('f-municipio').innerHTML = '<option value="">Todos</option>' + (mun.data || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome)}</option>`).join('');
  document.getElementById('f-municipio-id').innerHTML = '<option value="">Selecionar…</option>' + (mun.data || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome)}</option>`).join('');
  document.getElementById('btn-filtrar').onclick = () => { page = 1; load(); };
  document.getElementById('btn-novo').onclick = () => openForm();
  document.getElementById('form').onsubmit = save;
  load();
});
async function load() {
  const res = await AdminApi.get('/contas-municipio' + AdminApp.qs({
    page, per_page: 20,
    q: document.getElementById('f-q').value.trim(),
    municipio_id: document.getElementById('f-municipio').value,
    ativo: document.getElementById('f-ativo').value
  }));
  document.getElementById('tbody').innerHTML = (res.data || []).map(r => `<tr>
    <td>${r.id}</td>
    <td class="cell-title">${AdminApp.esc(r.nome)}</td>
    <td>${AdminApp.esc(r.email)}</td>
    <td>${AdminApp.esc(r.municipio_nome || '—')}</td>
    <td>${AdminApp.badge(r.ativo ? 'Ativo' : 'Inativo', !!r.ativo)}</td>
    <td class="actions-cell"><div class="action-btns">
      <button class="btn-action is-outline" title="Editar" onclick='openForm(${JSON.stringify(r)})'><i class="fas fa-pen"></i></button>
      <button class="btn-action ${r.ativo ? 'is-warning' : 'is-success'}" title="${r.ativo ? 'Desativar' : 'Ativar'}" onclick="toggleAtivo(${r.id},${r.ativo ? 0 : 1})"><i class="fas fa-${r.ativo ? 'pause' : 'play'}"></i></button>
      <button class="btn-action is-danger" title="Apagar" onclick="removeItem(${r.id})"><i class="fas fa-trash"></i></button>
    </div></td>
  </tr>`).join('') || '<tr><td colspan="6" class="text-muted">Sem resultados</td></tr>';
  AdminApp.renderPagination(document.getElementById('pager'), res.pagination, p => { page = p; load(); });
}
function openForm(row) {
  document.getElementById('formTitle').textContent = row?.id ? 'Editar conta' : 'Nova conta município';
  document.getElementById('f-id').value = row?.id || '';
  document.getElementById('f-nome').value = row?.nome || '';
  document.getElementById('f-email').value = row?.email || '';
  document.getElementById('f-password').value = '';
  document.getElementById('f-password').required = !row?.id;
  document.getElementById('f-municipio-id').value = row?.municipio_id || '';
  document.getElementById('f-ativo-chk').checked = row ? !!row.ativo : true;
  canvas.show();
}
async function save(e) {
  e.preventDefault();
  const id = document.getElementById('f-id').value;
  const body = {
    nome: document.getElementById('f-nome').value.trim(),
    email: document.getElementById('f-email').value.trim(),
    municipio_id: document.getElementById('f-municipio-id').value,
    ativo: document.getElementById('f-ativo-chk').checked ? 1 : 0
  };
  const pwd = document.getElementById('f-password').value;
  if (pwd) body.password = pwd;
  if (!body.municipio_id) {
    await AdminApp.warning('Município obrigatório', 'Selecione o município associado à conta.');
    return;
  }
  if (!id && (!pwd || pwd.length < 8)) {
    await AdminApp.warning('Senha obrigatória', 'Defina uma senha com pelo menos 8 caracteres.');
    return;
  }
  try {
    await AdminApp.withFeedback(async () => {
      if (id) await AdminApi.put('/contas-municipio/' + id, body);
      else { body.password = pwd; await AdminApi.post('/contas-municipio', body); }
    }, { loading: 'A guardar…', success: id ? 'Conta atualizada' : 'Conta criada' });
    canvas.hide();
    load();
  } catch (err) {}
}
async function toggleAtivo(id, ativo) {
  const ok = await AdminApp.confirm({
    icon: 'question',
    title: ativo ? 'Ativar conta?' : 'Desativar conta?',
    text: ativo ? 'A conta município voltará a poder entrar.' : 'A conta município deixará de poder entrar.',
    confirmText: ativo ? 'Ativar' : 'Desativar',
    cancelText: 'Cancelar',
    danger: !ativo
  });
  if (!ok) return;
  try {
    await AdminApp.withFeedback(() => AdminApi.patch('/contas-municipio/' + id + '/ativo', { ativo }), {
      loading: 'A atualizar…', success: ativo ? 'Conta ativada' : 'Conta desativada'
    });
    load();
  } catch (err) {}
}
async function removeItem(id) {
  const ok = await AdminApp.confirmDelete('a conta #' + id);
  if (!ok) return;
  try {
    await AdminApp.withFeedback(() => AdminApi.del('/contas-municipio/' + id), {
      loading: 'A eliminar…', success: 'Conta eliminada'
    });
    load();
  } catch (err) {}
}
</script>
</body></html>
