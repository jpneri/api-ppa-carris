<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acesso liberado - PPA Carris</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap');
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'DM Sans', system-ui, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f9fafb;
            color: #000000;
            padding: 1.5rem;
            overflow: hidden;
        }
        .bg-glow {
            position: fixed;
            width: 400px;
            height: 400px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(253, 220, 53, 0.08) 0%, transparent 70%);
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            animation: pulse-glow 3s ease-in-out infinite;
        }
        @keyframes pulse-glow {
            0%, 100% { opacity: 0.6; transform: translate(-50%, -50%) scale(1); }
            50% { opacity: 1; transform: translate(-50%, -50%) scale(1.1); }
        }
        .card {
            position: relative;
            background: #ffffff;
            color: #000000;
            border: 1px solid #e5e7eb;
            border-radius: 24px;
            padding: 2.5rem;
            max-width: 420px;
            width: 100%;
            text-align: center;
            animation: card-in 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) forwards;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }
        @keyframes card-in {
            from {
                opacity: 0;
                transform: translateY(24px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        .check-wrap {
            width: 88px;
            height: 88px;
            margin: 0 auto 1.5rem;
            position: relative;
        }
        .check-circle {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: linear-gradient(135deg, #facc15 0%, #eab308 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: circle-pop 0.5s 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) both,
                       check-shadow 2s 0.7s ease-in-out infinite;
            box-shadow: 0 0 0 0 rgba(250, 204, 21, 0.4);
        }
        @keyframes circle-pop {
            from {
                transform: scale(0);
                opacity: 0;
            }
            to {
                transform: scale(1);
                opacity: 1;
            }
        }
        @keyframes check-shadow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(250, 204, 21, 0.4); }
            50% { box-shadow: 0 0 30px 8px rgba(250, 204, 21, 0.25); }
        }
        .check-mark {
            width: 36px;
            height: 20px;
            border-left: 4px solid #000000;
            border-bottom: 4px solid #000000;
            transform: rotate(-45deg);
            margin-bottom: 6px;
            margin-left: 4px;
            animation: draw-check 0.4s 0.6s ease-out both;
        }
        @keyframes draw-check {
            from {
                height: 0;
                width: 0;
                opacity: 0;
                border-color: transparent;
            }
            to {
                height: 20px;
                width: 36px;
                opacity: 1;
                border-color: #000000;
            }
        }
        h1 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #000000;
            margin-bottom: 0.5rem;
            letter-spacing: -0.02em;
        }
        .sub {
            color: #000000;
            font-size: 1rem;
            line-height: 1.5;
            font-weight: 400;
        }
    </style>
</head>
<body>
    <div class="bg-glow" aria-hidden="true"></div>
    <div class="card">
        <div class="check-wrap">
            <div class="check-circle">
                <div class="check-mark"></div>
            </div>
        </div>
        <h1>Acesso liberado</h1>
        <p class="sub">Já pode ir para o app. O seu acesso foi ativado com sucesso.</p>
    </div>
</body>
</html>
