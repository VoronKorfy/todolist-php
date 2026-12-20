<?php
declare(strict_types=1);

function escapeIcsText(string $value): string
{
    return str_replace(
        ["\\", "\r\n", "\r", "\n", ',', ';'],
        ["\\\\", '\n', '\n', '\n', '\,', '\;'],
        $value
    );
}

function foldIcsLine(string $line): string
{
    $characters = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
    if ($characters === false) return $line;
    $lines = [];
    $current = '';
    foreach ($characters as $character) {
        if (strlen($current) + strlen($character) > 73) {
            $lines[] = $current;
            $current = ' ';
        }
        $current .= $character;
    }
    $lines[] = $current;
    return implode("\r\n", $lines);
}
