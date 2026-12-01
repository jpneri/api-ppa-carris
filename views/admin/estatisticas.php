<?php require __DIR__ . '/base_start.php'; ?>
<div class="main-block">
  <div class="header-section">
    <div>
      <h1 class="page-title">Estatísticas de Utilizadores</h1>
      <p class="page-subtitle">Agregados da aplicação — sem dados pessoais</p>
    </div>
  </div>
  <div id="stats-cards" class="row"></div>
  <div class="row mt-2">
    <div class="col-lg-6 mb-3"><div class="chart-card"><div id="chart-users"></div></div></div>
    <div class="col-lg-6 mb-3"><div class="chart-card"><div id="chart-onboarding"></div></div></div>
    <div class="col-lg-6 mb-3"><div class="chart-card"><div id="chart-reservas"></div></div></div>
    <div class="col-lg-6 mb-3"><div class="chart-card"><div id="chart-xp"></div></div></div>
  </div>
</div>
<?php require __DIR__ . '/base_end.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', async () => {
  await AdminApp.requireAuth();
  const s = await AdminApi.get('/stats/utilizadores');
  const u = s.utilizadores || {};
  const xp = s.xp || {};

  document.getElementById('stats-cards').innerHTML = [
    AdminApp.statCard('Total utilizadores', u.total, 'fas fa-users', 'blue'),
    AdminApp.statCard('Ativos', u.ativos, 'fas fa-user-check', 'green'),
    AdminApp.statCard('Inativos', u.inativos, 'fas fa-user-slash', 'red'),
    AdminApp.statCard('Com login', u.com_login, 'fas fa-sign-in-alt', 'purple'),
    AdminApp.statCard('Tickets XP ativos', xp.tickets_ativos, 'fas fa-ticket-alt', 'warn'),
    AdminApp.statCard('Transações XP', xp.transacoes, 'fas fa-exchange-alt', 'blue'),
    AdminApp.statCard('Favoritos', s.favoritos_total, 'fas fa-heart', 'red'),
  ].join('');

  AdminApp.renderDonut(
    document.getElementById('chart-users'),
    ['Ativos', 'Inativos'],
    [u.ativos || 0, u.inativos || 0],
    'Utilizadores por estado'
  );

  const onb = s.onboarding || [];
  if (onb.length) {
    AdminApp.renderBar(
      document.getElementById('chart-onboarding'),
      onb.map(r => r.status || '—'),
      { name: 'Utilizadores', data: onb.map(r => r.total) },
      'Onboarding'
    );
  } else {
    document.getElementById('chart-onboarding').innerHTML = '<h6>Onboarding</h6><p class="text-muted mb-0">Sem dados</p>';
  }

  const res = s.reservas_por_status || [];
  if (res.length) {
    AdminApp.renderBar(
      document.getElementById('chart-reservas'),
      res.map(r => r.status || '—'),
      { name: 'Reservas', data: res.map(r => r.total) },
      'Reservas por status'
    );
  } else {
    document.getElementById('chart-reservas').innerHTML = '<h6>Reservas</h6><p class="text-muted mb-0">Sem dados</p>';
  }

  AdminApp.renderDonut(
    document.getElementById('chart-xp'),
    ['Tickets ativos', 'Transações'],
    [xp.tickets_ativos || 0, xp.transacoes || 0],
    'Engajamento XP'
  );
});
</script>
</body></html>
