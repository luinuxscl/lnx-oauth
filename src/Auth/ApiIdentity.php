<?php

namespace Luinuxscl\LnxOAuth\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use JsonSerializable;

/**
 * Uniform API identity resolved by the `lnx.api` middleware for both OAuth clients and personal tokens.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ApiIdentity implements Arrayable, JsonSerializable
{
    /**
     * @param  'client'|'user'  $type
     * @param  list<string>  $scopes
     */
    public function __construct(
        public string $type,
        public string|int $id,
        public string $name,
        public array $scopes,
        public ?Authenticatable $user = null,
    ) {}

    public static function fromRequest(Request $request): ?self
    {
        $identity = $request->attributes->get(self::class);

        return $identity instanceof self ? $identity : null;
    }

    public function isClient(): bool
    {
        return $this->type === 'client';
    }

    /**
     * @return array{type: 'client'|'user', id: string|int, name: string, scopes: list<string>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'name' => $this->name,
            'scopes' => $this->scopes,
        ];
    }

    /**
     * @return array{type: 'client'|'user', id: string|int, name: string, scopes: list<string>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
