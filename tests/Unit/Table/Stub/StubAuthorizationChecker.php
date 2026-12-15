<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table\Stub;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Authorization checker with fixed answers per attribute; records the calls.
 */
final class StubAuthorizationChecker implements AuthorizationCheckerInterface
{
    /** @var list<array{mixed, mixed}> */
    public array $calls = [];

    /**
     * @param array<string, bool> $grants
     */
    public function __construct(private readonly array $grants)
    {
    }

    public function isGranted(mixed $attribute, mixed $subject = null, mixed $accessDecision = null): bool
    {
        $this->calls[] = [$attribute, $subject];

        return \is_string($attribute) && ($this->grants[$attribute] ?? false);
    }
}
