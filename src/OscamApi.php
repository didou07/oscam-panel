<?php
declare(strict_types=1);

/** OSCam could not be reached: retry later. */
final class ApiDown extends RuntimeException
{
}

/** OSCam answered and refused. */
final class ApiRejected extends RuntimeException
{
}

class OscamApi
{
    private const CONTRACT = [
        'json:status:', 'xml:userconfig:', 'xml:userconfig:Save',
        'xml:userstats:', 'xml:userstats:enable', 'xml:userstats:disable', 'xml:userstats:delete',
    ];
    private ?array $info = null;

    public function __construct(private string $url, private string $user, private string $password)
    {
    }

    private function request(string $format, array $params, bool $post = false): string
    {
        if (!in_array("$format:{$params['part']}:" . ($params['action'] ?? ''), self::CONTRACT, true)) {
            throw new ApiRejected('call is not allowed');
        }
        $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return $this->http($post ? "oscamapi.$format" : "oscamapi.$format?$body", $post ? $body : null);
    }

    private function http(string $path, ?string $body = null): string
    {
        $url = rtrim($this->url, '/') . "/$path";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
            CURLOPT_USERPWD => $this->user . ':' . $this->password,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
        ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
        $text = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($text === false) {
            throw new ApiDown('OSCam is unreachable');
        }
        if ($code !== 200) {
            throw new ApiDown($code === 401 ? 'OSCam rejected the panel credentials' : sprintf(t('OSCam answered HTTP %s'), $code));
        }
        if (strlen($text) > 5_000_000) {
            throw new ApiDown('OSCam response is too large');
        }
        return $text;
    }

    private function xml(array $params, bool $post = false): SimpleXMLElement
    {
        $text = $this->request('xml', $params, $post);
        $doc = str_contains($text, '<!DOCTYPE') ? false : @simplexml_load_string($text, 'SimpleXMLElement', LIBXML_NONET);
        if ($doc === false) {
            throw new ApiDown('OSCam returned malformed XML');
        }
        return $doc;
    }

    private function json(array $params): array
    {
        $data = json_decode($this->request('json', $params), true, 64, JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_array($data)) {
            throw new ApiDown('OSCam returned malformed JSON');
        }
        return $data['oscam'] ?? [];
    }

    private static function failOnError(SimpleXMLElement $doc): void
    {
        $error = $doc->xpath('//error');
        if ($error) {
            throw new ApiRejected(trim((string) $error[0]));
        }
    }

    public function info(): array
    {
        $o = $this->json(['part' => 'status']);
        $t = $o['totals'] ?? [];
        return ['version' => (string) ($o['version'] ?? ''), 'uptime' => (string) ($o['uptime'] ?? ''),
            'readonly' => (string) ($o['readonly'] ?? ''),
            'totals' => array_intersect_key($t, array_flip(['total_users', 'total_online', 'total_active', 'total_disabled',
                'total_expired', 'total_readers', 'total_active_readers', 'total_connected_readers', 'total_cwok', 'total_cwnok']))];
    }

    private function checkWritable(): void
    {
        $this->info ??= $this->info();
        if ($this->info['readonly'] === '1') {
            throw new ApiRejected('OSCam WebIf is read-only (httpreadonly=1)');
        }
    }

    public function getUser(string $name): ?array
    {
        $doc = $this->xml(['part' => 'userconfig', 'user' => $name]);
        $error = $doc->xpath('//error');
        if ($error) {
            if (trim((string) $error[0]) === 'user not exist') {
                return null;
            }
            throw new ApiRejected(trim((string) $error[0]));
        }
        $account = $doc->xpath('//account');
        if (!$account) {
            throw new ApiDown('unexpected userconfig response');
        }
        $out = [];
        foreach ($account[0]->children() as $tag => $node) {
            $out[$tag] = (string) $node;
        }
        return $out;
    }

    public function saveUser(string $name, string $password, string $expiry, bool $disabled, string $groups, string $description = '', array $options = []): void
    {
        V::clientUser($name);
        V::clientPassword($password);
        V::description($description);
        $this->checkWritable();
        $doc = $this->xml(['part' => 'userconfig', 'action' => 'Save', 'user' => $name, 'pwd' => $password,
            'group' => $groups, 'description' => $description, 'expdate' => $expiry, 'disabled' => $disabled ? '1' : '0'] + $options, true);
        self::failOnError($doc);
        $live = $this->getUser($name) ?? [];
        if (($live['pwd'] ?? null) !== $password || ($live['disabled'] ?? '') !== ($disabled ? '1' : '0')
            || ($live['expdate'] ?? '') !== $expiry || V::groups($live['group'] ?? '') !== V::groups($groups)) {
            throw new ApiRejected('OSCam did not apply the account as sent');
        }
    }

