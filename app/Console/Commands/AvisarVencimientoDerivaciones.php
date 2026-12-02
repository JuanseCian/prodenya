<?php

namespace App\Console\Commands;

use App\Services\DerivacionNotificationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('derivaciones:avisar-vencimientos')]
#[Description('Avisa a solicitante y destinatario cuando una derivación pendiente está por vencer')]
class AvisarVencimientoDerivaciones extends Command
{
    public function handle(DerivacionNotificationService $notificador): int
    {
        try {
            $avisadas = $notificador->avisarVencimientosProximos();
            $this->info("{$avisadas} derivación(es) avisada(s).");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
