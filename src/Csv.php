<?php
declare(strict_types=1);

function safeCsvCell(string $value): string
{
    return preg_match('/^[\x00-\x20]*[=+\-@]/u', $value) === 1
        ? "'" . $value
        : $value;
}
