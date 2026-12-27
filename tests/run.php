<?php
declare(strict_types=1);
// Run all tests:  php tests/run.php        Only some:  php tests/run.php billing

error_reporting(E_ALL);
set_error_handler(function (int $no, string $text, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new ErrorException($text, 0, $no, $file, $line);
});

require dirname(__DIR__) . '/src/bootstrap.php';
require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/src/web.php';
foreach (glob(__DIR__ . '/{unit,web}/*.php', GLOB_BRACE) as $file) {
    require $file;
}

$only = $argv[1] ?? '';
$passed = $failed = 0;
foreach ($TESTS as [$name, $body]) {
    if ($only !== '' && !str_contains($name, $only)) {
        continue;
    }
    try {
        $body();
        $passed++;
    } catch (Throwable $e) {
        $failed++;
        $where = $e instanceof Fail ? '' : ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        echo "FAIL $name\n     {$e->getMessage()}$where\n";
    }
}
echo "$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
