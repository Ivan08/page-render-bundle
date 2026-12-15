<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Security;

use PageRender\Exception\LogicException;
use PageRender\Security\CsrfTokenProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

final class CsrfTokenProviderTest extends TestCase
{
    public function testValidatesTheTokenAPostActionSends(): void
    {
        $manager = new CsrfTokenManager(storage: new class implements TokenStorageInterface {
            /** @var array<string, string> */
            private array $tokens = [];

            public function getToken(string $tokenId): string
            {
                return $this->tokens[$tokenId] ?? throw new TokenNotFoundException();
            }

            public function setToken(string $tokenId, #[\SensitiveParameter] string $token): void
            {
                $this->tokens[$tokenId] = $token;
            }

            public function hasToken(string $tokenId): bool
            {
                return isset($this->tokens[$tokenId]);
            }

            public function removeToken(string $tokenId): ?string
            {
                $token = $this->tokens[$tokenId] ?? null;
                unset($this->tokens[$tokenId]);

                return $token;
            }
        });
        $provider = new CsrfTokenProvider($manager);
        $token = $provider->getToken();

        self::assertTrue($provider->isTokenValid(new Request(request: [CsrfTokenProvider::FIELD => $token])));
        self::assertFalse($provider->isTokenValid(new Request(request: [CsrfTokenProvider::FIELD => $token]), 'other'));
        self::assertFalse($provider->isTokenValid(new Request(request: [CsrfTokenProvider::FIELD => 'forged'])));
        self::assertFalse($provider->isTokenValid(new Request(request: [CsrfTokenProvider::FIELD => ['array']])));
        self::assertFalse($provider->isTokenValid(new Request()));
    }

    public function testValidationWithoutCsrfFailsWithAHint(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('symfony/security-csrf');
        new CsrfTokenProvider()->isTokenValid(new Request());
    }
}
