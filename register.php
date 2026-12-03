<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

$error = $success = '';
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '/panel/dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';
    $discord = trim($_POST['discord_id'] ?? '');

    if (!$username || !$password || !$discord) {
        $error = 'Заполните все поля, включая Discord';
    } elseif ($password !== $password2) {
        $error = 'Пароли не совпадают';
    } else {
        // Проверяем, не занят ли Discord ID
        $stmt = $pdo->prepare("SELECT id FROM panel_users WHERE discord_id = ?");
        $stmt->execute([$discord]);
        if ($stmt->fetch()) {
            $error = 'Пользователь с таким Discord уже зарегистрирован';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM panel_users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $error = 'Пользователь с таким логином уже существует';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("INSERT INTO panel_users (username, password_hash, role, discord_id) VALUES (?, ?, 'Ami', ?)");
                $stmt->execute([$username, $hash, $discord]);

                // Автоматически авторизуем пользователя после регистрации
                $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE username = ?");
                $stmt->execute([$username]);
                $newUser = $stmt->fetch();
                if ($newUser) {
                    $_SESSION['panel_user'] = $newUser;
                    header('Location: ' . $redirect);
                    exit;
                } else {
                    $success = 'Регистрация прошла успешно! <a href="login?redirect=' . urlencode($redirect) . '" style="color:#5eead4;">Войти</a>';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Регистрация | Esten Panel</title>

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
            --success: #5eead4;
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
           REGISTER CARD
        ============================================ */
        .register-wrapper {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 460px;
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

        .register-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.85), rgba(5,8,16,0.85));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 28px;
            padding: 2.5rem 2.5rem 2rem;
            box-shadow:
                0 32px 80px rgba(0,0,0,0.7),
                0 0 60px rgba(94,234,212,0.08),
                inset 0 1px 0 rgba(255,255,255,0.05);
            animation: cardIn 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }

        .register-card::before {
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
        .register-logo {
            display: flex;
            justify-content: center;
            margin-bottom: 1.2rem;
        }

        .register-logo svg {
            height: 72px;
            width: auto;
            filter: drop-shadow(0 4px 20px rgba(94,234,212,0.35));
        }

        .register-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.75rem;
            font-weight: 500;
            text-align: center;
            margin-bottom: 0.3rem;
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 40%, var(--accent) 70%, var(--accent-3) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.01em;
        }

        .register-subtitle {
            text-align: center;
            color: var(--muted);
            font-size: 0.85rem;
            margin-bottom: 1.6rem;
            letter-spacing: 0.2px;
        }

        /* Ошибка / Успех */
        .alert {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.75rem 1rem;
            border-radius: 12px;
            font-size: 0.85rem;
            margin-bottom: 1.2rem;
            animation: shake 0.4s ease;
        }

        .alert svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .alert-error {
            background: rgba(255,107,107,0.08);
            border: 1px solid rgba(255,107,107,0.25);
            color: var(--error);
        }

        .alert-success {
            background: rgba(94,234,212,0.08);
            border: 1px solid rgba(94,234,212,0.25);
            color: var(--success);
        }

        .alert-success a {
            color: var(--success);
            font-weight: 600;
            text-decoration: underline;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }

        /* Форма */
        .form-group {
            margin-bottom: 0.9rem;
            position: relative;
        }

        .form-group label {
            display: block;
            color: var(--muted);
            font-size: 0.72rem;
            font-weight: 500;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 0.35rem;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            padding: 0.85rem 1rem 0.85rem 2.8rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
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
            left: 0.9rem;
            top: 50%;
            transform: translateY(-50%);
            width: 17px;
            height: 17px;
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
            right: 0.85rem;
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
            width: 17px;
            height: 17px;
        }

        /* Индикатор надёжности пароля */
        .password-strength {
            display: flex;
            gap: 4px;
            margin-top: 6px;
            height: 3px;
        }

        .password-strength-bar {
            flex: 1;
            background: rgba(255,255,255,0.06);
            border-radius: 2px;
            transition: background 0.3s;
        }

        .password-strength-bar.weak { background: #ff6b6b; }
        .password-strength-bar.medium { background: #f5b94d; }
        .password-strength-bar.strong { background: var(--accent); }

        .password-hint {
            color: var(--muted-soft);
            font-size: 0.7rem;
            margin-top: 4px;
            display: none;
        }

        /* Кнопка регистрации */
        .btn-submit {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            padding: 0.95rem 2rem;
            margin-top: 0.6rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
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
            margin: 1.5rem 0 1rem;
            color: var(--muted-soft);
            font-size: 0.72rem;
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

        /* Ссылка на вход */
        .login-link {
            text-align: center;
            color: var(--muted);
            font-size: 0.85rem;
        }

        .login-link a {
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

        .login-link a:hover {
            border-color: var(--accent);
            gap: 0.5rem;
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

            .register-card {
                padding: 2rem 1.5rem 1.7rem;
                border-radius: 24px;
            }

            .register-logo svg {
                height: 60px;
            }

            .register-title {
                font-size: 1.5rem;
            }

            .register-subtitle {
                font-size: 0.8rem;
                margin-bottom: 1.3rem;
            }

            .input-wrapper input {
                padding: 0.8rem 1rem 0.8rem 2.7rem;
                font-size: 0.88rem;
            }

            .input-icon {
                left: 0.85rem;
                width: 15px;
                height: 15px;
            }

            .btn-submit {
                padding: 0.85rem 1.4rem;
                font-size: 0.88rem;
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

<!-- Карточка регистрации -->
<div class="register-wrapper">
    <div class="register-card">
        <!-- Логотип -->
        <div class="register-logo">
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

                <circle cx="55" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="0.3;1;0.3" dur="3s" repeatCount="indefinite"/>
                </circle>
                <circle cx="345" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="1;0.3;1" dur="3s" repeatCount="indefinite"/>
                </circle>

                <line x1="20" y1="55" x2="70" y2="55" stroke="url(#sideGrad)" stroke-width="1" />
                <line x1="330" y1="55" x2="380" y2="55" stroke="url(#sideGrad)" stroke-width="1" transform="scale(-1,1) translate(-400,0)" />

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

                <rect x="80" y="82" width="240" height="1.5" rx="0.75" fill="url(#lineGrad)"/>

                <circle cx="200" cy="94" r="2.5" fill="#5eead4" filter="url(#glow)">
                    <animate attributeName="r" values="2;3.5;2" dur="2.5s" repeatCount="indefinite"/>
                    <animate attributeName="opacity" values="0.6;1;0.6" dur="2.5s" repeatCount="indefinite"/>
                </circle>
            </svg>
        </div>

        <h2 class="register-title">Регистрация</h2>
        <p class="register-subtitle">Присоединитесь к Esten Panel</p>

        <?php if ($error): ?>
            <div class="alert alert-error">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                    <polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
                <span><?= $success ?></span>
            </div>
        <?php endif; ?>

        <form method="post" id="registerForm">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">

            <div class="form-group">
                <label for="username">Логин</label>
                <div class="input-wrapper">
                    <input type="text" name="username" id="username" placeholder="Придумайте логин" required autocomplete="username">
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </div>
            </div>

            <div class="form-group">
                <label for="discord_id">Discord</label>
                <div class="input-wrapper">
                    <input type="text" name="discord_id" id="discord_id" placeholder="Ваш Discord (например, User#1234)" required>
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20.317 4.37a19.79 19.79 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028 14.09 14.09 0 0 0 1.226-1.994.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.03z"/>
                    </svg>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Пароль</label>
                <div class="input-wrapper">
                    <input type="password" name="password" id="password" placeholder="Пароль" required autocomplete="new-password" oninput="checkPasswordStrength(this.value)">
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <button type="button" class="password-toggle" onclick="togglePassword('password', 'eyeIcon1')" aria-label="Показать пароль">
                        <svg id="eyeIcon1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
                <div class="password-strength" id="passwordStrength">
                    <div class="password-strength-bar"></div>
                    <div class="password-strength-bar"></div>
                    <div class="password-strength-bar"></div>
                    <div class="password-strength-bar"></div>
                </div>
            </div>

            <div class="form-group">
                <label for="password2">Повторите пароль</label>
                <div class="input-wrapper">
                    <input type="password" name="password2" id="password2" placeholder="Повторите пароль" required autocomplete="new-password">
                    <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <button type="button" class="password-toggle" onclick="togglePassword('password2', 'eyeIcon2')" aria-label="Показать пароль">
                        <svg id="eyeIcon2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <line x1="19" y1="8" x2="19" y2="14"/>
                    <line x1="22" y1="11" x2="16" y2="11"/>
                </svg>
                Зарегистрироваться
            </button>
        </form>

        <div class="divider">или</div>

        <p class="login-link">
            Уже есть аккаунт?
            <a href="login?redirect=<?= urlencode($redirect) ?>">
                Войти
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
function togglePassword(inputId, iconId) {
    const passwordInput = document.getElementById(inputId);
    const eyeIcon = document.getElementById(iconId);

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
// Индикатор надёжности пароля
// ========================================
function checkPasswordStrength(password) {
    const bars = document.querySelectorAll('#passwordStrength .password-strength-bar');
    let strength = 0;

    if (password.length >= 8) strength++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
    if (/\d/.test(password)) strength++;
    if (/[^a-zA-Z0-9]/.test(password)) strength++;

    bars.forEach((bar, i) => {
        bar.className = 'password-strength-bar';
        if (i < strength) {
            if (strength <= 2) bar.classList.add('weak');
            else if (strength === 3) bar.classList.add('medium');
            else bar.classList.add('strong');
        }
    });
}

// ========================================
// Показ загрузки при отправке формы
// ========================================
document.getElementById('registerForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = `
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="animation: spin 1s linear infinite;">
            <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
        </svg>
        Регистрация...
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

<style>
    @keyframes spin {
        to { transform: rotate(360deg); }
    }
</style>
</body>
</html>