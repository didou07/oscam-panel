<?php
// A small stand-in for the OSCam WebIf, used only by the tests. Accounts are kept in FAKE_OSCAM_FILE.
$file = getenv('FAKE_OSCAM_FILE');
$users = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
$in = $_POST + $_GET;
$save = function () use (&$users, $file): void {
    file_put_contents($file, json_encode($users));
};
$x = fn($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/oscamapi.json') {
    echo json_encode(['oscam' => ['version' => 'test', 'uptime' => '1', 'readonly' => '0', 'status' => ['client' => []]]]);
} elseif ($path === '/oscamapi.xml') {
    header('Content-Type: text/xml');
    $name = (string) ($in['user'] ?? '');
    $action = (string) ($in['action'] ?? '');
    if ($in['part'] === 'userconfig') {
        if ($action === 'Save') {
            $users[$name] = array_intersect_key($in, array_flip(['pwd', 'group', 'expdate', 'disabled', 'description']))
                + ($users[$name] ?? []);
            $save();
            echo '<oscam/>';
        } elseif (!isset($users[$name])) {
            echo '<oscam><error>user not exist</error></oscam>';
        } else {
            echo '<oscam><account>';
            foreach ($users[$name] as $k => $v) echo "<$k>{$x($v)}</$k>";
            echo '</account></oscam>';
        }
    } else {
        if ($action === 'delete') { unset($users[$name]); $save(); }
        if ($action === 'disable' || $action === 'enable') { $users[$name]['disabled'] = $action === 'disable' ? '1' : '0'; $save(); }
        echo '<oscam><users>';
        foreach ($users as $n => $u) {
            $state = ($u['disabled'] ?? '0') === '1' ? 'offline (disabled)' : 'offline';
            echo "<user name=\"{$x($n)}\" status=\"$state\" ip=\"\" protocol=\"\"><stats/></user>";
        }
        echo '</users></oscam>';
    }
} else {
    echo '<html></html>'; // no Anti-Share page
}
