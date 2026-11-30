<?php
declare(strict_types=1);

/** Minimalni alat za testove (bez PHPUnit-a/Composera). */

$GLOBALS['__passed'] = 0;
$GLOBALS['__failed'] = [];

function section(string $name): void
{
    echo "\n\033[1m{$name}\033[0m\n";
}

function check(string $name, bool $ok, string $info = ''): void
{
    if ($ok) {
        $GLOBALS['__passed']++;
        echo "  \033[32m✔\033[0m {$name}\n";
    } else {
        $GLOBALS['__failed'][] = $name;
        echo "  \033[31m✘ {$name}\033[0m" . ($info !== '' ? " — {$info}" : '') . "\n";
    }
}

function summary(): never
{
    $failed = count($GLOBALS['__failed']);
    echo "\n" . ($failed ? "\033[31m" : "\033[32m") . "Prošlo: {$GLOBALS['__passed']}, palo: {$failed}\033[0m\n";
    exit($failed ? 1 : 0);
}
