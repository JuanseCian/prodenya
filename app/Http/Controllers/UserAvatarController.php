<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserAvatarController extends Controller
{
    /**
     * Sirve la foto de perfil desde el disco, sin depender del enlace
     * public/storage ni de APP_URL (que suelen fallar en hosting compartido).
     */
    public function __invoke(User $user): StreamedResponse
    {
        $disco = Storage::disk('public');

        abort_unless($user->avatar_path && $disco->exists($user->avatar_path), 404);

        return $disco->response($user->avatar_path, null, [
            'Cache-Control' => 'private, max-age=604800, immutable',
        ]);
    }
}
