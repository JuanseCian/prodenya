<?php

namespace App\Console\Commands;

use App\Exceptions\SincronizacionEnCursoException;
use App\Services\HostingerMailboxService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('mailbox:sync {--days= : Cantidad de días de histórico a sincronizar}')]
#[Description('Sincroniza el correo institucional (IMAP) con Mailbox')]
class SyncHostingerMailbox extends Command
{
    public function handle(HostingerMailboxService $mailbox): int
    {
        if (! config('services.hostinger_mailbox.enabled')) {
            $this->warn('La sincronización del buzón está deshabilitada en este entorno.');

            return self::SUCCESS;
        }

        try {
            $days = $this->option('days');
            $synchronized = $mailbox->sync($days !== null ? max(1, (int) $days) : null);
            $this->info("{$synchronized} correo(s) sincronizado(s) desde el correo institucional.");

            return self::SUCCESS;
        } catch (SincronizacionEnCursoException $exception) {
            $this->info($exception->getMessage());

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
