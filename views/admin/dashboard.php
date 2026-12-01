<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Visão Geral</h1>
      <p class="page-subtitle">Resumo operacional do PPA</p>
    </div>
  </div>
  <div id="dash-cards" class="row"></div>
  <div class="row mt-2">
    <div class="col-lg-7 mb-3"><div class="chart-card"><div id="dash-chart"></div></div></div>
    <div class="col-lg-5 mb-3"><div class="chart-card" id="dash-list"></div></div>
  </div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', async function () {
  await AdminApp.requireAuth();
  const dash = await AdminApi.get('/stats/dashboard');
  const c = dash.cards || {};

  if (dash.role === 'municipio') {
    document.getElementById('dash-cards').innerHTML = AdminApp.statCard('POIs do município', c.pois_total, 'fas fa-map-marker-alt', 'blue');
    const rows = dash.pois_por_status || [];
    AdminApp.renderBar(
      document.getElementById('dash-chart'),
      rows.map(r => r.status || '—'),
      { name: 'POIs', data: rows.map(r => r.total) },
      'POIs por status'
    );
    const recent = dash.pois_recentes || [];
    document.getElementById('dash-list').innerHTML = '<h6>POIs recentes</h6>' + (
      recent.length
        ? '<ul class="mb-0 ps-3">' + recent.map(r => `<li class="mb-1">#${r.id} ${AdminApp.esc(r.nome)}</li>`).join('') + '</ul>'
        : '<p class="text-muted mb-0">Sem POIs</p>'
    );
    return;
  }

  document.getElementById('dash-cards').innerHTML = [
    AdminApp.statCard('Estabelecimentos', c.estabelecimentos, 'fas fa-store', 'blue'),
    AdminApp.statCard('Pontos de Interesse', c.pontos_interesse, 'fas fa-map-marker-alt', 'green'),
    AdminApp.statCard('Utilizadores', c.utilizadores, 'fas fa-users', 'purple'),
    AdminApp.statCard('Utilizadores ativos', c.utilizadores_ativos, 'fas fa-user-check', 'green'),
    AdminApp.statCard('Gerentes pendentes', c.gerentes_pendentes, 'fas fa-user-clock', 'warn'),
    AdminApp.statCard('Contas município', c.contas_municipio_ativas, 'fas fa-city', 'blue'),
  ].join('');

  const byStatus = dash.estabelecimentos_por_status || [];
  if (byStatus.length) {
    AdminApp.renderDonut(
      document.getElementById('dash-chart'),
      byStatus.map(r => r.status || '—'),
      byStatus.map(r => r.total),
      'Estabelecimentos por status'
    );
  } else {
    document.getElementById('dash-chart').innerHTML = '<p class="text-muted mb-0">Sem dados de status</p>';
  }

  document.getElementById('dash-list').innerHTML = `
    <h6>Atalhos</h6>
    <div class="d-grid gap-2">
      <a class="btn btn-outline-primary btn-sm" href="${(window.PPA_ADMIN.basePath||'')}/admin/gerentes">Rever gerentes pendentes</a>
      <a class="btn btn-outline-primary btn-sm" href="${(window.PPA_ADMIN.basePath||'')}/admin/pontos-interesse">Gerir pontos de interesse</a>
      <a class="btn btn-outline-primary btn-sm" href="${(window.PPA_ADMIN.basePath||'')}/admin/estatisticas/utilizadores">Ver estatísticas</a>
    </div>`;
});
</script>
</body></html>
