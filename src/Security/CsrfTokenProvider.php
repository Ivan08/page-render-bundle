<?php

declare(strict_types=1);

namespace PageRender\Security;

use PageRender\Exception\LogicException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Generates CSRF tokens for POST actions in PHP, so templates never call csrf_token().
 */
final readonly class CsrfTokenProvider
{
    public function __construct(
        private ?CsrfTokenManagerInterface $tokenManager = null,
        private string $defaultTokenId = 'page_render_action',
    ) {
    }

    public function getDefaultTokenId(): string
    {
        return $this->defaultTokenId;
    }

    public function getToken(?string $tokenId = null): string
    {
        if (null === $this->tokenManager) {
            throw new LogicException('POST actions need CSRF tokens: install symfony/security-csrf and enable "framework.csrf_protection", or disable the token with Action::csrfTokenId(false).');
        }

        return $this->tokenManager->getToken($tokenId ?? $this->defaultTokenId)->getValue();
    }
}
