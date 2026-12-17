<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Security;

use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Grants a fixed list of attributes; an attribute "ATTR:<id>" is granted only for subjects with that public id.
 */
final readonly class TestAuthorizationChecker implements AuthorizationCheckerInterface
{
    /**
     * @param list<string> $granted
     */
    public function __construct(private array $granted = [])
    {
    }

    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        if (!\is_string($attribute)) {
            return false;
        }
        if (\is_object($subject) && property_exists($subject, 'id') && (\is_int($subject->id) || \is_string($subject->id)) && \in_array($attribute.':'.$subject->id, $this->granted, true)) {
            return true;
        }

        return \in_array($attribute, $this->granted, true);
    }
}
