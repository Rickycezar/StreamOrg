<?php
declare(strict_types=1);

/**
 * Ends a LivePlanner trial run: the changes are rolled back and the state
 * they led to travels out with it.
 */
final class LivePreview extends RuntimeException
{
    /** @param array<string,mixed> $state */
    public function __construct(public array $state)
    {
        parent::__construct('preview');
    }
}
