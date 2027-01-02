<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller
{
    /** For public routes, where signing in is optional. */
    protected function isAdmin(Request $request): bool
    {
        return (bool) $request->user('sanctum')?->isAdmin();
    }

    /** The signed-in student, or null for visitors and the admin. */
    protected function student(Request $request): ?User
    {
        $user = $request->user('sanctum');

        return $user?->isStudent() ? $user : null;
    }
}
