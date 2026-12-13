@props([
    'titulo',
    'intro',
    'actualizado',
    'lectura' => null,
    'secciones' => [],
    'resumen' => [],
    'descripcion' => null,
])

@php
    /**
     * Página legal pública: encabezado institucional, índice con la sección activa, resumen y secciones numeradas.
     *
     * @var array<string, string> $secciones  id del ancla => título que aparece en el índice.
     * @var array<int, string> $resumen  Puntos del recuadro «En pocas palabras».
     */
    $institucion = config('institucion');
    $actualizado = \Illuminate\Support\Carbon::parse($actualizado);
    $volver = auth()->check()
        ? ['href' => route('home'), 'label' => 'Volver al inicio']
        : ['href' => route('login'), 'label' => 'Volver al inicio de sesión'];
    $paginas = [
        'legal.terminos' => 'Términos y condiciones',
        'legal.privacidad' => 'Privacidad',
        'legal.accesibilidad' => 'Accesibilidad',
        'legal.contacto' => 'Contacto',
    ];
@endphp
<!DOCTYPE html>
<html lang="es" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titulo }} | PRODENYA</title>
    <meta name="description" content="{{ $descripcion ?? $intro }}">
    <link rel="icon" type="image/png" href="{{ asset('assets/img/SN.png') }}">

    {{-- Resolve the stored preference before the stylesheet paints the page. --}}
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

    <style>
        :root {
            color-scheme: light;
            font-family: Inter, ui-sans-serif, system-ui, sans-serif;
            --bg: #f3f7f5; --surface: #fff; --soft: #f7faf8; --line: #dce7df; --line-soft: #e8efeb;
            --ink: #173247; --text: #3d4b53; --muted: #667a83; --brand: #397461; --brand-soft: #e7f2eb;
        }
        html.dark {
            color-scheme: dark;
            --bg: #101a20; --surface: #172832; --soft: #1d303b; --line: #304753; --line-soft: #263c47;
            --ink: #edf6fb; --text: #c3d2d9; --muted: #a9bdc7; --brand: #8bc39a; --brand-soft: #234338;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; scroll-padding-top: 24px; }
        body { background: var(--bg); color: var(--ink); margin: 0; min-height: 100vh; }
        a { color: var(--brand); font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
        a:focus-visible, button:focus-visible { border-radius: 6px; outline: 3px solid rgba(57, 116, 97, 0.4); outline-offset: 2px; }

        /* Encabezado */
        .hero { background: #173247; color: #fff; }
        .hero-inner { margin: 0 auto; max-width: 1120px; padding: 28px 24px 40px; }
        .hero-top { align-items: center; display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; }
        .brand { align-items: center; color: #fff; display: inline-flex; gap: 12px; }
        .brand:hover { text-decoration: none; }
        .brand img { height: 36px; object-fit: contain; width: 36px; }
        .brand strong { display: block; font-size: 0.95rem; letter-spacing: 0.12em; }
        .brand small { color: #9fb5bd; display: block; font-size: 0.75rem; font-weight: 500; margin-top: 2px; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .button { align-items: center; background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.16); border-radius: 10px; color: #fff; cursor: pointer; display: inline-flex; font: inherit; font-size: 0.85rem; font-weight: 600; gap: 8px; min-height: 38px; padding: 0 14px; }
        .button:hover { background: rgba(255, 255, 255, 0.16); text-decoration: none; }
        .button svg { height: 15px; width: 15px; }
        .eyebrow { color: #9ccfb2; display: block; font-size: 0.72rem; font-weight: 800; letter-spacing: 0.16em; margin-top: 36px; text-transform: uppercase; }
        h1 { font-size: clamp(1.8rem, 4vw, 2.5rem); letter-spacing: -0.03em; line-height: 1.1; margin: 10px 0 12px; }
        .hero p { color: #c4d5dc; font-size: 0.98rem; line-height: 1.6; margin: 0; max-width: 640px; }
        .meta { color: #9fb5bd; display: flex; flex-wrap: wrap; font-size: 0.8rem; gap: 6px 18px; margin-top: 18px; }

        /* Cuerpo */
        .layout { display: grid; gap: 40px; margin: 0 auto; max-width: 1120px; padding: 32px 24px 64px; }
        @media (min-width: 960px) { .layout { grid-template-columns: 230px minmax(0, 1fr); } }
        .toc { display: none; }
        @media (min-width: 960px) {
            .toc { align-self: start; display: block; position: sticky; top: 24px; }
        }
        .toc-title { color: var(--muted); font-size: 0.7rem; font-weight: 800; letter-spacing: 0.14em; margin: 0 0 10px; text-transform: uppercase; }
        .toc ol { border-left: 1px solid var(--line); list-style: none; margin: 0; padding: 0; }
        .toc a { border-left: 2px solid transparent; color: var(--muted); display: block; font-size: 0.85rem; font-weight: 500; line-height: 1.35; margin-left: -1px; padding: 6px 0 6px 14px; }
        .toc a:hover { color: var(--ink); text-decoration: none; }
        .toc a.is-active { border-color: var(--brand); color: var(--ink); font-weight: 600; }

        .content { min-width: 0; }
        .summary { background: var(--brand-soft); border-radius: 18px; margin-bottom: 28px; padding: 22px 24px; }
        .summary h2 { font-size: 0.95rem; margin: 0 0 10px; }
        .summary ul { margin: 0; padding-left: 18px; }
        .summary li { color: var(--ink); font-size: 0.92rem; line-height: 1.6; }
        .summary li + li { margin-top: 4px; }

        .section { background: var(--surface); border: 1px solid var(--line); border-radius: 18px; padding: 26px clamp(20px, 4vw, 34px); }
        .section + .section { margin-top: 14px; }
        .section-head { align-items: center; display: flex; gap: 12px; margin-bottom: 12px; }
        .section-number { align-items: center; background: var(--brand-soft); border-radius: 8px; color: var(--brand); display: inline-flex; flex-shrink: 0; font-size: 0.8rem; font-weight: 800; height: 28px; justify-content: center; width: 28px; }
        .section h2 { font-size: 1.08rem; letter-spacing: -0.01em; margin: 0; }
        .section h2 a { color: inherit; font-weight: inherit; }
        p, li { color: var(--text); font-size: 0.93rem; line-height: 1.75; }
        p { margin: 0 0 10px; }
        p:last-child { margin-bottom: 0; }
        ul { margin: 8px 0 0; padding-left: 20px; }
        li + li { margin-top: 6px; }
        strong { color: var(--ink); }

        .laws { display: grid; gap: 12px; margin-top: 16px; }
        @media (min-width: 720px) { .laws { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .law { background: var(--soft); border: 1px solid var(--line-soft); border-radius: 14px; display: flex; flex-direction: column; padding: 18px; }
        .law-tag { color: var(--brand); font-size: 0.7rem; font-weight: 800; letter-spacing: 0.12em; text-transform: uppercase; }
        .law h3 { color: var(--ink); font-size: 0.98rem; line-height: 1.35; margin: 6px 0 8px; }
        .law p, .law li { font-size: 0.86rem; line-height: 1.6; }
        .law ul { margin-bottom: 12px; }
        .law-link { align-items: center; display: inline-flex; font-size: 0.85rem; gap: 6px; margin-top: auto; }

        .cards { display: grid; gap: 12px; margin-top: 4px; }
        @media (min-width: 720px) { .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .card { background: var(--soft); border: 1px solid var(--line-soft); border-radius: 14px; padding: 16px 18px; }
        .card-label { color: var(--muted); display: block; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.12em; margin-bottom: 4px; text-transform: uppercase; }
        .card p { color: var(--ink); font-size: 0.95rem; font-weight: 600; margin: 0; }
        .card small { color: var(--muted); display: block; font-size: 0.82rem; margin-top: 2px; }
        .legal-nav { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
        .legal-nav a { border: 1px solid rgba(255, 255, 255, 0.16); border-radius: 999px; color: #c4d5dc; font-size: 0.8rem; font-weight: 500; padding: 5px 12px; }
        .legal-nav a:hover { background: rgba(255, 255, 255, 0.08); color: #fff; text-decoration: none; }
        .legal-nav a[aria-current='page'] { background: #fff; border-color: #fff; color: #173247; font-weight: 600; }
        .page-footer { border-top: 1px solid var(--line); color: var(--muted); font-size: 0.8rem; margin-top: 32px; padding-top: 20px; }
        .page-footer p { color: inherit; font-size: inherit; }

        @media print {
            :root, html.dark { --bg: #fff; --surface: #fff; --soft: #fff; --line: #d6dee2; --line-soft: #d6dee2; --ink: #111; --text: #222; --muted: #555; --brand: #1f4f3c; --brand-soft: #f1f5f3; }
            .hero { background: none; color: #111; }
            .hero-inner { padding: 0 0 16px; }
            .hero p, .meta, .brand small { color: #444; }
            .brand { color: #111; }
            .eyebrow { color: #1f4f3c; margin-top: 16px; }
            .actions, .toc, .legal-nav { display: none !important; }
            .layout { display: block; padding: 0; }
            .section { border: 0; border-radius: 0; break-inside: avoid; padding: 12px 0; }
            .law { break-inside: avoid; }
            .law-link::after { content: " (" attr(href) ")"; font-weight: 400; word-break: break-all; }
        }
        @media (prefers-reduced-motion: reduce) { html { scroll-behavior: auto; } }
    </style>
</head>
<body>
    <header class="hero">
        <div class="hero-inner">
            <div class="hero-top">
                <a class="brand" href="{{ $volver['href'] }}">
                    <img src="{{ asset('assets/img/SN.png') }}" alt="">
                    <span>
                        <strong>PRODENYA</strong>
                        <small>{{ $institucion['dependencia'] }}</small>
                    </span>
                </a>
                <div class="actions">
                    <button type="button" class="button" onclick="window.print()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/></svg>
                        Imprimir
                    </button>
                    <a class="button" href="{{ $volver['href'] }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                        {{ $volver['label'] }}
                    </a>
                </div>
            </div>

            <span class="eyebrow">{{ $institucion['municipio'] }}</span>
            <h1>{{ $titulo }}</h1>
            <p>{{ $intro }}</p>
            <div class="meta">
                <span>Última actualización: {{ $actualizado->translatedFormat('j \\d\\e F \\d\\e Y') }}</span>
                @if ($lectura)
                    <span>Lectura: {{ $lectura }}</span>
                @endif
            </div>
            <nav class="legal-nav" aria-label="Información institucional">
                @foreach ($paginas as $ruta => $etiqueta)
                    <a href="{{ route($ruta) }}" @if (request()->routeIs($ruta)) aria-current="page" @endif>{{ $etiqueta }}</a>
                @endforeach
            </nav>
        </div>
    </header>

    <div class="layout">
        <nav class="toc" aria-label="Índice">
            <p class="toc-title">En esta página</p>
            <ol>
                @foreach (array_values($secciones) as $indice => $tituloSeccion)
                    <li><a href="#{{ array_keys($secciones)[$indice] }}" data-toc-link>{{ $indice + 1 }}. {{ $tituloSeccion }}</a></li>
                @endforeach
            </ol>
        </nav>

        <main class="content">
            @if ($resumen !== [])
                <section class="summary" aria-labelledby="resumen-titulo">
                    <h2 id="resumen-titulo">En pocas palabras</h2>
                    <ul>
                        @foreach ($resumen as $punto)
                            <li>{{ $punto }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{ $slot }}

            <footer class="page-footer">
                <p>© {{ now()->year }} {{ $institucion['municipio'] }} · {{ $institucion['dependencia'] }}</p>
            </footer>
        </main>
    </div>

    <script>
        /* Índice: resalta la sección que se está leyendo. */
        (() => {
            const links = [...document.querySelectorAll('[data-toc-link]')];
            if (!links.length || !('IntersectionObserver' in window)) return;
            const byId = new Map(links.map((link) => [link.hash.slice(1), link]));
            const observer = new IntersectionObserver((entries) => {
                entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                    links.forEach((link) => {
                        const active = link === byId.get(entry.target.id);
                        link.classList.toggle('is-active', active);
                        if (active) link.setAttribute('aria-current', 'location');
                        else link.removeAttribute('aria-current');
                    });
                });
            }, { rootMargin: '0px 0px -70% 0px' });
            byId.forEach((_, id) => {
                const section = document.getElementById(id);
                if (section) observer.observe(section);
            });
        })();
    </script>
</body>
</html>
