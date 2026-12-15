<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $state = match (true) {
            $user === null => 'guest',
            $user->player === null => 'onboarding',
            default => 'ready',
        };

        return response()->json(['state' => $state])->header('Cache-Control', 'no-store, private');
    }

    public function register(Request $request): Response
    {
        if (Auth::guard('web')->check()) {
            return response()->noContent();
        }

        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        // The default bcrypt driver limits passwords to 72 bytes.
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'The password must be at most 72 bytes.']);
        }

        if (str_contains($data['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'The password contains an unsupported character.']);
        }

        try {
            $user = User::create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'That email address is already registered.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->noContent();
    }

    public function login(Request $request): Response
    {
        if (Auth::guard('web')->check()) {
            return response()->noContent();
        }

        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (strlen($data['password']) > 72 || str_contains($data['password'], "\0") || ! Auth::guard('web')->attempt($data)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $request->session()->regenerate();

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => strtolower(trim($email))]);
        }
    }
}
