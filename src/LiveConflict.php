<?php
declare(strict_types=1);

/**
 * Two streams of a creator would overlap and nothing says yet what to do
 * (see LivePlanner): carries what the creator needs to choose, as
 * LivePlanner::conflictInfo() shapes it.
 */
final class LiveConflict extends RuntimeException
{
    /** @param array<string,mixed> $info */
    public function __construct(public array $info)
    {
        parent::__construct('streams overlap');
    }
}
