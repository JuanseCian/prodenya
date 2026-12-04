@extends('layouts.backend')

@section('title', 'Inicio')
@section('page-title', 'Inicio')

@php
    $ahora = now()->locale('es');
    $saludo = match (true) {
        $ahora->hour < 12 => 'Buenos días',
        $ahora->hour < 20 => 'Buenas tardes',
        default => 'Buenas noches',
    };
    $primerNombre = \Illuminate\Support\Str::of(auth()->user()?->name ?? '')->trim()->explode(' ')->first();

    /** @var array<int, array{label: string, detail: ?string, icon: string, href: string}> $accesos */
    $accesos = array_values(array_filter([
        Route::has('legajos.index') ? ['label' => 'Legajos', 'detail' => null, 'icon' => 'bi-folder2-open', 'href' => route('legajos.index')] : null,
        Route::has('mailbox.index') ? ['label' => 'Mailbox', 'detail' => $mensajesNoLeidos > 0 ? $mensajesNoLeidos.' sin leer' : null, 'icon' => 'bi-envelope', 'href' => route('mailbox.index')] : null,
        ['label' => 'Usuarios', 'detail' => $usuariosPendientes > 0 ? $usuariosPendientes.' pendientes' : null, 'icon' => 'bi-person-gear', 'href' => route('admin.usuarios.index')],
        Route::has('estadisticas') ? ['label' => 'Estadísticas', 'detail' => null, 'icon' => 'bi-bar-chart', 'href' => route('estadisticas')] : null,
        Route::has('admin.auditoria.index') ? ['label' => 'Auditoría', 'detail' => null, 'icon' => 'bi-clock-history', 'href' => route('admin.auditoria.index')] : null,
    ]));
@endphp

@push('styles')
    <style>
        .admin-dashboard { color: var(--admin-ink); }
        .admin-panel { background: var(--admin-surface); border: 1px solid var(--admin-line); border-radius: 8px; }
        .admin-greeting { align-items: center; display: flex; flex-wrap: wrap; gap: 4px 16px; justify-content: space-between; padding: 14px 20px; }
        .admin-greeting strong { font-size: calc(1rem + 2px); font-weight: 600; }
        .admin-greeting span { color: var(--admin-muted); font-size: calc(0.8rem + 2px); }
        .admin-greeting span::first-letter { text-transform: uppercase; }
        .admin-section-title { color: var(--admin-ink); font-size: calc(0.9rem + 2px); font-weight: 600; }
        .admin-card-header { align-items: center; border-bottom: 1px solid var(--admin-line); display: flex; justify-content: space-between; padding: 14px 20px; }
        .admin-action { align-items: center; border-top: 1px solid var(--admin-line); color: var(--admin-ink); display: flex; gap: 12px; padding: 12px 20px; text-decoration: none; transition: background-color 150ms ease; }
        .admin-action:first-child { border-top: 0; }
        .admin-action:hover, .admin-action:focus-visible { background: var(--admin-soft); outline: none; }
        .admin-action > i:first-child { color: var(--admin-green); font-size: calc(1rem + 2px); width: 20px; }
        .admin-action-label { flex: 1; font-size: calc(0.82rem + 2px); font-weight: 500; }
        .admin-action-detail { color: #94631b; font-size: calc(0.72rem + 2px); font-weight: 600; }
        .admin-action > i:last-child { color: var(--admin-muted); font-size: calc(0.7rem + 2px); }
        .admin-table { width: 100%; }
        .admin-table th { color: var(--admin-muted); font-size: calc(0.68rem + 2px); font-weight: 600; padding: 10px 20px; text-align: left; }
        .admin-table td { border-top: 1px solid var(--admin-line); color: var(--admin-muted); font-size: calc(0.78rem + 2px); padding: 11px 20px; }
        .admin-table td:first-child { color: var(--admin-ink); font-weight: 500; }
        .admin-table a { color: inherit; text-decoration: none; }
        .admin-table a:hover { color: var(--admin-green-dark); text-decoration: underline; }
        .admin-pill { border: 1px solid var(--admin-line); border-radius: 4px; color: var(--admin-ink); display: inline-flex; font-size: calc(0.68rem + 2px); padding: 2px 7px; }
        .admin-link { color: var(--admin-green-dark); font-size: calc(0.75rem + 2px); font-weight: 600; text-decoration: none; }
        .admin-link:hover { text-decoration: underline; }
        .admin-empty { color: var(--admin-muted); font-size: calc(0.8rem + 2px); padding: 24px 20px; text-align: center; }

        html.dark .admin-action-detail { color: #e5ba6c; }

        @media (max-width: 700px) {
            .admin-table th:nth-child(3), .admin-table td:nth-child(3) { display: none; }
        }
    </style>
@endpush

@section('content')
    <div class="admin-dashboard space-y-6">
        <section class="admin-panel admin-greeting">
            <strong>{{ $saludo }}{{ $primerNombre ? ', '.$primerNombre : '' }}</strong>
            <span>{{ $ahora->translatedFormat('l j \d\e F \d\e Y') }}</span>
        </section>

        <div class="grid gap-6 xl:grid-cols-[0.75fr_1.25fr]">
            <section class="admin-panel self-start overflow-hidden" aria-labelledby="admin-actions-title">
                <div class="admin-card-header">
                    <h2 id="admin-actions-title" class="admin-section-title">Accesos</h2>
                </div>
                <nav aria-labelledby="admin-actions-title">
                    @foreach ($accesos as $acceso)
                        <a href="{{ $acceso['href'] }}" class="admin-action">
                            <i class="bi {{ $acceso['icon'] }}" aria-hidden="true"></i>
                            <span class="admin-action-label">{{ $acceso['label'] }}</span>
                            @if ($acceso['detail'])
                                <span class="admin-action-detail">{{ $acceso['detail'] }}</span>
                            @endif
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </nav>
            </section>

            <section class="admin-panel overflow-hidden" aria-labelledby="admin-recent-title">
                <div class="admin-card-header">
                    <h2 id="admin-recent-title" class="admin-section-title">Últimos legajos</h2>
                    @if (Route::has('legajos.index'))
                        <a href="{{ route('legajos.index') }}" class="admin-link">Ver todos</a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    @if ($legajosRecientes->isNotEmpty())
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Persona</th>
                                    <th>Legajo</th>
                                    <th>Estado</th>
                                    <th>Alta</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($legajosRecientes as $legajo)
                                    <tr>
                                        <td>
                                            @if (Route::has('legajos.show'))
                                                <a href="{{ route('legajos.show', ['legajo' => $legajo->id]) }}">{{ $legajo->persona?->apellido }}, {{ $legajo->persona?->nombre }}</a>
                                            @else
                                                {{ $legajo->persona?->apellido }}, {{ $legajo->persona?->nombre }}
                                            @endif
                                        </td>
                                        <td>{{ $legajo->numero_legajo ?: '—' }}</td>
                                        <td><span class="admin-pill">{{ $legajo->estado ?: 'Registrada' }}</span></td>
                                        <td>{{ $legajo->creado_en?->format('d/m/Y') ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="admin-empty">No hay legajos registrados.</div>
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection
