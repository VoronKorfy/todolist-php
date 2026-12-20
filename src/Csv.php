<?php
declare(strict_types=1);

function safeCsvCell(string $value): string
{
    return preg_match('/^[\x00-\x20]*[=+\-@]/u', $value) === 1
        ? "'" . $value
        : $value;
}

/**
 * @param resource $output
 * @param array<int, mixed> $values
 */
function writeCsvRow($output, array $values): void
{
    $safeValues = array_map(
        static fn(mixed $value): string => safeCsvCell((string) $value),
        $values
    );

    if (fputcsv($output, $safeValues, ';', '"', '\\') === false) {
        throw new RuntimeException('Unable to write CSV export row.');
    }
}
