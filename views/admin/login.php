<!DOCTYPE html>
<html lang="pt">
<head>
    <title><?= htmlspecialchars($title ?? 'Login — PPA Admin') ?></title>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="shortcut icon" type="image/png" href="<?= htmlspecialchars($assets_base) ?>/images/favicon.png">
    <link href="<?= htmlspecialchars($assets_base) ?>/vendor/metismenu/dist/metisMenu.min.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($assets_base) ?>/css/plugins.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($assets_base) ?>/css/style.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($assets_base) ?>/css/custom-fixes.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($assets_base) ?>/css/admin-app.css" rel="stylesheet">
    <link href="<?= htmlspecialchars($assets_base) ?>/vendor/sweetalert2/dist/sweetalert2.min.css" rel="stylesheet">
</head>
<body>
    <div class="auth-wrapper">
        <div class="row">
            <div class="col-xl-6 col-lg-6 order-lg-1">
                <div class="auth-info text-center">
                    <div class="mb-5 mx-auto col-xxl-6">
                        <div class="brand-logo mb-3">
                            <img src="<?= htmlspecialchars($assets_base) ?>/images/logo-dark.svg" alt="Carris" style="max-width: 200px;">
                        </div>
                        <p class="info-text">O painel de gestão PPA Carris permite gerir locais, contas e estatísticas da aplicação Passa Por Aqui.</p>
                    </div>
                    <div class="auth-media">
                        <img class="w-100 img-fluid" src="<?= htmlspecialchars($assets_base) ?>/images/login.png" alt="Login">
                    </div>
                </div>
            </div>
            <div class="col-xl-6 col-lg-6 mx-auto align-self-center">
                <div class="auth-form">
                    <div class="text-center mb-4">
                        <h3 class="mb-0">Entrar</h3>
                        <p class="mb-0">Faça login para continuar no PPA Admin</p>
                    </div>
                    <form id="login-form">
                        <div class="mb-3">
                            <label class="form-label">E-mail</label>
                            <input type="email" name="email" id="email" class="form-control form-control-lg" placeholder="seu@email.com" autocomplete="email" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Senha</label>
                            <input type="password" name="password" id="password" class="form-control form-control-lg" placeholder="Digite sua senha" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary btn-block btn-lg" style="background:#337ab7;border-color:#337ab7;width:100%">Entrar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script>
      window.PPA_ADMIN = {
        apiBase: <?= json_encode($api_admin_base) ?>,
        basePath: <?= json_encode($base_path) ?>,
        assetsBase: <?= json_encode($assets_base) ?>
      };
    </script>
    <script src="<?= htmlspecialchars($assets_base) ?>/vendor/sweetalert2/dist/sweetalert2.min.js"></script>
    <script src="<?= htmlspecialchars($assets_base) ?>/js/admin-api.js"></script>
    <script src="<?= htmlspecialchars($assets_base) ?>/js/admin-app.js"></script>
    <script>
    (function () {
      if (AdminApi.getToken()) {
        location.href = (window.PPA_ADMIN.basePath || '') + '/admin/dashboard';
        return;
      }
      document.getElementById('login-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        var email = document.getElementById('email').value.trim();
        var password = document.getElementById('password').value;
        if (!email || !password) {
          await AdminApp.warning('Campos obrigatórios', 'Preencha o e-mail e a senha para continuar.');
          return;
        }
        try {
          AdminApp.loading('A autenticar…');
          var data = await AdminApi.login(email, password);
          AdminApi.setToken(data.token);
          AdminApi.setAdmin(data.admin);
          AdminApp.close();
          await AdminApp.success('Bem-vindo', (data.admin && data.admin.nome) ? ('Olá, ' + data.admin.nome) : 'Login efetuado com sucesso');
          location.href = (window.PPA_ADMIN.basePath || '') + '/admin/dashboard';
        } catch (err) {
          AdminApp.close();
          await AdminApp.error('Falha no login', err.message || 'Credenciais inválidas.');
        }
      });
    })();
    </script>
</body>
</html>