    /**
     * Adds or removes a user in the Anti-Share exempt list. There is no API for it,
     * so the WebIf settings form is read and sent back with only that list changed.
     * Does nothing when this OSCam build has no Anti-Share.
     */
    public function setShareExempt(string $name, bool $exempt): void
    {
        $page = 'part=antishare&tab=settings';
        $html = $this->http("config.html?$page");
        if (!str_contains($html, 'name="as_enabled"')) {
            return;
        }
        [$fields, $users] = self::shareForm($html);
        if (in_array($name, $users, true) === $exempt) {
            return;
        }
        $this->checkWritable();
        $users = $exempt ? [...$users, $name] : array_values(array_diff($users, [$name]));
        // OSCam reads at most 300 form fields and would silently drop the rest
        if (count($users) > 250) {
            throw new ApiRejected('Anti-Share exempt list is full');
        }
        $body = "$page&action=execute&" . http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
        foreach ($users as $user) {
            $body .= '&xn=' . rawurlencode($user);
        }
        [, $saved] = self::shareForm($this->http('config.html', $body));
        if (in_array($name, $saved, true) !== $exempt) {
            throw new ApiRejected('OSCam did not update the Anti-Share exempt list');
        }
    }

    /** @return array{array<string,string>, string[]} settings fields and exempt users */
    private static function shareForm(string $html): array
    {
        $doc = new DOMDocument();
        @$doc->loadHTML($html, LIBXML_NONET);
        $fields = $users = [];
        foreach ((new DOMXPath($doc))->query('//input[@name] | //select[@name]') as $node) {
            $name = $node->getAttribute('name');
            if ($name === 'xn') {
                $users[] = $node->getAttribute('value');
            } elseif ($name === 'as_enabled') {
                if ($node->getAttribute('type') === 'checkbox') {
                    $fields[$name] = $node->hasAttribute('checked') ? '1' : '0';
                }
            } elseif ($node->nodeName === 'select') {
                foreach ($node->getElementsByTagName('option') as $option) {
                    if ($option->hasAttribute('selected')) {
                        $fields[$name] = $option->getAttribute('value');
                    }
                }
            } elseif (str_starts_with($name, 'as_') && $node->getAttribute('type') !== 'submit') {
                $fields[$name] = $node->getAttribute('value');
            }
        }
        // saving an incomplete form would reset settings to their defaults
        $needed = ['as_enabled', 'as_penalty', 'as_maxstreams', 'as_bantime', 'as_confirm', 'as_grace',
            'as_margin', 'as_tg_token', 'as_tg_chat', 'as_tg_interval'];
        if (array_diff($needed, array_keys($fields))) {
            throw new ApiRejected('unexpected Anti-Share page');
        }
        return [$fields, $users];
    }

    public function setDisabled(string $name, bool $disabled): void
    {
        $this->checkWritable();
        self::failOnError($this->xml(['part' => 'userstats', 'action' => $disabled ? 'disable' : 'enable', 'user' => $name]));
        if (($this->listUsers()[$name] ?? null) !== $disabled) {
            throw new ApiRejected('OSCam did not ' . ($disabled ? 'disable' : 'enable') . ' the account');
        }
    }

    public function deleteUser(string $name): void
    {
        if ($this->getUser($name) === null) {
            return;
        }
        $this->checkWritable();
        self::failOnError($this->xml(['part' => 'userstats', 'action' => 'delete', 'user' => $name]));
        if ($this->getUser($name) !== null) {
            throw new ApiRejected('OSCam did not delete the account');
        }
    }

    /** @return array<string,bool> name => disabled */

    public function listUsers(): array
    {
        $out = [];
        foreach ($this->xml(['part' => 'userstats'])->xpath('//user[@name]') as $node) {
            $out[(string) $node['name']] = str_contains((string) $node['status'], '(disabled)');
        }
        return $out;
    }

    /** @return array{online: array<string,array>, stats: array<string,array>} */
    public function live(): array
    {
        $online = $stats = [];
        foreach ($this->xml(['part' => 'userstats'])->xpath('//user[@name]') as $node) {
            $name = (string) $node['name'];
            $state = strtok((string) $node['status'], ' ');
            $stats[$name] = ['ok' => (int) $node->stats->cwok, 'nok' => (int) $node->stats->cwnok,
                'timeout' => (int) $node->stats->cwtimeout, 'ms' => (int) $node->stats->cwlastresptime,
                'cache' => (int) $node->stats->cwcache];
            if ($state === 'online' || $state === 'connected') {
                $online[$name] = ['active' => $state === 'online', 'ip' => (string) $node['ip'],
                    'protocol' => (string) $node['protocol'], 'channel' => '', 'seconds' => 0];
            }
        }
        foreach ($this->json(['part' => 'status'])['status']['client'] ?? [] as $row) {
            $name = rawurldecode((string) ($row['name_enc'] ?? ''));
            if (($row['type'] ?? '') !== 'c' || !isset($online[$name])) {
                continue;
            }
            $channel = (string) ($row['request']['chname'] ?? '');
            $online[$name]['channel'] = $channel === 'unknown' ? '' : $channel;
            $online[$name]['seconds'] = (int) ($row['times']['online'] ?? 0);
        }
        return ['online' => $online, 'stats' => $stats];
    }

    public function kick(string $name): void
    {
        $this->setDisabled($name, true);
        $this->setDisabled($name, false);
    }
}
