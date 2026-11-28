<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Hash argon2id fictício, usado quando o e-mail não existe.
     * Assim o Hash::check é executado sempre, e o tempo de resposta
     * não revela se o e-mail está cadastrado (proteção contra enumeração).
     */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$LzRTdzA1b0tSeUV4Z2xmQQ$pGYBHjlp06lqWUiTRTe4/D8oBhv6YW2OrNZ89S3J4OE';

    /**
     * POST /api/auth/login — valida as credenciais e emite um token do Sanctum.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        $passwordOk = Hash::check($credentials['password'], $user?->password ?? self::DUMMY_HASH);

        if (! $user || ! $passwordOk) {
            // Mesma resposta para e-mail inexistente e senha errada.
            return response()->json(['message' => 'Credenciais inválidas'], 401);
        }

        $expirationMinutes = config('sanctum.expiration');
        $expiresAt = $expirationMinutes ? now()->addMinutes((int) $expirationMinutes) : null;

        $token = $user->createToken('api-token', ['*'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
        ]);
    }

    /**
     * POST /api/auth/logout — revoga somente o token usado nesta requisição.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logout realizado com sucesso']);
    }

    /**
     * GET /api/auth/me — devolve apenas os dados públicos da usuária autenticada.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }
}
