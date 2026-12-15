<?php

declare(strict_types=1);

namespace PageRender\Security;

use PageRender\Exception\LogicException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Optional authorization: used by Action::grantedIf(), Column::grantedIf(), tabs, ...
 */
final readonly class AccessChecker
{
    public function __construct(private ?AuthorizationCheckerInterface $authorizationChecker = null)
    {
    }

    public function isGranted(?string $attribute, mixed $subject = null): bool
    {
        if (null === $attribute) {
            return true;
        }
        if (null === $this->authorizationChecker) {
            throw new LogicException(\sprintf('Cannot check access "%s": install and configure symfony/security-bundle (no "security.authorization_checker" service).', $attribute));
        }

        return $this->authorizationChecker->isGranted($attribute, $subject);
    }
}
