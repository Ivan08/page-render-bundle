<?php

declare(strict_types=1);

namespace PageRender\Security;

use PageRender\Exception\LogicException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Generates CSRF tokens for POST actions in PHP, so templates never call csrf_token(), and validates them.
 *
 * Validation in a controller: #[IsCsrfTokenValid('page_render_action')] (needs symfony/security-bundle, whose listener
 * handles the attribute; without it the attribute is silently ignored), or, without SecurityBundle:
 *
 *     if (!$csrf->isTokenValid($request)) { throw $this->createAccessDeniedException(); }
 */
final readonly class CsrfTokenProvider
{
    /** The form field POST actions send the token in. */
    public const string FIELD = '_token';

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

    /**
     * Checks the token a POST action sent (the "_token" field) against $tokenId, the bundle default when null.
     */
    public function isTokenValid(Request $request, ?string $tokenId = null): bool
    {
        if (null === $this->tokenManager) {
            throw new LogicException('Validating CSRF tokens needs symfony/security-csrf with "framework.csrf_protection" enabled.');
        }
        $value = $request->getPayload()->all()[self::FIELD] ?? null;
        if (!\is_string($value) || '' === $value) {
            return false;
        }

        return $this->tokenManager->isTokenValid(new CsrfToken($tokenId ?? $this->defaultTokenId, $value));
    }
}
