<!DOCTYPE html>
<html lang="es" @class(['dark' => ($appearance ?? 'system') === 'dark'])>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="prodenya-user-id" content="{{ auth()->id() }}">
    @endauth

    <script>
        (function() {
            let stored = null;
            try {
                stored = localStorage.getItem('appearance');
            } catch (e) {}
            const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('appearance='));
            const cookieAppearance = cookie ? decodeURIComponent(cookie.slice('appearance='.length)) : null;
            const appearance = ['light', 'dark', 'system'].includes(stored)
                ? stored
                : (['light', 'dark', 'system'].includes(cookieAppearance) ? cookieAppearance : '{{ $appearance ?? "system" }}');

            document.documentElement.classList.toggle(
                'dark',
                appearance === 'dark' || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches),
            );
        })();
    </script>

    <title>@yield('title', 'PRODENYA')</title>
    <meta name="description" content="@yield('description', 'Sistema de Promoción y Protección de los Derechos de Niños, Niñas y Adolescentes')">
    <link rel="icon" type="image/png" href="{{ asset('assets/img/SN.png') }}">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

        @vite('resources/css/app.css')
        @viteReactRefresh
        @if (isset($page))
            @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
            <x-inertia::head />
        @endif
        @vite('resources/js/site-header.tsx')

    {{--
        Navegación institucional según los criterios de Poncho (Argentina.gob.ar):
        identidad visible, navegación por tareas, lenguaje claro, foco siempre visible
        y sin animaciones decorativas.
    --}}
    <style>
        :root {
            --brand: #2c4a5e;
            --brand-dark: #173247;
            --ink: #2b2f36;
            --surface: #ffffff;
            --page: #f4f6f5;
            --line: #dce3df;
            --shadow: 0 16px 40px rgba(23, 50, 71, 0.1);
            --site-header-height: 64px;
            --sidebar-width: 264px;
            --sidebar-compact-width: 72px;
            --nav-bg: #173247;
            --nav-text: rgba(255, 255, 255, 0.8);
            --nav-muted: rgba(255, 255, 255, 0.55);
            --nav-line: rgba(255, 255, 255, 0.1);
            --nav-hover: rgba(255, 255, 255, 0.08);
            --nav-active: rgba(255, 255, 255, 0.13);
            --nav-accent: #9ce0bf;
        }

        html.dark {
            --ink: #edf6fb;
            --surface: #172832;
            --page: #101a20;
            --line: #304753;
            --shadow: 0 16px 40px rgba(0, 0, 0, 0.28);
            --nav-bg: #132a38;
        }

        * { box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        body {
            background: var(--page);
            color: var(--ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            margin: 0;
            min-height: 100vh;
        }

        .site-shell { background: var(--page); min-height: 100vh; position: relative; }
        .site-page { display: flex; flex-direction: column; min-height: 100vh; }
        .site-main { min-height: calc(100vh - var(--site-header-height)); }

        /* ---------- Encabezado institucional ---------- */

        .site-header {
            background: var(--nav-bg);
            border-bottom: 1px solid var(--nav-line);
            color: #fff;
            position: sticky;
            top: 0;
            z-index: 30;
        }

        .site-header-inner {
            align-items: center;
            display: flex;
            gap: 12px;
            min-height: 64px;
            padding: 8px 20px 8px 12px;
        }

        .site-header :focus-visible,
        .site-sidebar :focus-visible,
        .site-mobile-bottom-nav :focus-visible {
            outline: 2px solid var(--nav-accent);
            outline-offset: 2px;
        }

        .brand-lockup {
            align-items: center;
            background: transparent;
            border: 0;
            border-radius: 6px;
            color: #fff;
            display: inline-flex;
            font: inherit;
            gap: 12px;
            min-height: 48px;
            min-width: 0;
            padding: 4px 10px 4px 6px;
            text-align: left;
            text-decoration: none;
        }

        button.brand-lockup { cursor: pointer; transition: background-color 150ms ease; }
        button.brand-lockup:hover { background: var(--nav-hover); }
        .brand-toggle-indicator { color: rgba(255, 255, 255, 0.6); flex-shrink: 0; font-size: 12px; margin-left: 4px; transition: transform 200ms ease; }
        .brand-lockup[aria-expanded='false'] .brand-toggle-indicator { transform: rotate(180deg); }

        .brand-mark { flex: 0 0 40px; height: 40px; object-fit: contain; width: 40px; }
        .brand-divider { background: rgba(255, 255, 255, 0.28); flex-shrink: 0; height: 32px; width: 1px; }
        .brand-copy { min-width: 0; }
        .brand-name { display: block; font-size: 18px; font-weight: 700; letter-spacing: 0.08em; line-height: 1.1; }

        .site-header-tools { align-items: center; display: flex; flex-shrink: 0; gap: 6px; margin-left: auto; }

        .site-header-icon {
            align-items: center;
            background: transparent;
            border: 1px solid transparent;
            border-radius: 6px;
            color: rgba(255, 255, 255, 0.85);
            cursor: pointer;
            display: inline-flex;
            font-size: 20px;
            height: 44px;
            justify-content: center;
            position: relative;
            transition: background-color 150ms ease;
            width: 44px;
        }

        .site-header-icon:hover { background: var(--nav-hover); color: #fff; }
        .site-header-icon[aria-expanded='true'] { background: var(--nav-active); color: #fff; }
        .site-header-icon .site-count-badge { border: 2px solid var(--nav-bg); position: absolute; right: 1px; top: 3px; }

        .site-header-quick-link {
            align-items: center;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 6px;
            color: #fff;
            display: inline-flex;
            font-size: 15px;
            font-weight: 600;
            gap: 8px;
            min-height: 44px;
            padding: 0 14px;
            text-decoration: none;
        }

        .site-header-quick-link:hover { background: var(--nav-hover); }

        .site-count-badge {
            align-items: center;
            background: #c2414f;
            border-radius: 999px;
            color: #fff;
            display: inline-flex;
            font-size: 11px;
            font-weight: 700;
            height: 18px;
            justify-content: center;
            line-height: 1;
            min-width: 18px;
            padding: 0 5px;
        }

        .site-count-badge[hidden] { display: none; }

        /* ---------- Menú de la cuenta ---------- */

        .site-user-menu { position: relative; }
        .site-user-menu-trigger { align-items: center; border-radius: 6px; color: #fff; cursor: pointer; display: flex; gap: 10px; list-style: none; min-height: 44px; padding: 3px 8px 3px 10px; transition: background-color 150ms ease; }
        .site-user-menu-trigger::-webkit-details-marker { display: none; }
        .site-user-menu-trigger:hover, .site-user-menu[open] .site-user-menu-trigger { background: var(--nav-hover); }
        .site-user-menu-identity { display: flex; flex-direction: column; line-height: 1.15; max-width: 180px; text-align: right; }
        .site-user-menu-trigger-name { color: #fff; font-size: 14px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-user-menu-trigger-role { color: rgba(255, 255, 255, 0.68); font-size: 12px; margin-top: 3px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-user-avatar { align-items: center; background: #fff; border-radius: 50%; color: var(--brand-dark); display: flex; flex-shrink: 0; font-size: 13px; font-weight: 700; height: 36px; justify-content: center; width: 36px; }
        .site-user-avatar-image { object-fit: cover; }
        .site-user-avatar-wrap { display: flex; flex-shrink: 0; position: relative; }
        .site-user-avatar-wrap .site-count-badge { border: 2px solid var(--nav-bg); position: absolute; right: -7px; top: -5px; }
        .site-user-menu-chevron { color: rgba(255, 255, 255, 0.62); font-size: 11px; transition: transform 150ms ease; }
        .site-user-menu[open] .site-user-menu-chevron { transform: rotate(180deg); }

        .site-popover {
            background: #fff;
            border: 1px solid #e3e9e6;
            border-radius: 8px;
            box-shadow: 0 12px 32px rgba(18, 52, 67, 0.14);
            color: #2b2f36;
            position: absolute;
            right: 0;
            top: calc(100% + 8px);
            z-index: 45;
        }

        .site-popover[hidden] { display: none; }
        .site-user-menu-panel { padding: 6px; width: 240px; }
        .site-user-menu-panel.is-showing-avisos { padding: 0; width: 360px; }
        .site-user-menu-panel.is-showing-avisos .site-user-menu-main { display: none; }
        .site-user-menu-section { border-bottom: 1px solid #edf1ef; margin-bottom: 4px; padding-bottom: 4px; }
        .site-user-menu-label { flex: 1; }
        .site-user-menu-header { border-bottom: 1px solid #edf1ef; margin-bottom: 4px; padding: 8px 10px 10px; }
        .site-user-menu-header strong { display: block; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-user-menu-header span { color: #71828a; display: block; font-size: 12px; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-user-menu-link { align-items: center; background: transparent; border: 0; border-radius: 6px; color: #2c4a5e; cursor: pointer; display: flex; font: inherit; font-size: 14px; font-weight: 500; gap: 10px; min-height: 40px; padding: 6px 10px; text-align: left; text-decoration: none; width: 100%; }
        .site-user-menu-link i { color: #71828a; font-size: 15px; width: 16px; }
        .site-user-menu-link:hover, .site-user-menu-link:focus-visible { background: #f2f6f4; outline: none; }
        .site-user-menu-logout-form { border-top: 1px solid #edf1ef; margin-top: 4px; padding-top: 4px; }
        .site-user-menu-logout, .site-user-menu-logout i { color: #9b5964; }
        .site-user-menu-logout:hover, .site-user-menu-logout:focus-visible { background: #fcf3f4; }

        /* ---------- Notificaciones ---------- */

        .site-avisos-panel[hidden] { display: none; }
        .site-avisos-head { align-items: center; border-bottom: 1px solid #edf1ef; display: flex; gap: 6px; padding: 8px 12px 8px 6px; }
        .site-avisos-head h2 { flex: 1; font-size: 14px; font-weight: 700; margin: 0; }
        .site-avisos-back { align-items: center; background: transparent; border: 0; border-radius: 6px; color: #2c4a5e; cursor: pointer; display: inline-flex; height: 32px; justify-content: center; width: 32px; }
        .site-avisos-back:hover, .site-avisos-back:focus-visible { background: #f2f6f4; outline: none; }
        .site-avisos-all { background: transparent; border: 0; border-radius: 6px; color: #397461; cursor: pointer; font: inherit; font-size: 12px; font-weight: 600; padding: 6px 8px; }
        .site-avisos-all:hover, .site-avisos-all:focus-visible { background: #eef6f1; outline: none; }
        .site-avisos-all[hidden] { display: none; }
        .site-avisos-list { list-style: none; margin: 0; max-height: 380px; overflow-y: auto; padding: 6px; }
        .site-aviso { border-radius: 6px; color: #2c4a5e; cursor: pointer; display: block; padding: 8px 10px 8px 26px; position: relative; text-decoration: none; }
        .site-aviso:hover, .site-aviso:focus-visible { background: #f2f6f4; outline: none; }
        .site-aviso.is-unread::before { background: #c2414f; border-radius: 999px; content: ''; height: 7px; left: 10px; position: absolute; top: 14px; width: 7px; }
        .site-aviso-title { display: block; font-size: 13px; font-weight: 600; line-height: 1.3; }
        .site-aviso:not(.is-unread) .site-aviso-title { color: #71828a; font-weight: 500; }
        .site-aviso-text { color: #71828a; display: -webkit-box; font-size: 12px; line-height: 1.35; margin-top: 2px; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
        .site-aviso-time { color: #5f6f76; display: block; font-size: 11px; margin-top: 3px; }
        .site-avisos-empty { color: #71828a; font-size: 13px; padding: 14px 10px; text-align: center; }

        .dark .site-popover { background: #152532; border-color: #294252; color: #edf6fb; }
        .dark .site-user-menu-header, .dark .site-user-menu-section, .dark .site-avisos-head, .dark .site-user-menu-logout-form { border-color: #294252; }
        .dark .site-user-menu-header span, .dark .site-user-menu-link i, .dark .site-aviso-text,
        .dark .site-aviso:not(.is-unread) .site-aviso-title, .dark .site-avisos-empty, .dark .site-aviso-time { color: #93a8b3; }
        .dark .site-user-menu-link, .dark .site-aviso, .dark .site-avisos-back { color: #dbe7ee; }
        .dark .site-user-menu-link:hover, .dark .site-user-menu-link:focus-visible,
        .dark .site-aviso:hover, .dark .site-aviso:focus-visible, .dark .site-avisos-all:hover, .dark .site-avisos-back:hover { background: #1c3544; }
        .dark .site-avisos-all { color: #9ccfb2; }
        .dark .site-user-menu-logout, .dark .site-user-menu-logout i { color: #e8a3ae; }
        .dark .site-user-menu-logout:hover { background: #2a2228; }

        /* ---------- Menú lateral ---------- */

        .site-sidebar {
            background: var(--nav-bg);
            border-right: 1px solid var(--nav-line);
            bottom: 0;
            color: #fff;
            display: flex;
            flex-direction: column;
            left: 0;
            overflow-x: hidden;
            overflow-y: auto;
            overscroll-behavior: contain;
            position: fixed;
            top: var(--site-header-height);
            width: var(--sidebar-width);
            z-index: 25;
        }

        .site-sidebar::-webkit-scrollbar { width: 8px; }
        .site-sidebar::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.14); border-radius: 999px; }

        .site-sidebar-backdrop { display: none; }
        .site-sidebar-nav { display: flex; flex: 1 0 auto; flex-direction: column; padding: 12px 10px; }
        .site-sidebar-group + .site-sidebar-group { border-top: 1px solid var(--nav-line); margin-top: 10px; padding-top: 10px; }
        .site-sidebar-label { color: var(--nav-muted); font-size: 12px; font-weight: 600; margin: 0; padding: 4px 12px 6px; white-space: nowrap; }

        .site-sidebar-link {
            align-items: center;
            border-radius: 6px;
            color: var(--nav-text);
            display: flex;
            font-size: 15px;
            font-weight: 500;
            gap: 12px;
            min-height: 44px;
            padding: 8px 12px;
            position: relative;
            text-decoration: none;
            transition: background-color 150ms ease, color 150ms ease;
        }

        .site-sidebar-link i { color: rgba(255, 255, 255, 0.7); flex: 0 0 20px; font-size: 18px; text-align: center; }
        .site-sidebar-link:hover { background: var(--nav-hover); color: #fff; }
        .site-sidebar-link.is-active { background: var(--nav-active); box-shadow: inset 3px 0 0 var(--nav-accent); color: #fff; font-weight: 600; }
        .site-sidebar-link.is-active i { color: var(--nav-accent); }
        .site-sidebar .site-sidebar-link:focus-visible { outline-offset: -2px; }
        .site-sidebar-text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .site-sidebar-footer { border-top: 1px solid var(--nav-line); padding: 10px; }

        /* ---------- Escritorio y tablet: barra de íconos ---------- */

        @media (min-width: 768px) {
            .site-sidebar ~ .site-page .site-main,
            .site-sidebar ~ .site-page [data-site-footer] { margin-left: var(--sidebar-width); }
            /* Compacto: solo íconos. Se despliega por encima del contenido (mouse, teclado o toque en el logo en tablets). */
            .site-shell.sidebar-compact { --sidebar-width: var(--sidebar-compact-width); }
            /* Los ítems no se mueven al desplegar: el ícono queda centrado en la barra de 72px
               y los textos y rótulos conservan su lugar, solo se vuelven invisibles. */
            .site-sidebar-link { padding-left: 16px; }
            .site-shell.sidebar-compact:not(.sidebar-peek) .site-sidebar-label,
            .site-shell.sidebar-compact:not(.sidebar-peek) .site-sidebar-text { opacity: 0; visibility: hidden; }
            .site-shell.sidebar-compact:not(.sidebar-peek) .site-sidebar-link .site-count-badge { font-size: 0; height: 10px; left: 32px; min-width: 10px; padding: 0; position: absolute; top: 7px; }
            .site-shell.sidebar-ready .site-sidebar-label,
            .site-shell.sidebar-ready .site-sidebar-text { transition: opacity 150ms ease; }
            .site-shell.sidebar-peek .site-sidebar { box-shadow: 12px 0 32px rgba(10, 29, 40, 0.25); width: 264px; }
            .site-sidebar-backdrop { background: rgba(10, 29, 40, 0.38); bottom: 0; display: block; left: 0; opacity: 0; pointer-events: none; position: fixed; right: 0; top: var(--site-header-height); z-index: 24; }
            .site-shell.sidebar-peek .site-sidebar-backdrop { opacity: 1; pointer-events: auto; }
            .site-shell.sidebar-ready .site-sidebar { transition: width 200ms ease, box-shadow 200ms ease; }
            .site-shell.sidebar-ready .site-sidebar-backdrop { transition: opacity 200ms ease; }
            .site-shell.sidebar-ready .site-main,
            .site-shell.sidebar-ready [data-site-footer] { transition: margin-left 200ms ease; }
        }

        @media (max-width: 920px) {
            .site-header-inner { gap: 8px; padding: 8px 12px; }
            .site-user-menu-identity, .site-user-menu-chevron { display: none; }
            .site-user-menu-trigger { padding: 4px; }
            .site-popover { position: fixed; right: 12px; top: calc(var(--site-header-height) + 4px); }
            .site-user-menu-panel { width: min(260px, calc(100vw - 24px)); }
            .site-user-menu-panel.is-showing-avisos { width: min(360px, calc(100vw - 24px)); }
        }

        /* ---------- Celular: barra inferior y menú lateral ---------- */

        .site-mobile-bottom-nav, .site-sheet, .site-sheet-backdrop { display: none; }

        @media (max-width: 767px) {
            .site-sidebar, .site-sidebar-backdrop { display: none; }

            /* El encabezado se esconde al bajar y reaparece al subir. */
            .site-shell.sidebar-ready .site-header { transition: transform 220ms ease; }
            .site-shell.header-hidden .site-header { transform: translateY(-100%); }

            [data-site-footer] { padding-bottom: calc(72px + env(safe-area-inset-bottom)); }

            .site-mobile-bottom-nav {
                background: var(--nav-bg);
                border-top: 1px solid var(--nav-line);
                bottom: 0;
                display: grid;
                gap: 2px;
                grid-auto-columns: minmax(0, 1fr);
                grid-auto-flow: column;
                left: 0;
                padding: 4px max(6px, env(safe-area-inset-right)) calc(4px + env(safe-area-inset-bottom)) max(6px, env(safe-area-inset-left));
                position: fixed;
                right: 0;
                z-index: 39;
            }

            /* Mientras se escribe, la barra se oculta para no tapar campos ni botones. */
            .site-shell.is-typing .site-mobile-bottom-nav { display: none; }
            .site-shell.is-typing [data-site-footer] { padding-bottom: 0; }

            .site-mobile-bottom-link {
                align-items: center;
                background: transparent;
                border: 0;
                border-radius: 6px;
                color: rgba(255, 255, 255, 0.72);
                cursor: pointer;
                display: flex;
                flex-direction: column;
                font: inherit;
                font-size: 12px;
                font-weight: 600;
                gap: 4px;
                justify-content: center;
                min-height: 56px;
                min-width: 0;
                padding: 6px 4px;
                position: relative;
                text-decoration: none;
            }

            .site-mobile-bottom-link span:not(.site-count-badge) { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .site-mobile-bottom-link i { font-size: 20px; line-height: 1; }
            .site-mobile-bottom-link.is-active, .site-mobile-bottom-link[aria-expanded='true'] { background: var(--nav-active); color: #fff; }
            .site-mobile-bottom-link.is-active i { color: var(--nav-accent); }
            .site-mobile-bottom-link .site-count-badge { border: 2px solid var(--nav-bg); left: calc(50% + 4px); position: absolute; top: 3px; }

            .site-sheet-backdrop { background: rgba(10, 29, 40, 0.45); display: block; inset: 0; opacity: 0; pointer-events: none; position: fixed; z-index: 55; }
            .site-shell.sheet-open .site-sheet-backdrop { opacity: 1; pointer-events: auto; }
            .site-shell.sidebar-ready .site-sheet-backdrop { transition: opacity 220ms ease; }

            /* Menú lateral: las mismas opciones que el menú de escritorio, desde la izquierda. */
            .site-sheet {
                background: var(--nav-bg);
                bottom: 0;
                box-shadow: 16px 0 40px rgba(10, 29, 40, 0.28);
                color: #fff;
                display: flex;
                flex-direction: column;
                left: 0;
                max-width: 86vw;
                padding: env(safe-area-inset-top) 0 env(safe-area-inset-bottom) env(safe-area-inset-left);
                position: fixed;
                top: 0;
                touch-action: pan-y;
                transform: translateX(-100%);
                visibility: hidden;
                width: 304px;
                z-index: 60;
            }

            .site-shell.sidebar-ready .site-sheet { transition: transform 260ms cubic-bezier(0.22, 1, 0.36, 1), visibility 0s linear 260ms; }
            .site-shell.sheet-open .site-sheet { transform: translateX(var(--sheet-drag, 0px)); transition: transform 260ms cubic-bezier(0.22, 1, 0.36, 1); visibility: visible; }
            .site-shell.sheet-open .site-sheet.is-dragging { transition: none; }
            .site-sheet :focus-visible { outline: 2px solid var(--nav-accent); outline-offset: -2px; }

            .site-sheet-head { align-items: center; border-bottom: 1px solid var(--nav-line); display: flex; justify-content: space-between; min-height: 60px; padding: 8px 8px 8px 18px; }
            .site-sheet-brand { align-items: center; display: inline-flex; font-size: 16px; font-weight: 700; gap: 10px; letter-spacing: 0.06em; }
            .site-sheet-brand img { height: 30px; width: auto; }
            .site-sheet-close { align-items: center; background: transparent; border: 0; border-radius: 8px; color: var(--nav-text); cursor: pointer; display: inline-flex; font-size: 18px; height: 44px; justify-content: center; width: 44px; }
            .site-sheet-close:hover { background: var(--nav-hover); color: #fff; }

            /* La lista desplazable también tiene que permitir solo el gesto vertical, para que deslizar a la izquierda cierre el menú. */
            .site-sheet-body { flex: 1; overflow-y: auto; overscroll-behavior: contain; padding: 12px 10px 16px; touch-action: pan-y; }

            .site-sheet:focus { outline: none; }
            .site-sheet-user { align-items: center; background: var(--nav-hover); border-radius: 10px; color: #fff; display: flex; gap: 12px; margin-bottom: 12px; min-height: 60px; padding: 10px 12px; }
            .site-sheet-avatar { align-items: center; background: #9ce0bf; border-radius: 999px; color: #173247; display: inline-flex; flex: 0 0 40px; font-size: 14px; font-weight: 700; height: 40px; justify-content: center; object-fit: cover; width: 40px; }
            .site-sheet-user-text { display: flex; flex-direction: column; min-width: 0; }
            .site-sheet-user-text strong { font-size: 15px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .site-sheet-user-text span { color: var(--nav-text); font-size: 13px; }

            .site-sheet-group + .site-sheet-group, .site-sheet-account { border-top: 1px solid var(--nav-line); margin-top: 8px; padding-top: 8px; }
            .site-sheet-label { color: var(--nav-muted); font-size: 12px; font-weight: 600; margin: 0; padding: 6px 12px; }

            .site-sheet-link { align-items: center; background: transparent; border: 0; border-radius: 8px; color: var(--nav-text); cursor: pointer; display: flex; font: inherit; font-size: 15px; font-weight: 500; gap: 14px; min-height: 48px; padding: 0 12px; text-align: left; text-decoration: none; width: 100%; }
            .site-sheet-link i { color: rgba(255, 255, 255, 0.7); flex: 0 0 22px; font-size: 19px; text-align: center; }
            .site-sheet-link:hover { background: var(--nav-hover); color: #fff; }
            .site-sheet-link.is-active { background: var(--nav-active); box-shadow: inset 3px 0 0 var(--nav-accent); color: #fff; font-weight: 600; }
            .site-sheet-link.is-active i { color: var(--nav-accent); }
            .site-sheet-text { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

            .site-sheet-foot { border-top: 1px solid var(--nav-line); padding: 8px 10px; }
            .site-sheet-link.is-logout, .site-sheet-link.is-logout i { color: #f2b8a8; }
        }

        @media (max-width: 480px) {
            .brand-divider { display: none; }
            .brand-name { font-size: 16px; letter-spacing: 0.06em; }
        }

        /* Las páginas con layout propio (Estadísticas) ocultan el encabezado y el menú institucional. */
        .site-shell.has-own-layout { --site-header-height: 0px; }
        .site-shell.has-own-layout .site-header,
        .site-shell.has-own-layout .site-sidebar,
        .site-shell.has-own-layout .site-sidebar-backdrop,
        .site-shell.has-own-layout .site-mobile-bottom-link--more { display: none !important; }
        .site-shell.has-own-layout .site-page .site-main,
        .site-shell.has-own-layout .site-page [data-site-footer] { margin-left: 0; }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: 0.01ms !important; animation-iteration-count: 1 !important; scroll-behavior: auto !important; transition-duration: 0.01ms !important; }
        }
    </style>

    @stack('styles')
</head>

<body>
    @php
        $mensajesSinLeer = auth()->check()
            ? (int) (isset($page) ? data_get($page, 'props.comunicacionNoLeidos', 0) : auth()->user()->mensajesSinLeer())
            : 0;
        $avisosSinLeer = auth()->check()
            ? (int) (isset($page) ? data_get($page, 'props.notificacionesNoLeidas', 0) : ($frontendNotificacionesNoLeidas ?? auth()->user()->avisosSinLeer()))
            : 0;

        $usuarioNav = auth()->user();
        $rolesConsulta = ['admin', 'operador', 'consulta', 'oficios', 'coordinador', 'profesional', 'administrativo'];
        $rolesOperativos = ['admin', 'operador', 'oficios', 'coordinador', 'profesional', 'administrativo'];
        $puede = fn (array $roles): bool => $usuarioNav?->tieneRol(...$roles) ?? false;
        $puedeReuna = $puede(['admin', 'administrativo']);
        // Contador cacheado unos minutos; si la tabla todavía no existe en el servidor, no rompe el menú.
        $pendientesReuna = $puedeReuna
            ? (int) rescue(fn () => app(\App\Services\Reuna\ReunaPendientesService::class)->contar($usuarioNav), 0, false)
            : 0;

        /**
         * Menú principal agrupado por tarea. Cada ítem se muestra solo si la ruta existe y el rol tiene acceso.
         *
         * @var array<int, array{label: ?string, items: array<int, array{label: string, route: string, icon: string, active: array<int, string>, visible: bool, badge?: int, contador?: int}>}> $navegacion
         */
        $navegacion = collect([
            ['label' => null, 'items' => [
                ['label' => 'Inicio', 'route' => 'home', 'icon' => 'bi-house', 'active' => ['home'], 'visible' => true],
            ]],
            ['label' => 'Casos', 'items' => [
                ['label' => 'Legajos', 'route' => 'legajos.index', 'icon' => 'bi-folder2-open', 'active' => ['legajos.*', 'mayores18.*'], 'visible' => $puede($rolesConsulta)],
                ['label' => 'Actas', 'route' => 'actas.index', 'icon' => 'bi-file-earmark-text', 'active' => ['actas.*'], 'visible' => $puede(\App\Models\Acta::ROLES)],
                ['label' => 'Tareas', 'route' => 'tareas.index', 'icon' => 'bi-check2-square', 'active' => ['tareas.*'], 'visible' => $puede($rolesOperativos)],
                ['label' => 'Pendientes REUNA', 'route' => 'reuna.pendientes', 'icon' => 'bi-cloud-upload', 'active' => ['reuna.*'], 'visible' => $puedeReuna, 'contador' => $pendientesReuna],
            ]],
            ['label' => 'Comunicación', 'items' => [
                ['label' => 'Correo institucional', 'route' => 'mailbox.index', 'icon' => 'bi-envelope', 'active' => ['mailbox.*'], 'visible' => $puede(['admin', 'oficios', 'coordinador'])],
            ]],
            ['label' => 'Análisis', 'items' => [
                ['label' => 'Estadísticas', 'route' => 'estadisticas', 'icon' => 'bi-bar-chart-line', 'active' => ['estadisticas*'], 'visible' => $puede($rolesConsulta)],
            ]],
            ['label' => 'Administración', 'items' => [
                ['label' => 'Panel administrativo', 'route' => 'admin.home', 'icon' => 'bi-speedometer2', 'active' => ['admin.home'], 'visible' => $puede(['admin'])],
                ['label' => 'Auditoría', 'route' => 'admin.auditoria.index', 'icon' => 'bi-clipboard2-check', 'active' => ['admin.auditoria.*'], 'visible' => $puede(['admin'])],
            ]],
        ])
            ->map(fn (array $grupo): array => [
                ...$grupo,
                'items' => array_values(array_filter($grupo['items'], fn (array $item): bool => $item['visible'] && Route::has($item['route']))),
            ])
            ->filter(fn (array $grupo): bool => $grupo['items'] !== [])
            ->values();

        /* Mensajes, notificaciones y agenda viven en el menú de usuario de la derecha. */
        $menuUsuarioMensajes = $puede($rolesConsulta) && Route::has('comunicacion.index');
        $menuUsuarioAgenda = $puede(['admin', 'coordinador', 'profesional', 'administrativo']) && Route::has('agenda.index');
        $menuUsuarioNotificaciones = Route::has('notificaciones.index');
        $pendientesUsuario = ($menuUsuarioNotificaciones ? $avisosSinLeer : 0) + ($menuUsuarioMensajes ? $mensajesSinLeer : 0);

        /* Celular: los 4 accesos más usados van en la barra inferior; el menú lateral tiene todas las opciones. */
        $itemsVisibles = $navegacion->flatMap(fn (array $grupo): array => $grupo['items'])->keyBy('route');
        $barraInferior = collect(['home', 'legajos.index', 'tareas.index', 'actas.index', 'estadisticas'])
            ->filter(fn (string $ruta): bool => $itemsVisibles->has($ruta))
            ->take(4)
            ->map(fn (string $ruta): array => $itemsVisibles[$ruta])
            ->values();
    @endphp
    <div @class(['site-shell', 'has-own-layout' => request()->is('estadisticas', 'estadisticas/*')]) id="site-shell">
        <script>
            (() => {
                let preferencia = null;
                try { preferencia = localStorage.getItem('prodenya.sidebar'); } catch (e) {}
                if (/^\/estadisticas(\/|$)/.test(window.location.pathname)) return;
                const escritorio = window.matchMedia('(min-width: 1021px)').matches;
                const tablet = window.matchMedia('(min-width: 768px) and (max-width: 1020px)').matches;
                if (tablet || (escritorio && preferencia !== 'expandida')) {
                    document.getElementById('site-shell').classList.add('sidebar-compact');
                }
            })();
        </script>

        @auth
            <aside class="site-sidebar" id="site-sidebar" aria-label="Menú principal">
                <nav class="site-sidebar-nav" aria-label="Navegación principal">
                    @foreach ($navegacion as $grupo)
                        <div class="site-sidebar-group">
                            @if ($grupo['label'])
                                <p class="site-sidebar-label">{{ $grupo['label'] }}</p>
                            @endif
                            @foreach ($grupo['items'] as $item)
                                @php
                                    $activo = request()->routeIs(...$item['active']);
                                @endphp
                                <a href="{{ route($item['route']) }}" @class(['site-sidebar-link', 'is-active' => $activo]) @if ($activo) aria-current="page" @endif>
                                    <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <span class="site-sidebar-text">{{ $item['label'] }}</span>
                                    @if (array_key_exists('badge', $item))
                                        <span class="site-count-badge" data-unread-messages @if (! $item['badge']) hidden @endif>{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                    @endif
                                    @if (array_key_exists('contador', $item))
                                        <span class="site-count-badge" @if (! $item['contador']) hidden @endif>{{ $item['contador'] > 99 ? '99+' : $item['contador'] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </nav>

                @if (Route::has('manual.download'))
                    <div class="site-sidebar-footer">
                        <a href="{{ route('manual.download') }}" class="site-sidebar-link">
                            <i class="bi bi-question-circle" aria-hidden="true"></i>
                            <span class="site-sidebar-text">Manual de usuario</span>
                        </a>
                    </div>
                @endif
            </aside>
            <div class="site-sidebar-backdrop" data-peek-close aria-hidden="true"></div>
        @endauth

        <div class="site-page">
        <header class="site-header">
            <div class="site-header-inner">
                {{-- Con sesión iniciada, la marca abre y cierra el menú lateral. --}}
                @auth
                    <button type="button" class="brand-lockup site-header-brand" data-sidebar-toggle data-label-prefix="PRODENYA" aria-controls="site-sidebar" aria-expanded="true" aria-label="PRODENYA: contraer el menú">
                @else
                    <a href="{{ route('home') }}" class="brand-lockup site-header-brand" aria-label="PRODENYA, ir al inicio">
                @endauth
                    <img src="{{ asset('assets/img/SN.png') }}" class="brand-mark" alt="">
                    <span class="brand-divider" aria-hidden="true"></span>
                    <span class="brand-copy">
                        <span class="brand-name">PRODENYA</span>
                    </span>
                @auth
                        <i class="bi bi-chevron-left brand-toggle-indicator" aria-hidden="true"></i>
                    </button>
                @else
                    </a>
                @endauth

                <div class="site-header-tools">
                    @auth
                        <div
                            data-site-header-extras
                            data-mode="{{ isset($page) ? 'inertia' : 'standalone' }}"
                            data-passkey-enabled="{{ (isset($page) ? data_get($page, 'props.showPasskeyNotice', false) : ($showPasskeyNotice ?? false)) ? '1' : '0' }}"
                            data-passkey-password-confirmed="{{ (isset($page) ? data_get($page, 'props.passkeyPasswordConfirmed', false) : ($passkeyPasswordConfirmed ?? false)) ? '1' : '0' }}"
                        ></div>
                        @php
                            $headerUser = auth()->user();
                            $headerInitials = collect(explode(' ', trim($headerUser->name)))
                                ->filter()
                                ->take(2)
                                ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
                                ->join('');
                            $headerRole = $headerUser->rol?->nombre;
                        @endphp

                        <details class="site-user-menu" data-disclosure data-notifications>
                            <summary class="site-user-menu-trigger" aria-label="Abrir el menú de {{ $headerUser->name }}" aria-expanded="false">
                                <span class="site-user-menu-identity">
                                    <span class="site-user-menu-trigger-name">{{ $headerUser->name }}</span>
                                    @if ($headerRole)
                                        <span class="site-user-menu-trigger-role">{{ ucfirst($headerRole) }}</span>
                                    @endif
                                </span>
                                <span class="site-user-avatar-wrap">
                                    @if ($headerUser->avatar)
                                        <img src="{{ $headerUser->avatar }}" class="site-user-avatar site-user-avatar-image" alt="">
                                    @else
                                        <span class="site-user-avatar" aria-hidden="true">{{ $headerInitials }}</span>
                                    @endif
                                    <span class="site-count-badge" data-unread-total data-include-avisos="{{ $menuUsuarioNotificaciones ? '1' : '0' }}" data-include-messages="{{ $menuUsuarioMensajes ? '1' : '0' }}" @if (! $pendientesUsuario) hidden @endif>{{ $pendientesUsuario > 99 ? '99+' : $pendientesUsuario }}</span>
                                </span>
                                <i class="bi bi-chevron-down site-user-menu-chevron" aria-hidden="true"></i>
                            </summary>
                            <div class="site-popover site-user-menu-panel" data-user-menu-panel>
                                <div class="site-user-menu-main">
                                    <div class="site-user-menu-header">
                                        <strong>{{ $headerUser->name }}</strong>
                                        <span>{{ $headerUser->email }}</span>
                                    </div>
                                    @if ($menuUsuarioNotificaciones || $menuUsuarioMensajes || $menuUsuarioAgenda)
                                        <nav class="site-user-menu-section" aria-label="Comunicación">
                                            @if ($menuUsuarioNotificaciones)
                                                <button type="button" class="site-user-menu-link" data-avisos-toggle aria-expanded="false" aria-controls="site-avisos">
                                                    <i class="bi bi-bell" aria-hidden="true"></i>
                                                    <span class="site-user-menu-label">Notificaciones</span>
                                                    <span class="site-count-badge" data-unread-avisos @if (! $avisosSinLeer) hidden @endif>{{ $avisosSinLeer > 99 ? '99+' : $avisosSinLeer }}</span>
                                                </button>
                                            @endif
                                            @if ($menuUsuarioMensajes)
                                                <a href="{{ route('comunicacion.index') }}" class="site-user-menu-link">
                                                    <i class="bi bi-chat-left-text" aria-hidden="true"></i>
                                                    <span class="site-user-menu-label">Mensajes</span>
                                                    <span class="site-count-badge" data-unread-messages @if (! $mensajesSinLeer) hidden @endif>{{ $mensajesSinLeer > 99 ? '99+' : $mensajesSinLeer }}</span>
                                                </a>
                                            @endif
                                            @if ($menuUsuarioAgenda)
                                                <a href="{{ route('agenda.index') }}" class="site-user-menu-link">
                                                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                                                    <span class="site-user-menu-label">Agenda</span>
                                                </a>
                                            @endif
                                        </nav>
                                    @endif
                                    <nav aria-label="Opciones de la cuenta">
                                        @if (Route::has('profile.edit'))
                                            <a href="{{ route('profile.edit') }}" class="site-user-menu-link"><i class="bi bi-person" aria-hidden="true"></i>Mi perfil</a>
                                        @endif
                                    </nav>
                                    <form method="POST" action="{{ route('logout') }}" class="site-user-menu-logout-form">
                                        @csrf
                                        <button type="submit" class="site-user-menu-link site-user-menu-logout"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Cerrar sesión</button>
                                    </form>
                                </div>
                                @if ($menuUsuarioNotificaciones)
                                    <div
                                        id="site-avisos"
                                        class="site-avisos-panel"
                                        data-avisos-panel
                                        data-endpoint="{{ route('notificaciones.index') }}"
                                        data-leer-url="{{ route('notificaciones.leer', '__ID__') }}"
                                        data-leer-todas-url="{{ route('notificaciones.leer-todas') }}"
                                        hidden
                                    >
                                        <div class="site-avisos-head">
                                            <button type="button" class="site-avisos-back" data-avisos-back aria-label="Volver al menú">
                                                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                                            </button>
                                            <h2>Notificaciones</h2>
                                            <button type="button" class="site-avisos-all" data-avisos-read-all hidden>Marcar todas como leídas</button>
                                        </div>
                                        <ul class="site-avisos-list" data-avisos-list aria-live="polite"></ul>
                                    </div>
                                @endif
                            </div>
                        </details>
                    @else
                        <a href="{{ route('login') }}" class="site-header-quick-link">
                            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                            Ingresar
                        </a>
                    @endauth
                </div>
            </div>
        </header>

        <main class="site-main flex-1">
            @if (isset($page))
                <x-inertia::app />
            @else
                @yield('content')
            @endif
        </main>

        <x-institutional-footer />
        @auth
            <nav class="site-mobile-bottom-nav" aria-label="Navegación principal móvil">
                @foreach ($barraInferior as $item)
                    @php
                        $activo = request()->routeIs(...$item['active']);
                    @endphp
                    <a href="{{ route($item['route']) }}" @class(['site-mobile-bottom-link', 'is-active' => $activo]) @if ($activo) aria-current="page" @endif>
                        <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $item['label'] }}</span>
                        @if (array_key_exists('badge', $item))
                            <span class="site-count-badge" data-unread-messages @if (! $item['badge']) hidden @endif>{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                        @endif
                        @if (array_key_exists('contador', $item))
                            <span class="site-count-badge" @if (! $item['contador']) hidden @endif>{{ $item['contador'] > 99 ? '99+' : $item['contador'] }}</span>
                        @endif
                    </a>
                @endforeach
                <button type="button" class="site-mobile-bottom-link site-mobile-bottom-link--more" data-sheet-open aria-expanded="false" aria-controls="site-sheet" aria-label="Abrir el menú">
                    <i class="bi bi-list" aria-hidden="true"></i>
                    <span>Menú</span>
                </button>
            </nav>

            <div class="site-sheet-backdrop" data-sheet-close aria-hidden="true"></div>
            <div class="site-sheet" id="site-sheet" role="dialog" aria-modal="true" aria-labelledby="site-sheet-title" tabindex="-1">
                <div class="site-sheet-head">
                    <span class="site-sheet-brand">
                        <img src="{{ asset('assets/img/SN.png') }}" alt="">
                        <span id="site-sheet-title">PRODENYA</span>
                    </span>
                    <button type="button" class="site-sheet-close" data-sheet-close aria-label="Cerrar el menú">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="site-sheet-body">
                    <div class="site-sheet-user">
                        @if ($usuarioNav->avatar)
                            <img src="{{ $usuarioNav->avatar }}" class="site-sheet-avatar" alt="">
                        @else
                            <span class="site-sheet-avatar" aria-hidden="true">{{ collect(explode(' ', trim($usuarioNav->name)))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->join('') }}</span>
                        @endif
                        <span class="site-sheet-user-text">
                            <strong>{{ $usuarioNav->name }}</strong>
                            @if ($usuarioNav->rol?->nombre)
                                <span>{{ ucfirst($usuarioNav->rol->nombre) }}</span>
                            @endif
                        </span>
                    </div>

                    <nav aria-label="Navegación principal">
                        @foreach ($navegacion as $grupo)
                            <section class="site-sheet-group">
                                @if ($grupo['label'])
                                    <h3 class="site-sheet-label">{{ $grupo['label'] }}</h3>
                                @endif
                                @foreach ($grupo['items'] as $item)
                                    @php
                                        $activo = request()->routeIs(...$item['active']);
                                    @endphp
                                    <a href="{{ route($item['route']) }}" @class(['site-sheet-link', 'is-active' => $activo]) @if ($activo) aria-current="page" @endif>
                                        <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                        <span class="site-sheet-text">{{ $item['label'] }}</span>
                                        @if (array_key_exists('badge', $item))
                                            <span class="site-count-badge" data-unread-messages @if (! $item['badge']) hidden @endif>{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                        @endif
                                        @if (array_key_exists('contador', $item))
                                            <span class="site-count-badge" @if (! $item['contador']) hidden @endif>{{ $item['contador'] > 99 ? '99+' : $item['contador'] }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            </section>
                        @endforeach
                    </nav>

                    <section class="site-sheet-group site-sheet-account">
                        <h3 class="site-sheet-label">Mi cuenta</h3>
                        @if ($menuUsuarioMensajes)
                            <a href="{{ route('comunicacion.index') }}" class="site-sheet-link">
                                <i class="bi bi-chat-left-text" aria-hidden="true"></i>
                                <span class="site-sheet-text">Mensajes</span>
                                <span class="site-count-badge" data-unread-messages @if (! $mensajesSinLeer) hidden @endif>{{ $mensajesSinLeer > 99 ? '99+' : $mensajesSinLeer }}</span>
                            </a>
                        @endif
                        @if ($menuUsuarioAgenda)
                            <a href="{{ route('agenda.index') }}" class="site-sheet-link">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                <span class="site-sheet-text">Agenda</span>
                            </a>
                        @endif
                        @if (Route::has('profile.edit'))
                            <a href="{{ route('profile.edit') }}" class="site-sheet-link">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <span class="site-sheet-text">Mi perfil</span>
                            </a>
                        @endif
                        @if (Route::has('manual.download'))
                            <a href="{{ route('manual.download') }}" class="site-sheet-link">
                                <i class="bi bi-question-circle" aria-hidden="true"></i>
                                <span class="site-sheet-text">Manual de usuario</span>
                            </a>
                        @endif
                    </section>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="site-sheet-foot">
                    @csrf
                    <button type="submit" class="site-sheet-link is-logout">
                        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                        <span class="site-sheet-text">Cerrar sesión</span>
                    </button>
                </form>
            </div>
        @endauth
        </div>
    </div>

    @stack('scripts')
    <script>
        /**
         * Navegación según el ancho:
         * - Escritorio: barra de íconos que se despliega con el mouse; clic en el logo la fija abierta.
         * - Tablet: barra de íconos; tocar el logo la despliega sobre el contenido.
         * - Celular: barra inferior y menú lateral que entra desde la izquierda; el encabezado se esconde al bajar.
         */
        (() => {
            const shell = document.getElementById('site-shell');
            const sidebar = document.getElementById('site-sidebar');
            const sheet = document.getElementById('site-sheet');
            const header = document.querySelector('.site-header');
            const toggles = [...document.querySelectorAll('[data-sidebar-toggle]')];

            if (!shell || !sidebar) return;

            const desktop = window.matchMedia('(min-width: 1021px)');
            const phone = window.matchMedia('(max-width: 767px)');
            const storageKey = 'prodenya.sidebar';
            const focusableSelector = 'a[href], button:not([disabled]), summary, [tabindex]:not([tabindex="-1"])';

            const savePreference = (value) => {
                try { localStorage.setItem(storageKey, value); } catch (e) {}
            };
            /** Por defecto el menú es compacto; "expandida" significa fijado abierto. */
            const prefersCompact = () => {
                try { return localStorage.getItem(storageKey) !== 'expandida'; } catch (e) { return true; }
            };
            const syncHeaderHeight = () => {
                if (header) document.documentElement.style.setProperty('--site-header-height', `${header.offsetHeight}px`);
            };
            const hasClass = (name) => shell.classList.contains(name);

            const syncToggles = () => {
                let expanded;
                let label;
                if (phone.matches) {
                    expanded = hasClass('sheet-open');
                    label = expanded ? 'Cerrar el menú' : 'Abrir el menú';
                } else if (desktop.matches) {
                    expanded = !hasClass('sidebar-compact');
                    label = expanded ? 'Compactar el menú' : 'Fijar el menú abierto';
                } else {
                    expanded = hasClass('sidebar-peek');
                    label = expanded ? 'Cerrar el menú' : 'Abrir el menú';
                }
                toggles.forEach((toggle) => {
                    toggle.setAttribute('aria-expanded', String(expanded));
                    toggle.setAttribute('aria-label', toggle.dataset.labelPrefix ? `${toggle.dataset.labelPrefix}: ${label.toLowerCase()}` : label);
                });
            };

            /* ---------- Barra de íconos (escritorio y tablet) ---------- */

            let peekTimer = null;
            const canPeek = () => !phone.matches && hasClass('sidebar-compact') && !hasClass('has-own-layout');
            const setPeek = (open) => {
                window.clearTimeout(peekTimer);
                shell.classList.toggle('sidebar-peek', open && canPeek());
                syncToggles();
            };
            const setCompact = (compact, remember = false) => {
                shell.classList.toggle('sidebar-compact', compact);
                setPeek(false);
                if (remember) savePreference(compact ? 'compacta' : 'expandida');
            };

            sidebar.addEventListener('mouseenter', () => {
                if (!desktop.matches || !canPeek()) return;
                window.clearTimeout(peekTimer);
                peekTimer = window.setTimeout(() => setPeek(true), 120);
            });
            sidebar.addEventListener('mouseleave', () => {
                if (!desktop.matches) return;
                window.clearTimeout(peekTimer);
                peekTimer = window.setTimeout(() => setPeek(false), 180);
            });
            sidebar.addEventListener('focusin', () => {
                if (!hasClass('sidebar-peek')) setPeek(true);
            });
            sidebar.addEventListener('focusout', (event) => {
                if (!sidebar.contains(event.relatedTarget)) setPeek(false);
            });
            sidebar.addEventListener('click', (event) => {
                if (!desktop.matches && event.target.closest('a')) setPeek(false);
            });
            document.querySelectorAll('[data-peek-close]').forEach((element) => element.addEventListener('click', () => setPeek(false)));

            /* ---------- Menú lateral (celular) ---------- */

            let lastFocus = null;
            let previousBodyOverflow = '';
            const sheetOpeners = [...document.querySelectorAll('[data-sheet-open]')];
            const setSheet = (open) => {
                if (!sheet || open === hasClass('sheet-open')) return;
                shell.classList.toggle('sheet-open', open);
                sheet.style.removeProperty('--sheet-drag');
                sheetOpeners.forEach((opener) => opener.setAttribute('aria-expanded', String(open)));
                if (open) {
                    shell.classList.remove('header-hidden');
                    lastFocus = document.activeElement;
                    previousBodyOverflow = document.body.style.overflow;
                    document.body.style.overflow = 'hidden';
                    window.requestAnimationFrame(() => sheet.focus({ preventScroll: true }));
                } else {
                    document.body.style.overflow = previousBodyOverflow;
                    if (lastFocus instanceof HTMLElement) lastFocus.focus({ preventScroll: true });
                    lastFocus = null;
                }
                syncToggles();
            };

            sheetOpeners.forEach((opener) => opener.addEventListener('click', () => setSheet(!hasClass('sheet-open'))));
            document.querySelectorAll('[data-sheet-close]').forEach((element) => element.addEventListener('click', () => setSheet(false)));
            sheet?.addEventListener('click', (event) => {
                if (event.target.closest('a[href]')) setSheet(false);
            });

            /* Deslizar el menú hacia la izquierda lo cierra; el desplazamiento vertical sigue funcionando. */
            let dragStart = null;
            let dragging = false;
            let dragDistance = 0;
            sheet?.addEventListener('pointerdown', (event) => {
                if (event.pointerType === 'mouse') return;
                dragStart = { x: event.clientX, y: event.clientY, id: event.pointerId };
                dragging = false;
                dragDistance = 0;
            });
            sheet?.addEventListener('pointermove', (event) => {
                if (!dragStart) return;
                const dx = dragStart.x - event.clientX;
                const dy = Math.abs(event.clientY - dragStart.y);
                if (!dragging) {
                    if (dy > 12 && dy > Math.abs(dx)) {
                        dragStart = null;
                        return;
                    }
                    if (dx < 12 || dx < dy) return;
                    dragging = true;
                    sheet.classList.add('is-dragging');
                    sheet.setPointerCapture(dragStart.id);
                }
                dragDistance = Math.max(0, dx);
                sheet.style.setProperty('--sheet-drag', `${-dragDistance}px`);
            });
            const endDrag = () => {
                const wasDragging = dragging;
                dragStart = null;
                dragging = false;
                if (!wasDragging) return;
                sheet.classList.remove('is-dragging');
                if (dragDistance > 72) setSheet(false);
                else sheet.style.removeProperty('--sheet-drag');
            };
            sheet?.addEventListener('pointerup', endDrag);
            sheet?.addEventListener('pointercancel', endDrag);
            /* Si se arrastró, el toque final no abre el enlace que quedó debajo del dedo. */
            sheet?.addEventListener('click', (event) => {
                if (dragDistance > 12) {
                    event.preventDefault();
                    event.stopPropagation();
                    dragDistance = 0;
                }
            }, true);

            /* ---------- Logo ---------- */

            toggles.forEach((toggle) => toggle.addEventListener('click', () => {
                if (phone.matches) setSheet(!hasClass('sheet-open'));
                else if (desktop.matches) setCompact(!hasClass('sidebar-compact'), true);
                else setPeek(!hasClass('sidebar-peek'));
            }));

            document.addEventListener('keydown', (event) => {
                if (hasClass('sheet-open')) {
                    if (event.key === 'Escape') {
                        setSheet(false);
                        return;
                    }
                    if (event.key !== 'Tab') return;
                    const focusable = [...sheet.querySelectorAll(focusableSelector)].filter((element) => element.offsetParent !== null);
                    if (!focusable.length) return;
                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];
                    if (event.shiftKey && (document.activeElement === first || document.activeElement === sheet)) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                    return;
                }
                if (event.key === 'Escape' && hasClass('sidebar-peek')) {
                    setPeek(false);
                    if (sidebar.contains(document.activeElement)) document.activeElement.blur();
                }
            });


            let lastScroll = window.scrollY;
            let scrollQueued = false;
            const overlayOpen = () => hasClass('sheet-open')
                || document.querySelector('.site-user-menu[open]') !== null
                || document.querySelector('[data-avisos-panel]:not([hidden])') !== null;
            const syncHeaderVisibility = () => {
                scrollQueued = false;
                const current = window.scrollY;
                if (!phone.matches || overlayOpen() || current <= (header?.offsetHeight ?? 64)) {
                    shell.classList.remove('header-hidden');
                    lastScroll = current;
                    return;
                }
                if (current - lastScroll > 8) {
                    shell.classList.add('header-hidden');
                    lastScroll = current;
                } else if (lastScroll - current > 4) {
                    shell.classList.remove('header-hidden');
                    lastScroll = current;
                }
            };
            window.addEventListener('scroll', () => {
                if (scrollQueued) return;
                scrollQueued = true;
                window.requestAnimationFrame(syncHeaderVisibility);
            }, { passive: true });

            /* ---------- Celular: la barra inferior se oculta mientras se escribe ---------- */

            const textFieldSelector = 'textarea, select, [contenteditable="true"], input:not([type="checkbox"]):not([type="radio"]):not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="file"]):not([type="range"]):not([type="color"])';
            let typingTimer = null;
            document.addEventListener('focusin', (event) => {
                if (!phone.matches || !(event.target instanceof Element) || !event.target.matches(textFieldSelector)) return;
                window.clearTimeout(typingTimer);
                shell.classList.add('is-typing');
            });
            document.addEventListener('focusout', () => {
                window.clearTimeout(typingTimer);
                typingTimer = window.setTimeout(() => {
                    if (!(document.activeElement instanceof Element) || !document.activeElement.matches(textFieldSelector)) {
                        shell.classList.remove('is-typing');
                    }
                }, 150);
            });


            const hasOwnMenu = (pathname) => /^\/estadisticas(\/|$)/.test(pathname);

            const applyMode = () => {
                shell.classList.toggle('has-own-layout', hasOwnMenu(window.location.pathname));
                syncHeaderHeight();
                setSheet(false);
                shell.classList.remove('header-hidden');
                if (phone.matches) {
                    shell.classList.remove('sidebar-compact');
                    setPeek(false);
                } else {
                    shell.classList.remove('is-typing');
                    setCompact(desktop.matches ? prefersCompact() : true);
                }
            };

            desktop.addEventListener('change', applyMode);
            phone.addEventListener('change', applyMode);
            document.addEventListener('prodenya:navigated', applyMode);
            window.addEventListener('resize', syncHeaderHeight, { passive: true });
            applyMode();
            window.requestAnimationFrame(() => window.requestAnimationFrame(() => shell.classList.add('sidebar-ready')));
        })();

        /** Inertia cambia de página sin recargar este layout, así que los links activos y los contadores se actualizan acá. */
        (() => {
            const groups = [
                document.querySelector('.site-sidebar-nav'),
                document.querySelector('.site-mobile-bottom-nav'),
                document.querySelector('.site-sheet-body'),
            ].filter(Boolean);

            const refreshActiveLinks = (pathname) => {
                groups.forEach((group) => {
                    const links = [...group.querySelectorAll('a[href]')].filter((link) => link.origin === window.location.origin);
                    let best = null;
                    links.forEach((link) => {
                        const path = link.pathname.replace(/\/$/, '') || '/';
                        const matches = path === '/' ? pathname === '/' : pathname === path || pathname.startsWith(`${path}/`);
                        if (matches && (!best || path.length > best.path.length)) best = { link, path };
                    });
                    links.forEach((link) => {
                        const active = best?.link === link;
                        link.classList.toggle('is-active', active);
                        if (active) link.setAttribute('aria-current', 'page');
                        else link.removeAttribute('aria-current');
                    });
                });
            };

            const counts = {
                messages: {{ $mensajesSinLeer }},
                avisos: {{ $avisosSinLeer }},
            };
            const paintBadges = (selector, count) => {
                document.querySelectorAll(selector).forEach((badge) => {
                    badge.textContent = count > 99 ? '99+' : String(count);
                    badge.hidden = count === 0;
                });
            };
            const refreshUnread = (messages, avisos) => {
                if (typeof messages === 'number') counts.messages = messages;
                if (typeof avisos === 'number') counts.avisos = avisos;
                paintBadges('[data-unread-messages]', counts.messages);
                paintBadges('[data-unread-avisos]', counts.avisos);
                document.querySelectorAll('[data-unread-total]').forEach((badge) => {
                    const total = (badge.dataset.includeAvisos === '1' ? counts.avisos : 0)
                        + (badge.dataset.includeMessages === '1' ? counts.messages : 0);
                    badge.textContent = total > 99 ? '99+' : String(total);
                    badge.hidden = total === 0;
                });
            };
            document.addEventListener('prodenya:avisos-changed', (event) => refreshUnread(undefined, event.detail));
            document.addEventListener('prodenya:mensajes-changed', (event) => refreshUnread(event.detail, undefined));

            /* Mensajes recibidos en tiempo real: la página de Comunicación actualiza su propio contador. */
            const unreadMessagesUrl = @json(Route::has('comunicacion.no-leidos') ? route('comunicacion.no-leidos') : null);
            document.addEventListener('prodenya:realtime-notification', async (event) => {
                if (event.detail?.evento !== 'mensaje_privado' || !unreadMessagesUrl) return;
                if (window.location.pathname.startsWith('/comunicacion')) return;
                try {
                    const response = await fetch(unreadMessagesUrl, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (response.ok) refreshUnread(Number((await response.json()).no_leidos ?? 0), undefined);
                } catch (e) {}
            });

            document.addEventListener('prodenya:navigated', (event) => {
                const detail = event.detail ?? {};
                refreshActiveLinks(new URL(detail.url ?? window.location.href, window.location.origin).pathname.replace(/\/$/, '') || '/');
                refreshUnread(detail.comunicacionNoLeidos, detail.notificacionesNoLeidas);
                document.querySelectorAll('.site-user-menu[open]').forEach((menu) => { menu.open = false; });
            });
        })();

        /** Notificaciones del encabezado: se cargan la primera vez que se abren. */
        (() => {
            const toggle = document.querySelector('[data-avisos-toggle]');
            const panel = document.querySelector('[data-avisos-panel]');
            const container = document.querySelector('[data-notifications]');
            if (!toggle || !panel || !container) return;

            const list = panel.querySelector('[data-avisos-list]');
            const readAll = panel.querySelector('[data-avisos-read-all]');
            const back = panel.querySelector('[data-avisos-back]');
            const menuPanel = container.querySelector('[data-user-menu-panel]');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            const relative = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });
            let loaded = false;

            const timeAgo = (iso) => {
                if (!iso) return '';
                const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60000);
                if (Math.abs(minutes) < 60) return relative.format(minutes, 'minute');
                const hours = Math.round(minutes / 60);
                if (Math.abs(hours) < 24) return relative.format(hours, 'hour');
                return relative.format(Math.round(hours / 24), 'day');
            };
            const request = (url, method = 'GET') => fetch(url, {
                method,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            });
            const element = (tag, className, text) => {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (text) node.textContent = text;
                return node;
            };
            const announce = (unread) => document.dispatchEvent(new CustomEvent('prodenya:avisos-changed', { detail: unread }));

            const render = (items, unread) => {
                list.replaceChildren();
                if (!items.length) {
                    list.append(element('li', 'site-avisos-empty', 'No tenés notificaciones.'));
                }
                items.forEach((item) => {
                    const row = element('li');
                    const link = element(item.url ? 'a' : 'div', `site-aviso${item.leida ? '' : ' is-unread'}`);
                    if (item.url) link.href = item.url;
                    link.tabIndex = 0;
                    link.append(element('span', 'site-aviso-title', item.titulo));
                    if (item.mensaje) link.append(element('span', 'site-aviso-text', item.mensaje));
                    link.append(element('span', 'site-aviso-time', timeAgo(item.creada_en)));
                    link.addEventListener('click', async (event) => {
                        if (item.leida) return;
                        event.preventDefault();
                        try { await request(panel.dataset.leerUrl.replace('__ID__', item.id), 'PATCH'); } catch (e) {}
                        announce(Math.max(0, unread - 1));
                        if (item.url) window.location.assign(item.url);
                        else load();
                    });
                    row.append(link);
                    list.append(row);
                });
                readAll.hidden = unread === 0;
                announce(unread);
            };

            const load = async () => {
                list.replaceChildren(element('li', 'site-avisos-empty', 'Cargando…'));
                try {
                    const response = await request(panel.dataset.endpoint);
                    const data = await response.json();
                    render(data.notificaciones ?? [], Number(data.notificacionesNoLeidas ?? 0));
                    loaded = true;
                } catch (e) {
                    list.replaceChildren(element('li', 'site-avisos-empty', 'No pudimos cargar las notificaciones.'));
                }
            };

            const setOpen = (open) => {
                panel.hidden = !open;
                menuPanel?.classList.toggle('is-showing-avisos', open);
                toggle.setAttribute('aria-expanded', String(open));
                if (open && !loaded) load();
                if (open) back?.focus();
            };

            toggle.addEventListener('click', () => setOpen(panel.hidden));
            back?.addEventListener('click', () => {
                setOpen(false);
                toggle.focus();
            });
            /* Al cerrar el menú de usuario, la próxima vez abre en el menú y no en la lista. */
            container.addEventListener('toggle', () => {
                if (!container.open) setOpen(false);
            });
            document.addEventListener('click', (event) => {
                if (!panel.hidden && !container.contains(event.target)) setOpen(false);
            });
            /* Escape primero vuelve al menú; el menú se cierra con un segundo Escape. */
            document.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape' || panel.hidden) return;
                event.stopImmediatePropagation();
                setOpen(false);
                toggle.focus();
            });
            readAll.addEventListener('click', async () => {
                try { await request(panel.dataset.leerTodasUrl, 'PATCH'); } catch (e) {}
                loaded = false;
                load();
            });
            /* Avisos recibidos en tiempo real: refresca la lista si está abierta o, si no, solo el contador. */
            document.addEventListener('prodenya:realtime-notification', async (event) => {
                if (event.detail?.evento === 'mensaje_privado') return;
                loaded = false;
                if (!panel.hidden) {
                    load();
                    return;
                }
                try {
                    const response = await request(panel.dataset.endpoint);
                    if (response.ok) announce(Number((await response.json()).notificacionesNoLeidas ?? 0));
                } catch (e) {}
            });
            document.addEventListener('prodenya:navigated', () => {
                loaded = false;
                setOpen(false);
            });
        })();

        (() => {
            const disclosures = [...document.querySelectorAll('[data-disclosure]')];
            if (!disclosures.length) return;

            const setExpanded = (disclosure, expanded) => {
                disclosure.querySelector('summary')?.setAttribute('aria-expanded', String(expanded));
            };
            const closeDisclosure = (disclosure, restoreFocus = false) => {
                if (!disclosure.open) return;
                disclosure.open = false;
                setExpanded(disclosure, false);
                if (restoreFocus) disclosure.querySelector('summary')?.focus();
            };

            disclosures.forEach((disclosure) => {
                disclosure.addEventListener('toggle', () => {
                    setExpanded(disclosure, disclosure.open);
                    if (disclosure.open) {
                        disclosures
                            .filter((other) => other !== disclosure)
                            .forEach((other) => closeDisclosure(other));
                    }
                });
            });

            document.addEventListener('click', (event) => {
                disclosures.forEach((disclosure) => {
                    if (disclosure.open && !disclosure.contains(event.target)) closeDisclosure(disclosure);
                });
            });
            document.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape') return;
                const openDisclosure = disclosures.find((disclosure) => disclosure.open);
                if (openDisclosure) closeDisclosure(openDisclosure, true);
            });
        })();
    </script>
</body>

</html>
