<?php

namespace App\Services;

/**
 * Cuentas de correo que muestra el buzón. La institucional (IMAP y SMTP) es la
 * principal; Gmail es la segunda. Cada mensaje guarda su proveedor, y con eso
 * se separan carpetas, contadores, envíos y sincronización por cuenta.
 */
class MailboxCuentas
{
    public const INSTITUCIONAL = 'institucional';

    public const GMAIL = 'gmail';

    /** @var array<string, string> */
    public const PROVEEDORES = [
        self::INSTITUCIONAL => 'hostinger',
        self::GMAIL => 'google',
    ];

    public function __construct(private GoogleGmailService $google) {}

    /**
     * Cuentas habilitadas en este entorno, con la principal primero.
     *
     * @return list<array{clave: string, proveedor: string, etiqueta: string, direccion: string, principal: bool}>
     */
    public function habilitadas(): array
    {
        $cuentas = [];

        if (config('services.hostinger_mailbox.enabled')) {
            $cuentas[] = [
                'clave' => self::INSTITUCIONAL,
                'proveedor' => self::PROVEEDORES[self::INSTITUCIONAL],
                'etiqueta' => 'Correo institucional',
                'direccion' => (string) config('services.hostinger_mailbox.address'),
                'principal' => true,
            ];
        }

        if ($this->google->isEnabled()) {
            $cuentas[] = [
                'clave' => self::GMAIL,
                'proveedor' => self::PROVEEDORES[self::GMAIL],
                'etiqueta' => 'Gmail',
                'direccion' => $this->google->connectedEmail() ?? (string) config('services.google_gmail.address'),
                'principal' => $cuentas === [],
            ];
        }

        return $cuentas;
    }

    /**
     * La cuenta pedida si está habilitada; si no, la principal. Null cuando no
     * hay ninguna habilitada.
     *
     * @return array{clave: string, proveedor: string, etiqueta: string, direccion: string, principal: bool}|null
     */
    public function resolver(?string $clave): ?array
    {
        $cuentas = $this->habilitadas();

        foreach ($cuentas as $cuenta) {
            if ($cuenta['clave'] === $clave) {
                return $cuenta;
            }
        }

        return $cuentas[0] ?? null;
    }

    /**
     * Cuenta desde la que se responde un mensaje: la que lo recibió, si sigue habilitada.
     */
    public function claveDeProveedor(string $proveedor): ?string
    {
        $clave = array_search($proveedor, self::PROVEEDORES, true);

        return $clave === false ? null : $clave;
    }
}
