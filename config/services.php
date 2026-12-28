<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * API de Entramados (responsabilidad penal juvenil): solo lectura, con la clave en el
     * encabezado API-KEY. Se consulta únicamente en legajos con esa problemática.
     */
    'entramados' => [
        'url' => env('ENTRAMADOS_API_URL'),
        'key' => env('ENTRAMADOS_API_KEY'),
        'timeout' => (int) env('ENTRAMADOS_API_TIMEOUT', 3),
    ],

    /*
    | API de la Dirección de Género: autocompletado por DNI (abierto) y marcas de víctima o
    | agresor para el legajo (con la misma clave que usan Género y Entramados).
    */
    'genero' => [
        'url' => env('GENERO_API_URL'),
        'key' => env('GENERO_API_KEY'),
        'timeout' => (int) env('GENERO_API_TIMEOUT', 3),
    ],

    'mapbox' => [
        'token' => env('MAPBOX_ACCESS_TOKEN'),
    ],

    /*
     * LibreOffice convierte los Word de las actas a PDF (modo headless).
     * En macOS suele estar en /Applications/LibreOffice.app/Contents/MacOS/soffice.
     */
    /*
     * REUNA (registro provincial de niñez): solo lo creado desde esta fecha cuenta como
     * pendiente de cargar. Lo anterior se asume cargado a mano antes de esta función.
     */
    'reuna' => [
        'pendientes_desde' => env('REUNA_PENDIENTES_DESDE', '2026-12-22'),
    ],

    'libreoffice' => [
        'binary' => env('LIBREOFFICE_BINARY', 'soffice'),
        'timeout' => (int) env('LIBREOFFICE_TIMEOUT', 60),
    ],

    'hostinger_mailbox' => [
        'enabled' => env('HOSTINGER_MAILBOX_ENABLED', false),
        'host' => env('HOSTINGER_IMAP_HOST', 'imap.hostinger.com'),
        'port' => (int) env('HOSTINGER_IMAP_PORT', 993),
        'encryption' => env('HOSTINGER_IMAP_ENCRYPTION', 'ssl'),
        'validate_cert' => env('HOSTINGER_IMAP_VALIDATE_CERT', true),
        'username' => env('HOSTINGER_IMAP_USERNAME', 'prodenya@desarrollohumanosn.com'),
        'password' => env('HOSTINGER_IMAP_PASSWORD'),
        'folder' => env('HOSTINGER_IMAP_FOLDER', 'INBOX'),
        'sync_days' => max(1, (int) env('HOSTINGER_IMAP_SYNC_DAYS', 30)),
        // Segundos de espera de la conexión IMAP antes de dar el servidor por caído.
        'timeout' => max(5, (int) env('HOSTINGER_IMAP_TIMEOUT', 15)),
        'address' => env('HOSTINGER_MAILBOX_ADDRESS', 'prodenya@desarrollohumanosn.com'),
        'to_email' => env('HOSTINGER_MAILBOX_ADDRESS', 'prodenya@desarrollohumanosn.com'),
        'smtp' => [
            'host' => env('HOSTINGER_SMTP_HOST', 'smtp.hostinger.com'),
            'port' => (int) env('HOSTINGER_SMTP_PORT', 465),
            'encryption' => env('HOSTINGER_SMTP_ENCRYPTION', 'ssl'),
            'username' => env('HOSTINGER_SMTP_USERNAME', 'prodenya@desarrollohumanosn.com'),
            'password' => env('HOSTINGER_SMTP_PASSWORD'),
        ],
    ],

    'google_gmail' => [
        'enabled' => env('GOOGLE_GMAIL_ENABLED', false),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_GMAIL_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
        'address' => env('GOOGLE_GMAIL_ADDRESS', 'prodenya.sn@gmail.com'),
        'scopes' => [
            'https://www.googleapis.com/auth/gmail.readonly',
            'https://www.googleapis.com/auth/gmail.send',
        ],
    ],

];
