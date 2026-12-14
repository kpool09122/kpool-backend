<?php

declare(strict_types=1);

namespace Application\Passport;

use Application\Models\Identity\McpAuthCode;
use Application\Passport\Exceptions\AuthorizationConnectionNotLoadedException;
use Laravel\Passport\Bridge\AuthCode;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use Source\Identity\Domain\ValueObject\AuthorizationConnectionIdentifier;

class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(private readonly IssuanceContext $issuanceContext)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCode();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $connection = $this->issuanceContext->connection ?? throw new AuthorizationConnectionNotLoadedException();
        Passport::authCode()->forceFill([
            'id' => $authCodeEntity->getIdentifier(),
            'user_id' => $authCodeEntity->getUserIdentifier(),
            'client_id' => $authCodeEntity->getClient()->getIdentifier(),
            'scopes' => json_encode($authCodeEntity->getScopes(), JSON_THROW_ON_ERROR),
            'revoked' => false,
            'expires_at' => $authCodeEntity->getExpiryDateTime(),
            'authorization_connection_id' => (string) $connection->identifier(),
        ])->save();
    }

    public function revokeAuthCode(string $codeId): void
    {
        Passport::authCode()->newQuery()->whereKey($codeId)->update(['revoked' => true]);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        $code = McpAuthCode::query()->find($codeId);

        return $code === null || $code->revoked || $code->expires_at === null || $code->expires_at->isPast()
            || ! $this->issuanceContext->load(new AuthorizationConnectionIdentifier($code->authorization_connection_id));
    }
}
