<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class SessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string} $input */
        $input = $request->validate([
            'email' => ['required', 'email'],
            // PHP can't hash a zero byte. Without this rule only an unknown address would end in an error.
            'password' => ['required', 'string', 'max:200', 'not_regex:/\x00/'],
        ]);
        $user = User::query()->where('email', $input['email'])->first();

        // The same answer for a wrong address and a wrong password, so nobody can find out who has an account. It takes the
        // same time, too: checking a password is slow on purpose, and so is this.
        if ($user === null) {
            Hash::make($input['password']);
        }
        if ($user === null || ! Hash::check($input['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'That email and password don’t match.']);
        }

        // The token carries what it may do, and the policy still looks at the person.
        $token = $user->createToken('dashboard', $user->role === Role::Editor ? ['read', 'edit', 'publish'] : ['read', 'edit'], now()->addHours(12));

        return response()->json(['token' => $token->plainTextToken, 'name' => $user->name, 'role' => $user->role], 201);
    }

    public function destroy(Request $request): Response
    {
        $request->user()?->currentAccessToken()->delete();

        return response()->noContent();
    }
}
