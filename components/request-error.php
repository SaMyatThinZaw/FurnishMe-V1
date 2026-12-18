<!DOCTYPE html>
<html lang="<?= htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#eee5d8">
    <title><?= locale_html('error_title_' . $suffix) ?> | FurnishMe</title>
    <?php require __DIR__ . '/favicon.php'; ?>
    <style>
        :root { color-scheme: light; --paper: #fffdf8; --clay: #ad6948; --brown: #51382c; }
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            min-height: 100svh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: clamp(12px, 4vw, 48px);
            color: #2d2925;
            background: radial-gradient(ellipse at 12% 18%, #fffdf8, transparent 36%),
                linear-gradient(135deg, #eee5d8, #f5f0e8 52%, #e9dfd2);
            font-family: "Aptos", "Segoe UI", "Myanmar Text", "Noto Sans Myanmar", Padauk, sans-serif;
        }
        main {
            width: min(100%, 1120px);
            display: grid;
            grid-template-columns: minmax(0, .92fr) minmax(0, 1.08fr);
            overflow: hidden;
            border: 1px solid #51382c29;
            border-radius: 8px;
            background: var(--paper);
            box-shadow: 0 32px 90px #45312429, 0 4px 14px #45312414;
        }
        section { padding: clamp(24px, 5vw, 68px); }
        .brand, .code, h1 { font-family: Georgia, "Times New Roman", serif; }
        .brand { margin: 0; color: var(--brown); font-size: 1.6rem; font-weight: 700; }
        .brand span { color: var(--clay); font-style: italic; }
        .code { margin: .2em 0 0; color: var(--brown); font-size: clamp(5.5rem, 12vw, 9rem); line-height: 1; }
        h1 { margin: .3em 0; color: var(--brown); font-size: clamp(1.75rem, 4vw, 3rem); }
        p { line-height: 1.6; }
        :lang(my) h1 { font-family: "Myanmar Text", "Noto Sans Myanmar", Padauk, sans-serif; font-size: clamp(1.35rem, 3vw, 2.25rem); line-height: 1.6; }
        :lang(my) p:not(.code, .brand) { line-height: 1.9; }
        nav { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 26px; }
        nav a {
            flex: 0 1 auto;
            padding: 10px 16px;
            border: 1px solid var(--brown);
            border-radius: 4px;
            background: var(--brown);
            color: var(--paper);
            font-weight: 700;
            text-align: center;
            text-decoration: none;
        }
        nav a + a { color: var(--brown); background: transparent; }
        nav a:hover { text-decoration: underline; }
        nav a:focus-visible { outline: 3px solid var(--clay); outline-offset: 4px; }
        .scene {
            display: grid;
            place-items: center;
            min-height: 430px;
            background: radial-gradient(ellipse at 43% 27%, #f5e6d1, transparent 60%),
                linear-gradient(145deg, #e6d7c4, #af8568);
        }
        .scene svg { display: block; width: min(92%, 492px); height: auto; }
        @media (max-width: 760px) {
            body { place-items: start center; }
            main { grid-template-columns: minmax(0, 1fr); }
            .scene { min-height: 0; }
            .scene svg { width: min(78%, 330px); }
        }
        @media (max-width: 440px) { nav a { flex: 1 1 100%; } }
    </style>
</head>
<body>
    <main aria-labelledby="page-title">
        <section>
            <p class="brand">Furnish<span>Me</span></p>
            <p class="code"><?= $status ?></p>
            <h1 id="page-title"><?= locale_html('error_title_' . $suffix) ?></h1>
            <p><?= locale_html('error_detail_' . $suffix) ?></p>
            <?php if ($showRecovery): ?>
                <p><?= locale_html('error_check_saved_result') ?></p>
            <?php endif; ?>
            <nav aria-label="<?= locale_html('ui_helpful_links') ?>">
                <a href="<?= htmlspecialchars($shopUrl, ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_back_to_shop') ?></a>
                <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>"><?= locale_html('ui_go_home') ?></a>
            </nav>
        </section>
        <div class="scene" aria-hidden="true">
            <svg viewBox="0 0 500 440" focusable="false">
                <path d="M0 342h500v98H0z" fill="#ba957b"/>
                <ellipse cx="252" cy="370" rx="220" ry="33" fill="#51382c" opacity=".15"/>
                <path d="M113 109h133v147H113z" fill="#765744"/>
                <path d="M119 115h121v135H119z" fill="#f8e9d5"/>
                <path d="M129 206l34-45 30 36 17-20 20 29v34H129z" fill="#a97760"/>
                <circle cx="208" cy="146" r="14" fill="#d7af72"/>
                <path d="M377 159h8v198h-8zM349 151h64l18 52h-100z" fill="#664739"/>
                <path d="M353 155h56l15 42h-86z" fill="#f8e5bf"/>
                <rect x="152" y="230" width="168" height="108" rx="27" fill="#a66c4c"/>
                <rect x="160" y="239" width="152" height="70" rx="22" fill="#c68b67"/>
                <path d="M142 327h16l-6 40h-9zm171 0h15l2 40h-10z" fill="#58392e"/>
                <rect x="127" y="281" width="220" height="58" rx="17" fill="#aa6e50"/>
                <rect x="156" y="290" width="162" height="28" rx="11" fill="#dcab83"/>
                <path d="M73 357c10-32 6-58-11-90m14 67c5-34 19-51 31-56" fill="none" stroke="#56634b" stroke-width="5"/>
                <path d="M60 287c-18-4-23-19-18-35 20 8 29 20 18 35zm33 11c-1-21 13-29 29-29-4 19-14 29-29 29z" fill="#687457"/>
                <path d="M57 337h39l-6 32H63z" fill="#885b49"/>
            </svg>
        </div>
    </main>
</body>
</html>
