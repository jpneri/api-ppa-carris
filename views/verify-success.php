<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login efetuado - PPA Carris</title>
    <style>body{font-family:system-ui,sans-serif;max-width:560px;margin:2rem auto;padding:0 1rem;} .box{background:#f0f4f8;border-radius:12px;padding:1.5rem;} code{background:#e2e8f0;padding:2px 6px;border-radius:4px;word-break:break-all;} h1{color:#1a1a2e;}</style>
</head>
<body>
    <h1>Login efetuado com sucesso</h1>
    <p>Olá <strong><?= htmlspecialchars($nome) ?></strong>, a sua sessão foi iniciada.</p>
    <div class="box">
        <p><strong>Token de sessão (guarde para usar na aplicação):</strong></p>
        <p><code><?= htmlspecialchars($jwt) ?></code></p>
        <p style="color:#64748b;font-size:0.9rem;">Use este token no header <code>Authorization: Bearer &lt;token&gt;</code> nas chamadas à API. Se a aplicação abrir nesta janela, pode guardá-lo automaticamente.</p>
    </div>
</body>
</html>
