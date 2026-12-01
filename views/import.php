<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importar estabelecimentos — PPA Carris</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap');
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'DM Sans', system-ui, sans-serif;
            min-height: 100vh;
            background: #0c0c0c;
            color: #e5e5e5;
            padding: 2rem 1.5rem;
            overflow-x: hidden;
        }
        .bg-glow {
            position: fixed;
            width: 80vmin;
            height: 80vmin;
            max-width: 480px;
            max-height: 480px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(250, 204, 21, 0.12) 0%, transparent 65%);
            top: 0;
            left: 50%;
            transform: translateX(-50%);
            pointer-events: none;
            animation: pulse-glow 4s ease-in-out infinite;
        }
        @keyframes pulse-glow {
            0%, 100% { opacity: 0.7; transform: translateX(-50%) scale(1); }
            50% { opacity: 1; transform: translateX(-50%) scale(1.05); }
        }
        .wrap {
            position: relative;
            max-width: 520px;
            margin: 0 auto;
        }
        .brand {
            text-align: center;
            margin-bottom: 2rem;
        }
        .brand h1 {
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            color: #fff;
        }
        .brand .tag {
            font-size: 0.875rem;
            color: #a3a3a3;
            margin-top: 0.25rem;
        }
        .card {
            background: #171717;
            border: 1px solid #262626;
            border-radius: 20px;
            padding: 1.75rem;
            margin-bottom: 1.25rem;
            animation: card-in 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
        }
        @keyframes card-in {
            from { opacity: 0; transform: translateY(16px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .upload-zone {
            border: 2px dashed #404040;
            border-radius: 14px;
            padding: 2rem;
            text-align: center;
            transition: border-color 0.2s, background 0.2s;
            cursor: pointer;
            background: #1f1f1f;
        }
        .upload-zone:hover, .upload-zone.dragover {
            border-color: #facc15;
            background: rgba(250, 204, 21, 0.06);
        }
        .upload-zone input[type="file"] {
            position: absolute;
            width: 0.1px;
            height: 0.1px;
            opacity: 0;
            overflow: hidden;
            z-index: -1;
        }
        .upload-icon {
            width: 48px;
            height: 48px;
            margin: 0 auto 1rem;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(250, 204, 21, 0.2) 0%, rgba(234, 179, 8, 0.15) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #facc15;
            font-size: 1.5rem;
        }
        .upload-zone .label {
            font-weight: 600;
            color: #fff;
            margin-bottom: 0.35rem;
        }
        .upload-zone .hint {
            font-size: 0.8125rem;
            color: #737373;
        }
        .btn-wrap {
            margin-top: 1.25rem;
        }
        button[type="submit"] {
            width: 100%;
            padding: 0.875rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            font-family: inherit;
            color: #000;
            background: linear-gradient(135deg, #facc15 0%, #eab308 100%);
            border: none;
            border-radius: 12px;
            cursor: pointer;
            transition: transform 0.15s, box-shadow 0.15s;
        }
        button[type="submit"]:hover:not(:disabled) {
            transform: translateY(-1px);
            box-shadow: 0 8px 24px rgba(250, 204, 21, 0.25);
        }
        button[type="submit"]:disabled {
            opacity: 0.8;
            cursor: wait;
        }
        .file-name {
            font-size: 0.8125rem;
            color: #a3a3a3;
            margin-top: 0.75rem;
            min-height: 1.25em;
        }
        .file-name.has-file { color: #facc15; }
        /* Result card */
        .result-card {
            border-radius: 20px;
            padding: 1.5rem 1.75rem;
            animation: card-in 0.5s 0.1s cubic-bezier(0.34, 1.56, 0.64, 1) both;
        }
        .result-card.success {
            background: rgba(34, 197, 94, 0.08);
            border: 1px solid rgba(34, 197, 94, 0.25);
        }
        .result-card.warning {
            background: rgba(234, 179, 8, 0.06);
            border: 1px solid rgba(234, 179, 8, 0.2);
        }
        .result-card .head {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }
        .result-card .icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }
        .result-card.success .icon {
            background: rgba(34, 197, 94, 0.2);
            color: #22c55e;
        }
        .result-card.warning .icon {
            background: rgba(234, 179, 8, 0.2);
            color: #eab308;
        }
        .result-card h2 {
            font-size: 1rem;
            font-weight: 600;
            color: #fff;
        }
        .errors-box {
            margin-top: 1rem;
            font-size: 0.8125rem;
            max-height: 260px;
            overflow-y: auto;
            background: rgba(0,0,0,0.25);
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #333;
        }
        .errors-box ul { list-style: none; }
        .errors-box li {
            padding: 0.4rem 0;
            border-bottom: 1px solid #262626;
            color: #a3a3a3;
        }
        .errors-box li:last-child { border-bottom: none; }
        .errors-box .more {
            margin-top: 0.5rem;
            color: #737373;
        }
    </style>
</head>
<body>
    <div class="bg-glow" aria-hidden="true"></div>
    <div class="wrap">
        <header class="brand">
            <h1>Importar estabelecimentos</h1>
            <p class="tag">Envie o CSV «CAMPOS APP - PPA - Estabelecimentos» para importar os estabelecimentos</p>
        </header>

        <div class="card">
            <form action="/import" method="post" enctype="multipart/form-data" id="importForm">
                <label for="csv_file" class="upload-zone" id="uploadZone">
                    <input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" required>
                    <div class="upload-icon">📄</div>
                    <div class="label">Escolher ficheiro CSV</div>
                    <div class="hint">Arraste o ficheiro para aqui ou clique para selecionar</div>
                    <div class="file-name" id="fileName"></div>
                </label>
                <div class="btn-wrap">
                    <button type="submit" id="btnSubmit">Importar para a base de dados</button>
                </div>
            </form>
        </div>

        <?php if (isset($result) && is_array($result)): ?>
        <?php
        $imported = (int) ($result['imported'] ?? 0);
        $errCount = count($result['errors'] ?? []);
        $isSuccess = $errCount === 0;
        ?>
        <div class="card result-card <?php echo $isSuccess ? 'success' : 'warning'; ?>">
            <div class="head">
                <div class="icon"><?php echo $isSuccess ? '✓' : '!'; ?></div>
                <h2>
                    <?php echo $imported; ?> estabelecimento(s) importado(s).<?php if ($errCount > 0) echo ' ' . $errCount . ' erro(s).'; ?>
                </h2>
            </div>
            <?php if (!empty($result['errors'])): ?>
            <div class="errors-box">
                <ul>
                    <?php foreach (array_slice($result['errors'], 0, 100) as $err): ?>
                    <li>Linha <?php echo (int) ($err['line'] ?? 0); ?>: <?php echo htmlspecialchars($err['message'] ?? ''); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($result['errors']) > 100): ?>
                <p class="more">… e mais <?php echo count($result['errors']) - 100; ?> erros.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <script>
        (function () {
            var form = document.getElementById('importForm');
            var fileInput = document.getElementById('csv_file');
            var fileNameEl = document.getElementById('fileName');
            var uploadZone = document.getElementById('uploadZone');
            var btn = document.getElementById('btnSubmit');

            function updateFileName() {
                var name = fileInput.files[0] ? fileInput.files[0].name : '';
                fileNameEl.textContent = name || '';
                fileNameEl.classList.toggle('has-file', !!name);
            }

            fileInput.addEventListener('change', updateFileName);

            uploadZone.addEventListener('click', function (e) {
                if (e.target === fileInput) return;
                e.preventDefault();
                fileInput.click();
            });
            uploadZone.addEventListener('dragover', function (e) {
                e.preventDefault();
                uploadZone.classList.add('dragover');
            });
            uploadZone.addEventListener('dragleave', function () {
                uploadZone.classList.remove('dragover');
            });
            uploadZone.addEventListener('drop', function (e) {
                e.preventDefault();
                uploadZone.classList.remove('dragover');
                if (e.dataTransfer.files.length) {
                    fileInput.files = e.dataTransfer.files;
                    updateFileName();
                }
            });

            form.addEventListener('submit', function () {
                btn.disabled = true;
                btn.textContent = 'A processar…';
            });
        })();
    </script>
</body>
</html>
