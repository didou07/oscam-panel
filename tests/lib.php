<?php
declare(strict_types=1);

/* A very small test kit: no Composer and no extra packages. */

final class Fail extends Exception
{
}

$TESTS = [];

function test(string $name, callable $body): void
{
    global $TESTS;
    $TESTS[] = [$name, $body];
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new Fail(trim("$what expected " . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function ok(mixed $condition, string $what = 'condition is false'): void
{
    if (!$condition) {
        throw new Fail($what);
    }
}

/** The body must be refused with a message that contains $part. */
function refused(string $part, callable $body): void
{
    try {
        $body();
    } catch (UserError $e) {
        ok(str_contains($e->getMessage(), $part), "refused with '{$e->getMessage()}', not '$part'");
        return;
    }
    throw new Fail("was not refused ($part)");
}

/** A fresh data folder and config, removed when the run ends. */
function scratch(string $oscam = 'http://127.0.0.1:1'): string
{
    static $all = [];
    if (!$all) {
        register_shutdown_function(function () use (&$all): void {
            foreach ($all as $dir) {
                exec('rm -rf ' . escapeshellarg($dir));
            }
        });
    }
    $dir = sys_get_temp_dir() . '/panel-test-' . bin2hex(random_bytes(6));
    mkdir("$dir/ops/requests", 0700, true);
    $all[] = $dir;
    $config = ['app_key' => base64_encode(str_repeat('k', 32)),
        'oscam' => ['url' => $oscam, 'username' => 'u', 'password' => 'p'],
        'security' => ['secure_cookies' => false]];
    file_put_contents("$dir/config.php", '<?php return ' . var_export($config, true) . ';');
    putenv("PANEL_CONFIG=$dir/config.php");
    putenv("PANEL_DATA_DIR=$dir");
    putenv("PANEL_OPS_DIR=$dir/ops");
    return $dir;
}

/** Starts `php -S` and waits until it answers. It is stopped when the run ends. */
function serve(array $args, array $env): string
{
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($sock, false);
    fclose($sock);
    $proc = proc_open([PHP_BINARY, '-S', $address, ...$args],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', $env['SERVER_LOG'] ?? '/dev/null', 'a']], $pipes, null, $env + getenv());
    register_shutdown_function(function () use ($proc): void {
        proc_terminate($proc);
        proc_close($proc);
    });
    [$host, $port] = explode(':', $address);
    for ($i = 0; $i < 200; $i++) {
        if ($c = @fsockopen($host, (int) $port)) {
            fclose($c);
            return "http://$address";
        }
        usleep(20000);
    }
    throw new RuntimeException('test server did not start');
}
