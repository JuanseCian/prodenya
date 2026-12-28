<?php

namespace App\Services;

use App\Exceptions\CorreoInstitucionalException;
use App\Exceptions\SincronizacionEnCursoException;
use App\Jobs\ClassifyMailMessage;
use App\Mail\MailboxMessage;
use App\Models\MailMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

class HostingerMailboxService
{
    /** Correos que trae como máximo cada actualización manual; el resto llega en la siguiente. */
    public const MAXIMO_POR_ACTUALIZACION = 50;

    /**
     * Send an outgoing message through Hostinger and retain it in the mailbox.
     *
     * @param  array<int, array{path: string, name: string, mime: string, size: int}>  $attachments
     */
    public function send(
        string $toEmail,
        string $subject,
        string $body,
        array $attachments = [],
        ?MailMessage $replyTo = null,
        ?string $ccEmail = null,
        ?string $bccEmail = null,
    ): MailMessage {
        Mail::mailer('hostinger')
            ->to($toEmail)
            ->cc($ccEmail ? [$ccEmail] : [])
            ->bcc($bccEmail ? [$bccEmail] : [])
            ->send(new MailboxMessage($subject, $body, $attachments, $replyTo?->message_id, $ccEmail, $bccEmail));

        return MailMessage::create([
            'message_id' => '<'.Str::uuid().'@prodenya.local>',
            'provider' => 'hostinger',
            'folder' => 'sent',
            'direction' => 'outgoing',
            'thread_id' => $replyTo?->thread_id ?: $replyTo?->message_id,
            'in_reply_to' => $replyTo?->message_id,
            'from_name' => config('mail.from.name'),
            'from_email' => config('services.hostinger_mailbox.address'),
            'to_email' => $toEmail,
            'cc_email' => $ccEmail,
            'bcc_email' => $bccEmail,
            'subject' => $subject,
            'body_text' => $body,
            'body_html' => null,
            'sent_at' => now(),
            'received_at' => null,
            'synced_at' => now(),
            'is_read' => true,
            'preview' => str($body)->squish()->limit(180)->toString(),
            'has_attachments' => $attachments !== [],
            'estado' => 'Respondido',
            'attachments' => $attachments,
        ]);
    }

    /**
     * Synchronize messages from the mailbox's IMAP inbox.
     *
     * A null day range only fetches UIDs newer than the last synchronized
     * message. Passing a day range is reserved for an explicit backfill.
     */
    /**
     * Trae los correos nuevos de la casilla, de los más viejos a los más nuevos.
     *
     * @param  int|null  $limite  Cantidad máxima de correos a traer (null: todos). Como se avanza por
     *                            UID, los que quedan afuera llegan en la siguiente sincronización.
     *
     * @throws SincronizacionEnCursoException si ya hay otra sincronización de esta casilla
     */
    public function sync(?int $days = null, ?int $limite = null): int
    {
        $config = config('services.hostinger_mailbox');

        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Faltan las credenciales IMAP del correo institucional en el entorno.');
        }

        $client = (new ClientManager)->make([
            'host' => $config['host'],
            'port' => $config['port'],
            'encryption' => $config['encryption'] ?? 'ssl',
            'validate_cert' => $config['validate_cert'] ?? true,
            'username' => $username,
            'password' => $password,
            'protocol' => 'imap',
            'timeout' => (int) ($config['timeout'] ?? 15),
        ]);

        $candado = SincronizacionEnCursoException::tomarCandado('hostinger:'.$username);

        try {
            $client->connect();
        } catch (Throwable $exception) {
            $candado->release();

            throw CorreoInstitucionalException::desdeConexion($exception, (string) $config['host']);
        }

