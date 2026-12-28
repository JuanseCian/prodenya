<?php

namespace App\Http\Controllers;

use App\Enums\MailClassificationCategory;
use App\Enums\MailClassificationPriority;
use App\Enums\MailClassificationStatus;
use App\Exceptions\CorreoInstitucionalException;
use App\Exceptions\SincronizacionEnCursoException;
use App\Models\AuditoriaEvento;
use App\Models\DerivacionCaso;
use App\Models\Legajo;
use App\Models\MailMessage;
use App\Models\Tarea;
use App\Models\User;
use App\Services\DerivacionNotificationService;
use App\Services\GoogleGmailService;
use App\Services\HostingerMailboxService;
use App\Services\MailboxCuentas;
use App\Services\MailClassificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MailboxController extends Controller
{
    /** @var array<int, string> */
    private const RESPONSABLE_ROLES = [
        'admin',
        'oficios',
        'coordinador',
        'profesional',
        'administrativo',
        'operador',
    ];

    /** @var array<int, string> */
    private const MAILBOX_FOLDERS = ['inbox', 'sent', 'archive', 'spam', 'trash'];

    public function index(Request $request, GoogleGmailService $google, MailboxCuentas $cuentas): Response
    {
        $cuenta = $cuentas->resolver($request->query('cuenta'));
        $proveedor = $cuenta['proveedor'] ?? null;
        /** Sin cuentas habilitadas (entornos de prueba) se muestran todos los mensajes. */
        $deLaCuenta = fn (): Builder => MailMessage::query()->when($proveedor, fn (Builder $query) => $query->where('provider', $proveedor));
        $buscar = trim((string) $request->query('buscar', ''));
        $soloNoLeidos = $request->boolean('no_leidos');
        $estado = $request->query('estado');
        $clasificacion = $request->query('clasificacion');
        $clasificacionEstado = $request->query('clasificacion_estado');
        $prioridad = $request->query('prioridad');
        $remitente = trim((string) $request->query('remitente', ''));
        $asunto = trim((string) $request->query('asunto', ''));
        $conAdjuntos = $request->has('con_adjuntos') ? $request->boolean('con_adjuntos') : null;
        $legajoId = $request->integer('legajo_id') ?: null;
        $folder = $request->query('folder', 'inbox');
        $estados = ['Nuevo', 'Clasificado', 'Derivado', 'Respondido', 'Desestimado'];

        $folder = in_array($folder, self::MAILBOX_FOLDERS, true) ? $folder : 'inbox';
        $messageQuery = $deLaCuenta()
            ->select([
                'id',
                'message_id',
                'provider',
                'provider_message_id',
                'folder',
                'direction',
                'thread_id',
                'from_name',
                'from_email',
                'to_email',
                'subject',
                'preview',
                'received_at',
                'sent_at',
                'is_read',
                'is_starred',
                'has_attachments',
                'estado',
                'clasificacion_categoria',
                'clasificacion_estado',
                'clasificacion_confianza',
                'clasificacion_metodo',
                'clasificacion_revisado_en',
                'clasificacion_revisado_por',
                'clasificacion_motivos',
                'prioridad',
            ])
            ->when($folder === 'sent', fn (Builder $query) => $query->where('direction', 'outgoing'))
            ->when($folder !== 'sent', fn (Builder $query) => $query
                ->where('folder', $folder)
                ->when($folder === 'inbox', fn (Builder $query) => $query->where('direction', 'incoming')))
            ->when($buscar !== '', function (Builder $query) use ($buscar): void {
                $query->where(function (Builder $query) use ($buscar): void {
                    $query->where('subject', 'like', "%{$buscar}%")
                        ->orWhere('from_name', 'like', "%{$buscar}%")
                        ->orWhere('from_email', 'like', "%{$buscar}%")
                        ->orWhere('to_email', 'like', "%{$buscar}%")
                        ->orWhere('preview', 'like', "%{$buscar}%")
                        ->orWhere('body_text', 'like', "%{$buscar}%")
                        ->orWhereHas('legajos', fn (Builder $query) => $query->where('numero_legajo', 'like', "%{$buscar}%"));
                });
            })
            ->when($soloNoLeidos, fn (Builder $query) => $query->where('is_read', false))
            ->when(in_array($estado, $estados, true), fn (Builder $query) => $query->where('estado', $estado))
            ->when(in_array($clasificacion, MailClassificationCategory::values(), true), fn (Builder $query) => $query->where('clasificacion_categoria', $clasificacion))
            ->when(in_array($clasificacionEstado, MailClassificationStatus::values(), true), fn (Builder $query) => $query->where('clasificacion_estado', $clasificacionEstado))
            ->when(in_array($prioridad, MailClassificationPriority::values(), true), fn (Builder $query) => $query->where('prioridad', $prioridad))
            ->when($remitente !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($remitente): void {
                $query->where('from_name', 'like', "%{$remitente}%")
                    ->orWhere('from_email', 'like', "%{$remitente}%");
            }))
            ->when($asunto !== '', fn (Builder $query) => $query->where('subject', 'like', "%{$asunto}%"))
            ->when($conAdjuntos !== null, fn (Builder $query) => $query->where('has_attachments', $conAdjuntos))
            ->when($legajoId, fn (Builder $query) => $query->whereHas('legajos', fn (Builder $query) => $query->whereKey($legajoId)))
            ->with([
                'legajos:id,numero_legajo',
                'tareas' => fn ($query) => $query
                    ->whereNotIn('estado', ['completada', 'cancelada'])
                    ->latest(),
                'derivaciones' => fn ($query) => $query
                    ->whereNotIn('estado', ['rechazada', 'cancelada'])
                    ->latest(),
            ])
            ->orderByDesc('received_at')
            ->orderByDesc('id');

        $mensajes = $messageQuery->paginate(25)->withQueryString();
        $mensajes->setCollection($mensajes->getCollection()->map(
            fn (MailMessage $mensaje): array => $this->mapMensaje($mensaje),
        ));

        return Inertia::render('mailbox/index', [
            'mensajes' => $mensajes,
            'columnas' => [[
                'asunto' => 'Bandeja de entrada',
                'mensajes' => $mensajes->getCollection()->all(),
            ]],
            'filtros' => [
                'buscar' => $buscar !== '' ? $buscar : null,
                'no_leidos' => $soloNoLeidos,
                'estado' => in_array($estado, $estados, true) ? $estado : null,
                'clasificacion' => in_array($clasificacion, MailClassificationCategory::values(), true) ? $clasificacion : null,
                'clasificacion_estado' => in_array($clasificacionEstado, MailClassificationStatus::values(), true) ? $clasificacionEstado : null,
                'prioridad' => in_array($prioridad, MailClassificationPriority::values(), true) ? $prioridad : null,
                'remitente' => $remitente !== '' ? $remitente : null,
                'asunto' => $asunto !== '' ? $asunto : null,
                'con_adjuntos' => $conAdjuntos,
                'legajo_id' => $legajoId,
                'folder' => $folder,
                'cuenta' => $cuenta['clave'] ?? null,
            ],
            'carpetas' => [
                'inbox' => $deLaCuenta()->where('folder', 'inbox')->count(),
                'sent' => $deLaCuenta()->where('direction', 'outgoing')->count(),
                'archive' => $deLaCuenta()->where('folder', 'archive')->count(),
                'spam' => $deLaCuenta()->where('folder', 'spam')->count(),
                'trash' => $deLaCuenta()->where('folder', 'trash')->count(),
            ],
            'noLeidos' => $deLaCuenta()->where('folder', 'inbox')->where('is_read', false)->count(),
            'cuentas' => $this->resumenCuentas($cuentas),
            'cuentaActual' => $cuenta['clave'] ?? null,
            'estados' => $estados,
            'clasificaciones' => collect(MailClassificationCategory::cases())->map(fn (MailClassificationCategory $category) => [
                'value' => $category->value,
                'label' => $category->label(),
            ])->all(),
            'clasificacionEstados' => MailClassificationStatus::values(),
            'prioridades' => MailClassificationPriority::values(),
            'syncError' => session('errors')?->getBag('default')->first('mailbox'),
            'googleConfigured' => $google->isConfigured(),
            'googleConnected' => $google->isConnected(),
            'googleEmail' => $google->connectedEmail(),
            'googleSendAccess' => $google->hasSendAccess(),
            'responsables' => User::query()
                ->with('rol')
                ->where('activo', true)
                ->whereHas('rol', fn ($query) => $query->whereIn('nombre', self::RESPONSABLE_ROLES))
                ->orderBy('name')
                ->get(['id', 'name', 'profesion', 'rol_id'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'profesion' => $user->profesion,
                    'rol' => $user->rol?->nombre,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function show(Request $request, MailMessage $mailMessage): JsonResponse
    {
        abort_unless($request->user()?->tieneRol('admin', 'oficios', 'coordinador'), 403);

        $mailMessage->load([
            'legajos:id,numero_legajo',
            'tareas' => fn ($query) => $query->whereNotIn('estado', ['completada', 'cancelada'])->latest(),
            'derivaciones' => fn ($query) => $query->whereNotIn('estado', ['rechazada', 'cancelada'])->latest(),
        ]);

        return response()->json(['message' => $this->mapMensaje($mailMessage, true)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMensaje(MailMessage $mensaje, bool $includeContent = false): array
    {
        $attachments = collect($mensaje->attachments ?? [])->values()->map(
            fn (array $attachment, int $index): array => [
                'index' => $index,
                'name' => $attachment['name'] ?? 'Adjunto',
                'mime' => $attachment['mime'] ?? 'application/octet-stream',
                'size' => (int) ($attachment['size'] ?? 0),
            ],
        )->all();

        return [
            'id' => $mensaje->id,
            'message_id' => $mensaje->message_id,
            'provider' => $mensaje->provider,
            'provider_message_id' => $mensaje->provider_message_id,
            'folder' => $mensaje->folder,
            'direction' => $mensaje->direction,
            'subject' => $mensaje->subject ?: '(Sin asunto)',
            'from_name' => $mensaje->from_name,
            'from_email' => $mensaje->from_email,
            'to_email' => $mensaje->to_email,
            'cc_email' => $mensaje->cc_email,
            'bcc_email' => $mensaje->bcc_email,
            'received_at' => $mensaje->received_at?->toIso8601String(),
            'sent_at' => $mensaje->sent_at?->toIso8601String(),
            'is_read' => $mensaje->is_read,
            'is_starred' => $mensaje->is_starred,
            'has_attachments' => $mensaje->has_attachments || $attachments !== [],
            'estado' => $mensaje->estado,
            'clasificacion_categoria' => $mensaje->clasificacion_categoria?->value,
            'clasificacion_categoria_label' => $mensaje->clasificacion_categoria?->label(),
            'clasificacion_estado' => $mensaje->clasificacion_estado?->value,
            'clasificacion_confianza' => $mensaje->clasificacion_confianza,
            'clasificacion_metodo' => $mensaje->clasificacion_metodo?->value,
            'clasificacion_revisado_en' => $mensaje->clasificacion_revisado_en?->toIso8601String(),
            'clasificacion_revisado_por' => $mensaje->clasificacion_revisado_por,
            'clasificacion_motivos' => $mensaje->clasificacion_motivos ?? [],
            'prioridad' => $mensaje->prioridad?->value,
            'body_text' => $includeContent ? $mensaje->body_text : null,
            'attachments' => $attachments,
            'legajos' => $mensaje->legajos->filter(fn (Legajo $legajo): bool => $this->puedeAccederLegajo(
                request()->user(),
                $legajo,
                'persona',
            ))->map(fn (Legajo $legajo) => [
                'id' => $legajo->id,
                'numero_legajo' => $legajo->numero_legajo,
            ])->values()->all(),
            'derivacion' => ($derivacion = $mensaje->derivaciones->first()) ? [
                'asignado_a' => $derivacion->destinatario_id,
                'fecha_limite' => $derivacion->fecha_limite?->toDateString(),
            ] : ($mensaje->tareas->first() ? [
                'asignado_a' => $mensaje->tareas->first()->asignado_a,
                'fecha_limite' => $mensaje->tareas->first()->fecha_limite?->toDateString(),
            ] : null),
            'preview' => $mensaje->preview ?: str($mensaje->body_text)->squish()->limit(180)->toString(),
        ];
    }

    public function sync(Request $request, HostingerMailboxService $mailbox, GoogleGmailService $google, MailboxCuentas $cuentas): RedirectResponse
    {
        $cuenta = $cuentas->resolver($request->input('cuenta'));

        if ($cuenta === null) {
            return back()->withErrors([
                'mailbox' => 'La sincronización del buzón está deshabilitada en este entorno.',
            ]);
        }

        if ($cuenta['clave'] === MailboxCuentas::GMAIL) {
            if (! $google->isConnected()) {
                return back()->withErrors(['mailbox' => 'Vinculá la cuenta de Gmail antes de sincronizar.']);
            }

            try {
                $synchronized = $google->sync(limite: GoogleGmailService::MAXIMO_POR_ACTUALIZACION);
                Inertia::flash('toast', [
                    'type' => 'success',
                    'message' => $this->mensajeSincronizados($synchronized, 'desde Gmail', GoogleGmailService::MAXIMO_POR_ACTUALIZACION),
                ]);

                return back();
            } catch (SincronizacionEnCursoException $exception) {
                return back()->withErrors(['mailbox' => $exception->getMessage()]);
            } catch (Throwable $exception) {
                report($exception);

                $message = str_contains($exception->getMessage(), 'Quota exceeded')
                    ? 'Google alcanzó el límite temporal de Gmail. Esperá un minuto y volvé a intentar.'
                    : 'No se pudo sincronizar Gmail. Volvé a vincular la cuenta.';

                return back()->withErrors(['mailbox' => $message]);
            }
        }

        try {
            $synchronized = $mailbox->sync(limite: HostingerMailboxService::MAXIMO_POR_ACTUALIZACION);
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $this->mensajeSincronizados($synchronized, 'del correo institucional', HostingerMailboxService::MAXIMO_POR_ACTUALIZACION),
            ]);
        } catch (SincronizacionEnCursoException $exception) {
            return back()->withErrors(['mailbox' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['mailbox' => $exception instanceof CorreoInstitucionalException
                ? $exception->getMessage()
                : 'No se pudo sincronizar el correo institucional. Verificá el servidor, el usuario y la contraseña.']);
        }

        return back();
    }

    /**
     * Mensaje del resultado de una actualización. Si llegó al tope, avisa que puede haber más.
     */
    private function mensajeSincronizados(int $cantidad, string $origen, int $limite): string
    {
        $mensaje = match ($cantidad) {
            0 => "No hay correos nuevos {$origen}.",
            1 => "Se sincronizó 1 correo nuevo {$origen}.",
            default => "Se sincronizaron {$cantidad} correos nuevos {$origen}.",
        };

        return $cantidad >= $limite
            ? $mensaje.' Puede haber más: volvé a tocar Actualizar.'
            : $mensaje;
    }

    public function googleRedirect(Request $request, GoogleGmailService $google): RedirectResponse
    {
        if (! $google->isConfigured()) {
            return redirect()->route('mailbox.index')->withErrors([
                'mailbox' => 'Faltan las credenciales OAuth de Google en el entorno.',
            ]);
        }

        $state = Str::random(64);
        $request->session()->put('google_oauth_state', $state);

        return redirect()->away($google->authorizationUrl($state));
    }

    public function googleCallback(Request $request, GoogleGmailService $google): RedirectResponse
    {
        $state = (string) $request->session()->pull('google_oauth_state');

        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return redirect()->route('mailbox.index')->withErrors([
                'mailbox' => 'La validación de seguridad de Google no fue válida.',
            ]);
        }

        if ($request->filled('error')) {
            return redirect()->route('mailbox.index')->withErrors([
                'mailbox' => 'La autorización de Gmail fue cancelada.',
            ]);
        }

        $code = (string) $request->query('code');

        if ($code === '') {
            return redirect()->route('mailbox.index')->withErrors([
                'mailbox' => 'Google no devolvió un código de autorización.',
            ]);
        }

        try {
            $token = $google->authorize($code);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('mailbox.index')->withErrors([
                'mailbox' => 'No se pudo vincular la cuenta de Gmail.',
            ]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Gmail vinculado: {$token->email}.",
        ]);

        return redirect()->route('mailbox.index');
    }

    public function googleDisconnect(GoogleGmailService $google): RedirectResponse
    {
        $google->disconnect();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'La cuenta de Gmail fue desvinculada.',
        ]);

        return back();
    }

    public function send(Request $request, HostingerMailboxService $mailbox, GoogleGmailService $google, MailboxCuentas $cuentas): RedirectResponse
    {
        $data = $request->validate([
            'cuenta' => ['nullable', Rule::in(array_keys(MailboxCuentas::PROVEEDORES))],
            'to_email' => ['required', 'email', 'max:255'],
            'cc_email' => ['nullable', 'email', 'max:255'],
            'bcc_email' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:100000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,txt,zip'],
        ]);

        $porGmail = $this->enviaPorGmail($cuentas, $google, $data['cuenta'] ?? null);
        $attachments = $this->storeAttachments($request);

        try {
            if ($porGmail) {
                $google->send($data['to_email'], $data['subject'], $data['body'], $attachments, null, $data['cc_email'] ?? null, $data['bcc_email'] ?? null);
            } else {
                $mailbox->send($data['to_email'], $data['subject'], $data['body'], $attachments, null, $data['cc_email'] ?? null, $data['bcc_email'] ?? null);
            }
        } catch (Throwable $exception) {
            $this->deleteAttachments($attachments);
            report($exception);

            $message = $porGmail
                ? 'No se pudo enviar el correo por Gmail. Volvé a autorizar la cuenta.'
                : 'No se pudo enviar el correo. Verificá la configuración SMTP.';

            return back()->withErrors(['mailbox' => $message]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Correo enviado correctamente.']);

        return back();
    }

    public function reply(Request $request, MailMessage $mailMessage, HostingerMailboxService $mailbox, GoogleGmailService $google, MailboxCuentas $cuentas): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'cc_email' => ['nullable', 'email', 'max:255'],
            'bcc_email' => ['nullable', 'email', 'max:255'],
            'body' => ['required', 'string', 'max:100000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,txt,zip'],
        ]);

        if (! filter_var($mailMessage->from_email, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors(['mailbox' => 'El remitente no tiene una dirección válida para responder.']);
        }

        // Se responde desde la cuenta que recibió el correo.
        $porGmail = $this->enviaPorGmail($cuentas, $google, $cuentas->claveDeProveedor((string) $mailMessage->provider));
        $attachments = $this->storeAttachments($request);

        try {
            if ($porGmail) {
                $google->send($mailMessage->from_email, $data['subject'], $data['body'], $attachments, $mailMessage, $data['cc_email'] ?? null, $data['bcc_email'] ?? null);
            } else {
                $mailbox->send($mailMessage->from_email, $data['subject'], $data['body'], $attachments, $mailMessage, $data['cc_email'] ?? null, $data['bcc_email'] ?? null);
            }
        } catch (Throwable $exception) {
            $this->deleteAttachments($attachments);
            report($exception);

            $message = $porGmail
                ? 'No se pudo enviar la respuesta por Gmail. Volvé a autorizar la cuenta.'
                : 'No se pudo enviar la respuesta. Verificá la configuración SMTP.';

            return back()->withErrors(['mailbox' => $message]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Respuesta enviada correctamente.']);

        return back();
    }

    /**
     * Gmail se usa solo si es la cuenta elegida (o la única habilitada); en otro
     * caso sale por el correo institucional, como antes de tener dos cuentas.
     */
    private function enviaPorGmail(MailboxCuentas $cuentas, GoogleGmailService $google, ?string $clave): bool
    {
        return $google->isEnabled() && $cuentas->resolver($clave)['clave'] === MailboxCuentas::GMAIL;
    }

    /**
     * @return list<array{clave: string, etiqueta: string, direccion: string, principal: bool, no_leidos: int}>
     */
    private function resumenCuentas(MailboxCuentas $cuentas): array
    {
        $noLeidos = MailMessage::query()
            ->where('folder', 'inbox')
            ->where('direction', 'incoming')
            ->where('is_read', false)
            ->selectRaw('provider, count(*) as total')
            ->groupBy('provider')
            ->pluck('total', 'provider');

        return array_map(fn (array $cuenta): array => [
            'clave' => $cuenta['clave'],
            'etiqueta' => $cuenta['etiqueta'],
            'direccion' => $cuenta['direccion'],
            'principal' => $cuenta['principal'],
            'no_leidos' => (int) ($noLeidos[$cuenta['proveedor']] ?? 0),
        ], $cuentas->habilitadas());
    }

    public function downloadAttachment(MailMessage $mailMessage, int $attachment): StreamedResponse
    {
        abort_unless($mailMessage->attachments[$attachment] ?? null, 404);
        $file = $mailMessage->attachments[$attachment];

        abort_unless(Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name'], [
            'Content-Type' => $file['mime'],
        ]);
    }

    /**
     * @return array<int, array{path: string, name: string, mime: string, size: int}>
     */
    private function storeAttachments(Request $request): array
    {
        $attachments = [];

        foreach ((array) $request->file('attachments', []) as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $attachments[] = [
                'path' => $file->store('mail-attachments'),
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => (int) ($file->getSize() ?: 0),
            ];
        }

        return $attachments;
    }

    /**
     * @param  array<int, array{path: string, name: string, mime: string, size: int}>  $attachments
     */
    private function deleteAttachments(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            Storage::disk('local')->delete($attachment['path']);
        }
    }

    public function markRead(MailMessage $mailMessage): RedirectResponse
    {
        $mailMessage->update(['is_read' => true]);

        return back();
    }

    public function buscarLegajos(Request $request): JsonResponse
    {
        $buscar = trim((string) $request->query('buscar', ''));

        if (mb_strlen($buscar) < 2) {
            return response()->json([]);
        }

        $digitos = preg_replace('/\D/', '', $buscar);
        $legajos = Legajo::query()
            ->with('persona')
            ->where('estado', '!=', 'eliminado')
            ->where(function ($query) use ($buscar, $digitos) {
                $query->where('numero_legajo', 'like', "%{$buscar}%")
                    ->orWhereHas('persona', function ($persona) use ($buscar, $digitos) {
                        $persona->where('nombre', 'like', "%{$buscar}%")
                            ->orWhere('apellido', 'like', "%{$buscar}%");

                        if ($digitos !== '') {
                            $persona->orWhere('dni', 'like', "%{$digitos}%");
                        }
                    });
            })
            ->orderBy('numero_legajo')
            ->limit(12)
            ->get()
            ->filter(fn (Legajo $legajo): bool => $this->puedeAccederLegajo(
                $request->user(),
                $legajo,
                'persona',
            ));

        return response()->json($legajos->map(fn (Legajo $legajo) => [
            'id' => $legajo->id,
            'numero_legajo' => $legajo->numero_legajo,
            'nombre' => trim(($legajo->persona?->apellido ?? '').', '.($legajo->persona?->nombre ?? '')),
            'dni' => $legajo->persona?->dni,
        ])->values());
    }

    public function classify(
        Request $request,
        MailMessage $mailMessage,
        DerivacionNotificationService $notificador,
        MailClassificationService $clasificador,
    ): RedirectResponse {
        $estados = ['Nuevo', 'Clasificado', 'Derivado', 'Respondido', 'Desestimado'];
        $datos = $request->validate([
            'estado' => ['required', Rule::in($estados)],
            'legajo_ids' => ['nullable', 'array'],
            'legajo_ids.*' => ['integer', Rule::exists(Legajo::class, 'id')],
            'asignado_a' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'fecha_limite' => ['nullable', 'date'],
            'clasificacion_categoria' => ['nullable', Rule::in(MailClassificationCategory::values())],
            'prioridad' => ['nullable', Rule::in(MailClassificationPriority::values())],
            'clasificacion_motivos' => ['nullable', 'array', 'max:10'],
            'clasificacion_motivos.*' => ['string', 'max:255'],
        ]);

        if ($datos['estado'] === 'Derivado' && empty($datos['asignado_a'])) {
            return back()->withErrors(['asignado_a' => 'Seleccioná una persona responsable para derivar el oficio.']);
        }

        if ($datos['estado'] === 'Derivado' && empty($datos['legajo_ids'])) {
            return back()->withErrors(['legajo_ids' => 'Vinculá al menos un legajo antes de derivar el oficio.']);
        }

        if ($datos['estado'] === 'Derivado' && ! $this->responsablesQuery()->whereKey($datos['asignado_a'])->exists()) {
            return back()->withErrors(['asignado_a' => 'La persona seleccionada no está habilitada para recibir derivaciones.']);
        }

        $legajoIds = array_values(array_unique($datos['legajo_ids'] ?? []));
        $legajosVisibles = Legajo::query()
            ->whereKey($legajoIds)
            ->get()
            ->filter(fn (Legajo $legajo): bool => $this->puedeAccederLegajo(
                $request->user(),
                $legajo,
                'persona',
            ));

        if ($legajosVisibles->count() !== count($legajoIds)) {
            return back()->withErrors(['legajo_ids' => 'No tenés permiso para vincular uno de los legajos seleccionados.']);
        }

        $destinatario = $datos['estado'] === 'Derivado'
            ? User::findOrFail($datos['asignado_a'])
            : null;

        DB::transaction(function () use ($datos, $mailMessage, $request, $notificador, $destinatario, $clasificador) {
            $legajoIds = array_values(array_unique($datos['legajo_ids'] ?? []));
            $legajosAnteriores = $mailMessage->legajos()->pluck('legajos.id')->map(fn ($id) => (int) $id)->values()->all();

            $mailMessage->update([
                'estado' => $datos['estado'],
                'clasificado_por' => $request->user()->id,
                'clasificado_en' => now(),
            ]);

            if (! empty($datos['clasificacion_categoria'])) {
                $clasificador->classifyManually(
                    $mailMessage,
                    MailClassificationCategory::from($datos['clasificacion_categoria']),
                    MailClassificationPriority::from($datos['prioridad'] ?? MailClassificationPriority::Normal->value),
                    $request->user(),
                    $datos['clasificacion_motivos'] ?? [],
                );
            }
            $mailMessage->legajos()->sync($legajoIds);
            if ($legajosAnteriores !== $legajoIds) {
                AuditoriaEvento::registrar('mail.legajos_vinculados', $mailMessage, [
                    'legajo_ids' => $legajosAnteriores,
                ], [
                    'legajo_ids' => $legajoIds,
                ]);
            }

            if ($datos['estado'] !== 'Derivado') {
                $mailMessage->tareas()
                    ->whereNotIn('estado', ['completada', 'cancelada'])
                    ->update([
                        'estado' => 'cancelada',
                        'completada_en' => null,
                    ]);
                $mailMessage->derivaciones()
                    ->whereIn('estado', [DerivacionCaso::ESTADO_PENDIENTE, DerivacionCaso::ESTADO_ACEPTADA])
                    ->get()
                    ->each(function (DerivacionCaso $derivacion) use ($notificador, $request): void {
                        $derivacion->update([
                            'estado' => DerivacionCaso::ESTADO_CANCELADA,
                            'cancelada_en' => now(),
                        ]);
                        $notificador->notificarCancelacion($derivacion, $request->user());
                    });

                return;
            }

            $tarea = Tarea::query()
                ->where('mail_message_id', $mailMessage->id)
                ->whereNotIn('estado', ['completada', 'cancelada'])
                ->first();

            if (! $tarea) {
                $tarea = Tarea::create([
                    'tipo' => 'oficio',
                    'titulo' => 'Revisar: '.($mailMessage->subject ?: 'comunicación sin asunto'),
                    'descripcion' => $mailMessage->body_text,
                    'prioridad' => 'normal',
                    'estado' => 'pendiente',
                    'fecha_limite' => $datos['fecha_limite'] ?? null,
                    'asignado_a' => $datos['asignado_a'],
                    'creado_por' => $request->user()->id,
                    'legajo_id' => $legajoIds[0] ?? null,
                    'mail_message_id' => $mailMessage->id,
                ]);
            } else {
                $tarea->update([
                    'asignado_a' => $datos['asignado_a'],
                    'fecha_limite' => $datos['fecha_limite'] ?? $tarea->fecha_limite,
                    'legajo_id' => $legajoIds[0] ?? null,
                ]);
            }

            $tarea->recursos()->where('tipo_recurso', 'legajo')->delete();
            foreach ($legajoIds as $legajoId) {
                $tarea->recursos()->create([
                    'tipo_recurso' => 'legajo',
                    'recurso_id' => $legajoId,
                ]);
            }
            $tarea->recursos()->firstOrCreate([
                'tipo_recurso' => 'mail',
                'recurso_id' => $mailMessage->id,
            ]);

            $derivacionesActivas = $mailMessage->derivaciones()
                ->whereIn('estado', [DerivacionCaso::ESTADO_PENDIENTE, DerivacionCaso::ESTADO_ACEPTADA])
                ->get();

            foreach ($derivacionesActivas as $derivacion) {
                if (! in_array($derivacion->legajo_id, $legajoIds, true)) {
                    $derivacion->update([
                        'estado' => DerivacionCaso::ESTADO_CANCELADA,
                        'cancelada_en' => now(),
                    ]);
                    $notificador->notificarCancelacion($derivacion, $request->user());
                }
            }

            foreach ($legajoIds as $legajoId) {
                $derivacion = $derivacionesActivas->firstWhere('legajo_id', $legajoId);

                if ($derivacion?->estado === DerivacionCaso::ESTADO_ACEPTADA) {
                    continue;
                }

                if ($derivacion) {
                    $destinatarioCambio = $derivacion->destinatario_id !== $destinatario?->id;
                    $derivacion->update([
                        'destinatario_id' => $datos['asignado_a'],
                        'motivo' => str($mailMessage->subject ?: 'Comunicación sin asunto')->limit(120)->toString(),
                        'detalle' => $mailMessage->body_text,
                        'fecha_limite' => $datos['fecha_limite'] ?? null,
                    ]);

                    if ($destinatarioCambio && $destinatario) {
                        $notificador->notificar(
                            $derivacion,
                            Legajo::findOrFail($legajoId),
                            $request->user(),
                            $destinatario,
                        );
                    }

                    continue;
                }

                $derivacion = DerivacionCaso::create([
                    'legajo_id' => $legajoId,
                    'solicitado_por' => $request->user()->id,
                    'destinatario_id' => $datos['asignado_a'],
                    'modo' => DerivacionCaso::MODO_ADICIONAL,
                    'estado' => DerivacionCaso::ESTADO_PENDIENTE,
                    'motivo' => str($mailMessage->subject ?: 'Comunicación sin asunto')->limit(120)->toString(),
                    'detalle' => $mailMessage->body_text,
                    'grupo_derivacion_id' => (string) Str::uuid(),
                    'fecha_limite' => $datos['fecha_limite'] ?? null,
                    'mail_message_id' => $mailMessage->id,
                ]);

                if ($destinatario) {
                    $notificador->notificar(
                        $derivacion,
                        Legajo::findOrFail($legajoId),
                        $request->user(),
                        $destinatario,
                    );
                }
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Clasificación y derivación guardadas.',
        ]);

        return back();
    }

    public function confirmClassification(
        Request $request,
        MailMessage $mailMessage,
        MailClassificationService $clasificador,
    ): RedirectResponse {
        abort_unless($request->user()?->tieneRol('admin', 'oficios', 'coordinador'), 403);

        DB::transaction(fn () => $clasificador->confirm($mailMessage, $request->user()));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Clasificación confirmada.',
        ]);

        return back();
    }

    /**
     * @return Builder<User>
     */
    private function responsablesQuery(): Builder
    {
        return User::query()
            ->where('activo', true)
            ->whereHas('rol', fn ($query) => $query->whereIn('nombre', self::RESPONSABLE_ROLES));
    }
}
