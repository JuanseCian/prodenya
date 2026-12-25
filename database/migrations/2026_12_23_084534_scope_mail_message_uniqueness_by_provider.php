<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Con dos cuentas a la vez (institucional y Gmail), un mismo correo puede
 * llegar a las dos: el Message-ID pasa a ser único por proveedor. El UID de
 * IMAP es propio de cada casilla, así que deja de ser único en toda la tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->dropUnique(['message_id']);
            $table->unique(['provider', 'message_id']);
            $table->dropUnique(['mailbox_uid']);
            $table->index('mailbox_uid');
        });
    }

    public function down(): void
    {
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->dropIndex(['mailbox_uid']);
            $table->unique('mailbox_uid');
            $table->dropUnique(['provider', 'message_id']);
            $table->unique('message_id');
        });
    }
};
