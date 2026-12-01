<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Gerentes</h1>
      <p class="page-subtitle">Aprovar, analisar ou desassociar vínculos com estabelecimentos</p>
    </div>
  </div>
  <div class="filters-section"><div class="filter-row">
    <div class="filter-group"><label class="filter-label">Pesquisar</label><input class="filter-input" id="f-q" placeholder="Estabelecimento, utilizador, email"></div>
    <div class="filter-group"><label class="filter-label">Status gerente</label><select class="filter-select" id="f-status"></select></div>
    <div class="filter-group"><label class="filter-label">Município</label><select class="filter-select" id="f-municipio"></select></div>
    <button class="btn btn-primary btn-sm" id="btn-filtrar">Aplicar</button>
  </div></div>
  <div class="table-section">
    <table class="data-table"><thead><tr>
      <th>Estabelecimento</th><th>Utilizador app</th><th>Município</th><th>Status</th><th>Ações</th>
    </tr></thead><tbody id="tbody"></tbody></table>
  </div>
  <div id="pager"></div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
let page = 1;
document.addEventListener('DOMContentLoaded', async () => {
  await AdminApp.requireAuth();
  const [st, mun] = await Promise.all([
    AdminApi.get('/meta/status?categoria=Gerente'),
    AdminApi.get('/meta/municipios'),
  ]);
  document.getElementById('f-status').innerHTML = '<option value="">Todos</option>' + (st.data || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome_status)}</option>`).join('');
  document.getElementById('f-municipio').innerHTML = '<option value="">Todos</option>' + (mun.data || []).map(r =>
    `<option value="${r.id}">${AdminApp.esc(r.nome)}</option>`).join('');
  document.getElementById('btn-filtrar').onclick = () => { page = 1; load(); };
  load();
});

async function load() {
  const res = await AdminApi.get('/gerentes' + AdminApp.qs({
    page, per_page: 20,
    q: document.getElementById('f-q').value.trim(),
    gerente_status_id: document.getElementById('f-status').value,
    municipio_id: document.getElementById('f-municipio').value,
  }));
  document.getElementById('tbody').innerHTML = (res.data || []).map(r => {
    const sid = Number(r.gerente_status_id);
    return `<tr>
      <td><div class="cell-stack"><span class="cell-title">#${r.estabelecimento_id} ${AdminApp.esc(r.estabelecimento_nome)}</span></div></td>
      <td><div class="cell-stack"><span>${AdminApp.esc(r.usuario_nome || '—')}</span><span class="item-meta">${AdminApp.esc(r.usuario_email || '')}</span></div></td>
      <td>${AdminApp.esc(r.municipio_nome || '—')}</td>
      <td>${AdminApp.statusBadge(r.gerente_status_nome, r.gerente_status_id)}</td>
      <td class="actions-cell"><div class="action-btns">
        <button class="btn-action is-success" title="Aprovar" ${sid === 10 ? 'disabled' : ''} onclick="setStatus(${r.estabelecimento_id},10)"><i class="fas fa-check"></i></button>
        <button class="btn-action is-warning" title="Em análise" ${sid === 9 ? 'disabled' : ''} onclick="setStatus(${r.estabelecimento_id},9)"><i class="fas fa-hourglass-half"></i></button>
        <button class="btn-action is-muted" title="Reprovar" ${sid === 11 ? 'disabled' : ''} onclick="setStatus(${r.estabelecimento_id},11)"><i class="fas fa-times"></i></button>
        <button class="btn-action is-danger" title="Desassociar" onclick="unlink(${r.estabelecimento_id})"><i class="fas fa-unlink"></i></button>
      </div></td>
    </tr>`;
  }).join('') || '<tr><td colspan="5" class="text-muted">Sem vínculos</td></tr>';
  AdminApp.renderPagination(document.getElementById('pager'), res.pagination, p => { page = p; load(); });
}

async function setStatus(id, gerente_status_id) {
  const labels = { 10: 'aprovar', 9: 'marcar como em análise', 11: 'reprovar' };
  const ok = await AdminApp.confirm({
    icon: gerente_status_id === 11 ? 'warning' : 'question',
    title: 'Alterar status?',
    text: 'Vai ' + (labels[gerente_status_id] || 'atualizar') + ' o gerente deste estabelecimento.',
    confirmText: 'Confirmar',
    cancelText: 'Cancelar',
    danger: gerente_status_id === 11
  });
  if (!ok) return;
  try {
    await AdminApp.withFeedback(
      () => AdminApi.patch('/gerentes/' + id + '/status', { gerente_status_id }),
      { loading: 'A atualizar…', success: 'Status atualizado' }
    );
    load();
  } catch (err) {}
}
async function unlink(id) {
  const ok = await AdminApp.confirm({
    icon: 'warning',
    title: 'Desassociar gerente?',
    text: 'O vínculo com o estabelecimento será removido.',
    confirmText: 'Desassociar',
    cancelText: 'Cancelar',
    danger: true
  });
  if (!ok) return;
  try {
    await AdminApp.withFeedback(() => AdminApi.del('/gerentes/' + id), {
      loading: 'A desassociar…', success: 'Gerente desassociado'
    });
    load();
  } catch (err) {}
}
</script>
</body></html>