        try {
            $folder = $client->getFolder((string) ($config['folder'] ?? 'INBOX'));

            if (! $folder) {
                throw new RuntimeException('No se encontró la carpeta configurada en el buzón IMAP.');
            }

            // Los UID son propios de cada casilla: se toma el último de esta cuenta.
            $lastUid = (int) ($this->mensajesDeLaCuenta($config)->max('mailbox_uid') ?? 0);
            $query = $folder->query()->leaveUnread();

            // La primera vez se trae solo lo reciente, para no descargar toda la casilla.
            $tomados = 0;
            $messages = match (true) {
                $days !== null => $query->whereSince(now()->subDays($days))->get(),
                // Los UID llegan en orden: se toman los siguientes al último guardado, hasta el límite.
                $lastUid > 0 => $query->filter(function (mixed $uid) use ($lastUid, $limite, &$tomados): bool {
                    if ((int) $uid <= $lastUid || ($limite !== null && $tomados >= $limite)) {
                        return false;
                    }

                    $tomados++;

                    return true;
                }),
                $limite !== null => $query->whereSince(now()->subDays((int) ($config['sync_days'] ?? 30)))
                    ->setFetchOrderAsc()
                    ->limit($limite)
                    ->get(),
                default => $query->whereSince(now()->subDays((int) ($config['sync_days'] ?? 30)))->get(),
            };

            $synchronized = 0;

            foreach ($messages->sortBy(fn (Message $message): int => (int) $message->uid) as $message) {
                $this->synchronizeMessage($message, $config);
                $synchronized++;
            }

            return $synchronized;
        } finally {
            $client->disconnect();
            $candado->release();
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function synchronizeMessage(Message $message, array $config): void
    {
        $uid = (int) $message->uid;
        $messageId = $this->attributeString($message->message_id)
            ?: sprintf('<webklex-%d@%s>', $uid, $config['host']);
        $sender = $message->from?->first();
        $senderEmail = $sender?->mail ? strtolower($sender->mail) : '';

        $record = $this->mensajesDeLaCuenta($config)
            ->where('mailbox_uid', $uid)
            ->first()
            ?? MailMessage::query()->where('provider', 'hostinger')->where('message_id', $messageId)->first()
            ?? new MailMessage;
        $isNew = ! $record->exists;

        $record->fill([
            'message_id' => $messageId,
            'provider' => 'hostinger',
            'folder' => 'inbox',
            'mailbox_uid' => $uid,
            'direction' => 'incoming',
            'thread_id' => $this->attributeString($message->references)
                ?: $this->attributeString($message->in_reply_to)
                    ?: $messageId,
            'in_reply_to' => $this->attributeString($message->in_reply_to) ?: null,
            'from_name' => $sender?->personal ? $this->decodeMime($sender->personal) : null,
            'from_email' => $senderEmail ?: 'desconocido@hostinger.invalid',
            'to_email' => $config['to_email'],
            'subject' => $this->attributeString($message->subject),
            'body_text' => $this->textBody($message),
            'body_html' => $message->hasHTMLBody() ? $message->getHTMLBody() : null,
            'attachments' => $this->storeAttachments($message),
            'preview' => str($this->textBody($message))->squish()->limit(180)->toString(),
            'has_attachments' => $message->getAttachments() !== [],
            'received_at' => $this->receivedAt($message),
            'synced_at' => now(),
        ]);

        if ($isNew) {
            $record->is_read = false;
            $record->estado = 'Nuevo';
        }

        $record->save();

        if ($isNew) {
            ClassifyMailMessage::dispatch($record->id);
        }
    }

    /**
     * Correos recibidos en esta casilla: los de otra casilla IMAP configurada antes
     * tienen otros UID y no deben mezclarse.
     *
     * @param  array<string, mixed>  $config
     * @return Builder<MailMessage>
     */
    private function mensajesDeLaCuenta(array $config): Builder
    {
        return MailMessage::query()
            ->where('provider', 'hostinger')
            ->where('direction', 'incoming')
            ->where('to_email', $config['to_email']);
    }

    private function textBody(Message $message): string
    {
        if ($message->hasTextBody()) {
            return trim($message->getTextBody());
        }

        if ($message->hasHTMLBody()) {
            return trim(strip_tags($message->getHTMLBody()));
        }

        return '';
    }

    /**
     * @return array<int, array{path: string, name: string, mime: string, size: int}>
     */
    private function storeAttachments(Message $message): array
    {
        $attachments = [];

        foreach ($message->getAttachments() as $attachment) {
            $name = $attachment->name ?: 'adjunto';
            $path = 'mail-attachments/'.Str::uuid().'-'.Str::slug(pathinfo($name, PATHINFO_FILENAME));
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            if ($extension !== '') {
                $path .= '.'.strtolower($extension);
            }

            Storage::disk('local')->put($path, (string) $attachment->content);

            $attachments[] = [
                'path' => $path,
                'name' => $name,
                'mime' => $attachment->getMimeType() ?: 'application/octet-stream',
                'size' => (int) ($attachment->size ?: strlen((string) $attachment->content)),
            ];
        }

        return $attachments;
    }

    private function attributeString(mixed $attribute): string
    {
        return $this->decodeMime(trim((string) $attribute));
    }

    /**
     * Decode RFC 2047 encoded-words (=?UTF-8?Q?...?=) left undecoded when
     * the native imap extension (used internally by webklex as a shortcut)
     * is not available.
     */
    private function decodeMime(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        return trim((string) mb_decode_mimeheader($value));
    }

    private function receivedAt(Message $message): CarbonImmutable
    {
        try {
            $date = $message->date?->toDate();

            return $date ? CarbonImmutable::parse($date) : now();
        } catch (Throwable $exception) {
            Log::warning('No se pudo interpretar la fecha de un correo del buzón.', [
                'uid' => $message->uid,
            ]);

            return now();
        }
    }
}
