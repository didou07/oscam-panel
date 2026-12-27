<?php
declare(strict_types=1);

/** The panel served for real, plus one signed-in (or not) visitor at a time. */
final class Browser
{
    private CurlHandle $curl;
    public string $body = '';
    public int $status = 0;
    public string $location = '';

    public function __construct(public string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '',
            CURLOPT_COOKIE => 'lang=en', CURLOPT_HEADERFUNCTION => function ($c, string $line): int {
                if (stripos($line, 'Location:') === 0) {
                    $this->location = trim(substr($line, 9));
                }
                return strlen($line);
            }]);
    }

    public function get(string $path): string
    {
        return $this->send($path, null);
    }

    /** Posts a form with the CSRF token of the last page, then follows the redirect. */
    public function post(string $path, array $fields = [], bool $follow = true): string
    {
        $this->send($path, $fields + ['csrf' => $this->token()]);
        return $follow && $this->status === 303 ? $this->get($this->location) : $this->body;
    }

    private function token(): string
    {
        preg_match('/name="csrf" value="([0-9a-f]+)"/', $this->body, $m);
        return $m[1] ?? '';
    }

    private function send(string $path, ?array $post): string
    {
        $this->location = '';
        curl_setopt($this->curl, CURLOPT_URL, $this->base . $path);
        $post === null ? curl_setopt($this->curl, CURLOPT_HTTPGET, true)
            : curl_setopt($this->curl, CURLOPT_POSTFIELDS, http_build_query($post));
        $this->body = (string) curl_exec($this->curl);
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        ok(!preg_match('~<b>(Warning|Notice|Deprecated|Fatal error)</b>|internal error~', $this->body), "PHP message on $path: " . substr(strip_tags($this->body), 0, 300));
        return $this->body;
    }

    public function sees(string $text): void
    {
        ok(str_contains($this->body, $text), "page does not show '$text' (status {$this->status} {$this->location})");
    }

    public function signIn(string $name, string $password): self
    {
        $this->get('/login');
        $this->post('/login', ['username' => $name, 'password' => $password]);
        return $this;
    }
}

/** @return array{string,Panel,string} site address, direct access to its database, fake OSCam file */
function site(): array
{
    $dir = scratch();
    $fake = "$dir/oscam.json";
    $oscam = serve([__DIR__ . '/../fake_oscam.php'], ['FAKE_OSCAM_FILE' => $fake]);
    $config = require "$dir/config.php";
    $config['oscam']['url'] = $oscam;
    file_put_contents("$dir/config.php", '<?php return ' . var_export($config, true) . ';');
    $root = dirname(__DIR__, 2);
    $base = serve(['-d', 'display_errors=1', '-d', 'error_reporting=-1', '-t', "$root/public", "$root/public/index.php"], []);
    $p = panel_boot();
    $p->createUser('boss', 'Boss-Passw0rd', 'admin');
    return [$base, $p, $fake];
}

function oscam_users(string $file): array
{
    return is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
}
