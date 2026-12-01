<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link inválido - PPA Carris</title>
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
            background: radial-gradient(circle, rgba(239, 68, 68, 0.06) 0%, transparent 70%);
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
        .icon-wrap {
            width: 88px;
            height: 88px;
            margin: 0 auto 1.5rem;
            position: relative;
        }
        .icon-circle {
            width: 88px;
            height: 88px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f87171 0%, #dc2626 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: circle-pop 0.5s 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) both,
                       icon-shadow 2s 0.7s ease-in-out infinite;
            box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.3);
        }
        @keyframes circle-pop {
            from { transform: scale(0); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        @keyframes icon-shadow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.3); }
            50% { box-shadow: 0 0 30px 8px rgba(220, 38, 38, 0.15); }
        }
        .icon-x {
            width: 36px;
            height: 36px;
            position: relative;
            animation: draw-x 0.4s 0.6s ease-out both;
        }
        .icon-x::before,
        .icon-x::after {
            content: '';
            position: absolute;
            left: 50%;
            top: 50%;
            width: 4px;
            height: 44px;
            background: #ffffff;
            border-radius: 2px;
        }
        .icon-x::before {
            transform: translate(-50%, -50%) rotate(45deg);
        }
        .icon-x::after {
            transform: translate(-50%, -50%) rotate(-45deg);
        }
        @keyframes draw-x {
            from { opacity: 0; transform: scale(0.5); }
            to { opacity: 1; transform: scale(1); }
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
        <div class="icon-wrap">
            <div class="icon-circle">
                <div class="icon-x"></div>
            </div>
        </div>
        <h1>Link inválido ou expirado</h1>
        <p class="sub"><?= htmlspecialchars($msg) ?>. Use o link completo do e-mail ou peça um novo link.</p>
    </div>
</body>
</html>
