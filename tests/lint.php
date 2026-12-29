<?php
/**
 * T'TO code check (no dependencies):  php tests/lint.php
 * Reads every PHP file with "php -l" and every script with "node --check". Only syntax is checked:
 * nothing is run and style isn't judged. The files are those in Git, and new ones Git doesn't ignore.
 * Prints each mistake and a count. The exit code is 1 when there is a mistake or something is missing.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));

/** @param list<string> $command @return array{0:int, 1:string} the exit code (-1 when it can't start) and what it said */
function said(array $command): array
{
    $p = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if ($p === false) {
        return [-1, ''];
    }
    $out = (string) stream_get_contents($pipes[1]);
    return [proc_close($p), $out];
}

function stop(string $why): never
{
    echo "Code check failed: $why\n";
    exit(1);
}

[$code, $list] = said(['git', 'ls-files', '-z', '--cached', '--others', '--exclude-standard']);
$code === 0 || stop('Git gave no list of files.');
$files = array_filter(array_unique(explode("\0", $list)), 'is_file'); // a file deleted since the last commit is still listed
$php = array_values(preg_grep('/\.php$/i', $files) ?: []);
$scripts = array_values(preg_grep('/\.[cm]?js$/i', $files) ?: []);
$php !== [] && $scripts !== [] || stop('no PHP files or no scripts were found.');
said(['node', '--version'])[0] === 0 || stop('Node is needed to check the scripts.');

$wrong = [];
foreach (array_chunk($php, 50) as $some) {
    // One start of PHP for many files; a file is right only when PHP says so by name.
    $right = array_flip(preg_split('/\R/', said([PHP_BINARY, '-n', '-l', ...$some])[1]) ?: []);
    foreach ($some as $f) {
        if (!isset($right["No syntax errors detected in $f"])) {
            $wrong[$f] = said([PHP_BINARY, '-n', '-d', 'display_errors=1', '-d', 'log_errors=0', '-l', $f])[1];
        }
    }
}
foreach ($scripts as $f) {
    [$code, $out] = said(['node', '--check', $f]);
    if ($code !== 0) {
        $wrong[$f] = $out;
    }
}
foreach ($wrong as $f => $out) {
    preg_match('/^.*error:? .*$/mi', $out, $m); // the line that names the mistake
    preg_match('/\.[cm]?js:(\d+)\R/', $out, $line);
    echo "  WRONG   $f" . (isset($line[1]) ? " on line $line[1]" : '') . "\n          " . trim($m[0] ?? (trim($out) ?: 'no answer')) . "\n";
}
echo count($php) . ' PHP files and ' . count($scripts) . ' scripts checked, ' . count($wrong) . " with a mistake\n";
exit($wrong ? 1 : 0);
