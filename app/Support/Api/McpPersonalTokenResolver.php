<?php

namespace App\Support\Api;

use App\Actions\ResolveMcpToken;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;

class McpPersonalTokenResolver implements PersonalTokenResolver
{
    public function __construct(private readonly ResolveMcpToken $resolveToken) {}

    public function resolve(string $plainTextToken): ?Authenticatable
    {
        $token = $this->resolveToken->handle($plainTextToken);

        if ($token === null || ! $token->isActive()) {
            return null;
        }

        $user = $token->user;

        if (! $user instanceof User || $user->isSuspended()) {
            return null;
        }

        $token->forceFill(['last_used_at' => now()])->save();

        return $user;
    }
}
