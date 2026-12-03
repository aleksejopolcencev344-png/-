<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

$error = '';
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '/panel/dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username && $password) {
        $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['panel_user'] = $user;
            header('Location: ' . $redirect);
            exit;
        } else { $error = 'Неверный логин или пароль'; }
    } else { $error = 'Заполните все поля'; }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Вход | Esten Panel</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">

    <style>
        /* ============================================
           RESET & BASE
        ============================================ */
        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #050810;
            --text: #e8f0fa;
            --muted: #7a8ba3;
            --muted-soft: #5a6a80;
            --accent: #5eead4;
            --accent-2: #7c5ce0;
            --accent-3: #3b82f6;
            --border: rgba(255,255,255,0.08);
            --border-hover: rgba(94,234,212,0.35);
            --glass: rgba(255,255,255,0.025);
            --glass-hover: rgba(255,255,255,0.05);
            --error: #ff6b6b;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            overflow-x: hidden;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background:
                radial-gradient(ellipse 80% 50% at 50% -10%, rgba(94,234,212,0.15), transparent 60%),
                radial-gradient(ellipse 60% 40% at 80% 100%, rgba(124,92,224,0.12), transparent 60%),
                radial-gradient(ellipse 60% 40% at 10% 90%, rgba(59,130,246,0.10), transparent 60%);
            pointer-events: none;
            z-index: 0;
        }

        body::after {
            content: '';
            position: fixed;
            inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.02) 1px, transparent 1px);
            background-size: 60px 60px;
            mask-image: radial-gradient(ellipse 100% 80% at 50% 50%, black 30%, transparent 80%);
            -webkit-mask-image: radial-gradient(ellipse 100% 80% at 50% 50%, black 30%, transparent 80%);
            pointer-events: none;
            z-index: 0;
        }

        #molecularCanvas {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            opacity: 0.35;
        }

        /* ============================================
           LOGIN CARD
        ============================================ */
        .login-wrapper {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 440px;
            margin: auto;
        }

        .back-to-home {
            position: fixed;
            top: 1.5rem;
            left: 1.5rem;
            z-index: 100;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.1rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            backdrop-filter: blur(20px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .back-to-home:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.35);
            color: var(--accent);
            transform: translateX(-3px);
        }
        .back-to-home svg {
            width: 16px;
            height: 16px;
        }

        .login-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.85), rgba(5,8,16,0.85));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 28px;
            padding: 3rem 2.5rem 2.5rem;
            box-shadow:
                0 32px 80px rgba(0,0,0,0.7),
                0 0 60px rgba(94,234,212,0.08),
                inset 0 1px 0 rgba(255,255,255,0.05);
            animation: cardIn 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }

        .login-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(24px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Логотип в центре */
        .login-logo {
            display: flex;
            justify-content: center;
            margin-bottom: 1.5rem;
        }

        .login-logo svg {
            height: 82px;
            width: auto;
            filter: drop-shadow(0 4px 20px rgba(94,234,212,0.35));
        }

        .login-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.9rem;
            font-weight: 500;
            text-align: center;
            margin-bottom: 0.4rem;
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 40%, var(--accent) 70%, var(--accent-3) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.01em;
        }

        .login-subtitle {
            text-align: center;
            color: var(--muted);
            font-size: 0.88rem;
            margin-bottom: 2rem;
            letter-spacing: 0.2px;
        }

        /* Ошибка */
        .login-error {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.75rem 1rem;
            background: rgba(255,107,107,0.08);
            border: 1px solid rgba(255,107,107,0.25);
            border-radius: 12px;
            color: var(--error);
            font-size: 0.85rem;
            margin-bottom: 1.2rem;
            animation: shake 0.4s ease;
        }

        .login-error svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }

        /* Форма */
        .form-group {
            margin-bottom: 1rem;
            position: relative;
        }

        .form-group label {
            display: block;
            color: var(--muted);
            font-size: 0.75rem;
            font-weight: 500;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 0.4rem;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            padding: 0.95rem 1rem 0.95rem 3rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 14px;
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            transition: all 0.25s;
            outline: none;
        }

        .input-wrapper input::placeholder {
            color: var(--muted-soft);
        }

        .input-wrapper input:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.05);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }

        .input-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            color: var(--muted-soft);
            transition: color 0.25s;
            pointer-events: none;
        }

        .input-wrapper input:focus + .input-icon,
        .input-wrapper input:not(:placeholder-shown) + .input-icon {
            color: var(--accent);
        }

        /* Тоггл для пароля */
        .password-toggle {
            position: absolute;
            right: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--muted-soft);
            cursor: pointer;
            padding: 0.3rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.2s;
            border-radius: 6px;
        }
        .password-toggle:hover {
            color: var(--accent);
        }
        .password-toggle svg {
            width: 18px;
            height: 18px;
        }

        /* Кнопка входа */
        .btn-submit {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            padding: 1rem 2rem;
            margin-top: 0.5rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            border-radius: 14px;
            cursor: pointer;
            border: 1px solid transparent;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            box-shadow:
                0 8px 24px rgba(94,234,212,0.35),
                inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .btn-submit::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.2), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow:
                0 14px 36px rgba(94,234,212,0.5),
                inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }

        .btn-submit:hover::before {
            transform: translateX(100%);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        .btn-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        /* Разделитель */
        .divider {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 1.8rem 0 1.2rem;
            color: var(--muted-soft);
            font-size: 0.75rem;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--border), transparent);
        }

        /* Ссылка на регистрацию */
        .register-link {
            text-align: center;
            color: var(--muted);
            font-size: 0.88rem;
        }

        .register-link a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            border-bottom: 1px solid transparent;
            padding-bottom: 1px;
        }

        .register-link a:hover {
            border-color: var(--accent);
            gap: 0.5rem;
        }

        /* Спиннер */
        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* ============================================
           АДАПТИВНОСТЬ
        ============================================ */
        @media (max-width: 480px) {
            body { padding: 1rem; }

            .back-to-home {
                top: 1rem;
                left: 1rem;
                padding: 0.5rem 0.9rem;
                font-size: 0.8rem;
            }
            .back-to-home span {
                display: none;
            }

            .login-card {
                padding: 2.2rem 1.5rem 2rem;
                border-radius: 24px;
            }

            .login-logo svg {
                height: 66px;
            }

            .login-title {
                font-size: 1.6rem;
            }

            .login-subtitle {
                font-size: 0.82rem;
                margin-bottom: 1.6rem;
            }

            .input-wrapper input {
                padding: 0.85rem 1rem 0.85rem 2.8rem;
                font-size: 0.9rem;
            }

            .input-icon {
                left: 0.85rem;
                width: 16px;
                height: 16px;
            }

            .btn-submit {
                padding: 0.9rem 1.5rem;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- Кнопка "На главную" -->
<a href="/" class="back-to-home">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="19" y1="12" x2="5" y2="12"/>
        <polyline points="12 19 5 12 12 5"/>
    </svg>
    <span>На главную</span>
</a>

<!-- Карточка входа -->
<div class="login-wrapper">
    <div class="login-card">
        <!-- Логотип -->
        <div class="login-logo">
            <svg viewBox="0 0 400 110" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Estén">
                <defs>
                    <linearGradient id="logoGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#ffffff"/>
                        <stop offset="45%" stop-color="#a8ffee"/>
                        <stop offset="75%" stop-color="#5eead4"/>
                        <stop offset="100%" stop-color="#3b82f6"/>
                    </linearGradient>
                    <linearGradient id="lineGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#5eead4" stop-opacity="0"/>
                        <stop offset="50%" stop-color="#5eead4" stop-opacity="0.9"/>
                        <stop offset="100%" stop-color="#3b82f6" stop-opacity="0"/>
                    </linearGradient>
                    <linearGradient id="sideGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#5eead4" stop-opacity="0"/>
                        <stop offset="100%" stop-color="#5eead4" stop-opacity="0.6"/>
                    </linearGradient>
                    <filter id="glow" x="-50%" y="-50%" width="200%" height="200%">
                        <feGaussianBlur stdDeviation="2.5" result="blur"/>
                        <feMerge>
                            <feMergeNode in="blur"/>
                            <feMergeNode in="SourceGraphic"/>
                        </feMerge>
                    </filter>
                </defs>

                <!-- Декоративные точки по бокам сверху -->
                <circle cx="55" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="0.3;1;0.3" dur="3s" repeatCount="indefinite"/>
                </circle>
                <circle cx="345" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="1;0.3;1" dur="3s" repeatCount="indefinite"/>
                </circle>

                <!-- Тонкие линии по бокам от текста -->
                <line x1="20" y1="55" x2="70" y2="55" stroke="url(#sideGrad)" stroke-width="1" />
                <line x1="330" y1="55" x2="380" y2="55" stroke="url(#sideGrad)" stroke-width="1" transform="scale(-1,1) translate(-400,0)" />

                <!-- Центральный текст -->
                <text x="200" y="68"
                      text-anchor="middle"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="52"
                      font-weight="600"
                      font-style="italic"
                      letter-spacing="1"
                      fill="url(#logoGrad)"
                      filter="url(#glow)">
                    Estén
                </text>

                <!-- Градиентная линия под текстом (по центру) -->
                <rect x="80" y="82" width="240" height="1.5" rx="0.75" fill="url(#lineGrad)"/>

                <!-- Маленькая светящаяся точка в центре под линией -->
                <circle cx="200" cy="94" r="2.5" fill="#5eead4" filter="url(#glow)">
                    <animate attributeName="r" values="2;3.5;2" dur="2.5s" repeatCount="indefinite"/>
                    <animate attributeName="opacity" values="0.6;1;0.6" dur="2.5s" repeatCount="indefinite"/>
                </circle>
            </svg>
        </div>

        <h2 class="login-title">Esten Panel</h2>
        <p class="login-subtitle">Войдите в систему управления кланом</p>

        <?php if ($error): ?>
            <div class="login-error">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" id="loginForm">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">

            <div class="form-group">
                <label for="username">Логин</label>
                <div class="input-wrapper">
                    <input type="text" name="username" id="username" placeholder="Введите логин" required autocomplete="username">
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Пароль</label>
                <div class="input-wrapper">
                    <input type="password" name="password" id="password" placeholder="Введите пароль" required autocomplete="current-password">
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <button type="button" class="password-toggle" onclick="togglePassword()" aria-label="Показать пароль">
                        <svg id="eyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                    <polyline points="10 17 15 12 10 7"/>
                    <line x1="15" y1="12" x2="3" y2="12"/>
                </svg>
                Войти
            </button>
        </form>

        <div class="divider">или</div>

        <p class="register-link">
            Нет аккаунта?
            <a href="register?redirect=<?= urlencode($redirect) ?>">
                Зарегистрироваться
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="5" y1="12" x2="19" y2="12"/>
                    <polyline points="12 5 19 12 12 19"/>
                </svg>
            </a>
        </p>
    </div>
</div>

<script>
// ========================================
// Переключение видимости пароля
// ========================================
function togglePassword() {
    const passwordInput = document.getElementById('password');
    const eyeIcon = document.getElementById('eyeIcon');

    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.innerHTML = `
            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
            <line x1="1" y1="1" x2="23" y2="23"/>
        `;
    } else {
        passwordInput.type = 'password';
        eyeIcon.innerHTML = `
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
            <circle cx="12" cy="12" r="3"/>
        `;
    }
}

// ========================================
// Показ загрузки при отправке формы
// ========================================
document.getElementById('loginForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = `
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="animation: spin 1s linear infinite;">
            <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
        </svg>
        Вход...
    `;
});

// ========================================
// Молекулярный фон
// ========================================
const canvas = document.getElementById('molecularCanvas');
const ctx = canvas.getContext('2d');
let width, height, particles = [];
const PARTICLE_COUNT = 60, CONNECTION_DIST = 130;

function resizeCanvas() {
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = width;
    canvas.height = height;
    initParticles();
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function initParticles() {
    particles = [];
    for (let i = 0; i < PARTICLE_COUNT; i++) {
        particles.push({
            x: Math.random() * width,
            y: Math.random() * height,
            vx: (Math.random() - 0.5) * 0.3,
            vy: (Math.random() - 0.5) * 0.3,
            radius: Math.random() * 2 + 1
        });
    }
}

function animate() {
    ctx.clearRect(0, 0, width, height);
    for (let p of particles) {
        p.x += p.vx;
        p.y += p.vy;
        if (p.x < 0) p.x = width;
        if (p.x > width) p.x = 0;
        if (p.y < 0) p.y = height;
        if (p.y > height) p.y = 0;
    }
    for (let i = 0; i < particles.length; i++) {
        for (let j = i + 1; j < particles.length; j++) {
            const a = particles[i], b = particles[j];
            const dx = a.x - b.x, dy = a.y - b.y;
            const dist = Math.sqrt(dx * dx + dy * dy);
            if (dist < CONNECTION_DIST) {
                const opacity = 1 - dist / CONNECTION_DIST;
                ctx.beginPath();
                ctx.moveTo(a.x, a.y);
                ctx.lineTo(b.x, b.y);
                ctx.strokeStyle = `rgba(94, 234, 212, ${opacity * 0.25})`;
                ctx.lineWidth = 0.8;
                ctx.stroke();
            }
        }
    }
    for (let p of particles) {
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(94, 234, 212, 0.7)';
        ctx.fill();
    }
    requestAnimationFrame(animate);
}
animate();
</script>
</body>
</html>