<?php
declare(strict_types=1);

/** Business rules. Pages and the CLI change data only through this class. */
final class Panel
{
    public const PERMS = [
        'add' => 'Add / renew',
        'delete' => 'Delete clients',
        'edit' => 'Edit password',
        'rename' => 'Edit username',
        'toggle' => 'Enable / disable',
        'online' => 'Who is online',
    ];
    public const SETTINGS = [
        'ban_after' => ['Wrong attempts', 3, 100, 5],
        'ban_minutes' => ['Block minutes', 0, 525600, 60, '0 = permanent'],
        'purge_expired_days' => ['Delete expired (days)', 0, 3650, 0, '0 = off'],
        'purge_audit_days' => ['Keep log (days)', 0, 3650, 0, '0 = forever'],
    ];

    public Db $db;
    public Security $sec;
    public OscamApi $api;

    public function __construct(public array $cfg)
    {
        $this->sec = new Security($cfg['app_key']);
        $dataDir = getenv('PANEL_DATA_DIR') ?: dirname(__DIR__) . '/data';
        $this->db = new Db(rtrim($dataDir, '/') . '/panel.db');
        // values saved on the Settings page override config.php
        $saved = fn(string $k) => $this->db->value('SELECT value FROM settings WHERE key=?', ['cfg_' . $k]);
        foreach (['url', 'username', 'password'] as $k) {
            if (($v = $saved($k)) !== false) {
                $this->cfg['oscam'][$k] = $k === 'password' ? $this->sec->decrypt($v, 'oscam') : $v;
            }
        }
        $this->cfg['timezone'] = $saved('timezone') ?: $this->cfg['timezone'];
        $this->cfg['default_group'] = $saved('default_group') ?: $this->cfg['default_group'];
        date_default_timezone_set($this->cfg['timezone']);
        $this->cfg['currency'] = $saved('currency') ?: 'DZD';
        currency($this->cfg['currency']);
        $this->api = new OscamApi($this->cfg['oscam']['url'], $this->cfg['oscam']['username'], $this->cfg['oscam']['password']);
    }

    public function audit(string $actor, string $action, string $target = '', string $detail = '', string $ip = ''): void
    {
        // UTC, so the retention trigger in the database compares like with like
        $this->db->run('INSERT INTO audit(created_at,actor,action,target,detail,ip) VALUES(?,?,?,?,?,?)',
            [gmdate('Y-m-d H:i:s'), $actor, $action, substr($target, 0, 100), substr($detail, 0, 300), $ip]);
    }

    public function setting(string $key): int
    {
        $value = $this->db->value('SELECT value FROM settings WHERE key=?', [$key]);
        return $value === false ? self::SETTINGS[$key][3] : (int) $value;
    }

    public function saveSettings(array $input): void
    {
        $clean = [];
        foreach (self::SETTINGS as $key => [$label, $min, $max, $default]) {
            $clean[$key] = V::int((string) ($input[$key] ?? $default), $min, $max, $label);
        }
        if ($clean['purge_audit_days'] > 0 && $clean['purge_audit_days'] < 30) {
            throw new UserError('Audit rows are kept at least 30 days');
        }
        if (isset($input['url'])) {
            $url = trim((string) $input['url']);
            if (!preg_match('~^https?://[^\s]+$~i', $url)) {
                throw new UserError('OSCam URL must start with http:// or https://');
            }
            if (!in_array($input['timezone'] ?? '', DateTimeZone::listIdentifiers(), true)) {
                throw new UserError('Unknown time zone');
            }
            $currency = (string) ($input['currency'] ?? 'DZD');
            if (!isset((require __DIR__ . '/currencies.php')[$currency])) {
                throw new UserError('Unknown currency');
            }
            $clean += ['cfg_url' => $url, 'cfg_username' => trim((string) $input['username']), 'cfg_timezone' => $input['timezone'], 'cfg_currency' => $currency,
                'cfg_default_group' => (string) V::int((string) ($input['default_group'] ?? '1'), 1, 64, 'Default group')];
            if (($input['password'] ?? '') !== '') {
                $clean['cfg_password'] = $this->sec->encrypt((string) $input['password'], 'oscam');
            }
        }
        foreach ($clean as $key => $value) {
            $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', [$key, $value]);
        }
    }

    public static function can(array $user, string $perm): bool
    {
        // sellers access their own clients only; client() enforces it
        return $perm === 'password' || $perm === 'card' || $user['role'] === 'admin' || in_array($perm, explode(',', $user['perms']), true);
    }

    // ---- staff accounts --------------------------------------------------------------------

    public function createUser(string $username, string $password, string $role): int
    {
        $username = V::panelUser($username);
        V::staffPassword($password, $username);
        if ($this->db->value('SELECT 1 FROM users WHERE username=?', [$username])) {
            throw new UserError(t('This username is already taken'));
        }
        $this->db->run('INSERT INTO users(username,pw_hash,role,created_at) VALUES(?,?,?,?)',
            [$username, Security::hash($password), $role, date('Y-m-d H:i:s')]);
        return $this->db->id();
    }

    public function rename(int $userId, string $username): string
    {
        $username = V::panelUser($username);
        if ($this->db->value('SELECT 1 FROM users WHERE username=? AND id<>?', [$username, $userId])) {
            throw new UserError(t('This username is already taken'));
        }
        $this->db->run('UPDATE users SET username=? WHERE id=?', [$username, $userId]);
        return $username;
    }

    public function setPassword(int $userId, string $password): void
    {
        $user = $this->db->one('SELECT * FROM users WHERE id=?', [$userId]) ?? throw new UserError(t('Account not found'));
        V::staffPassword($password, $user['username']);
        // session_rev signs out every open session of this account
        $this->db->run('UPDATE users SET pw_hash=?, session_rev=session_rev+1 WHERE id=?',
            [Security::hash($password), $userId]);
    }

    public function updateReseller(int $id, array $in): void
    {
        $perms = array_intersect(array_keys(self::PERMS), (array) ($in['perms'] ?? []));
        $this->db->run("UPDATE users SET active=?, perms=?, max_clients=?, groups=?, allowed_ips=?
            WHERE id=? AND role='reseller'", [
            empty($in['active']) ? 0 : 1,
            implode(',', $perms),
            V::int((string) ($in['max_clients'] ?? ''), 0, 1000000, 'Client limit'),
            implode(',', V::groups(self::groupList($in['groups'] ?? ''))),
            V::ipList((string) ($in['allowed_ips'] ?? '')),
            $id,
        ]);
        if (isset($in['trial_limit'])) {
            $this->db->run("UPDATE users SET trial_limit=? WHERE id=? AND role='reseller'", [V::int((string) $in['trial_limit'], 0, 100, 'Trials per day'), $id]);
        }
        if (!empty($in['months_sent'])) {
            $all = (new Billing($this))->months();
            $own = array_values(array_intersect($all, array_map('intval', (array) ($in['months'] ?? []))));
            if (!$own) {
                throw new UserError(t('Choose at least one subscription duration'));
            }
            $this->db->run("UPDATE users SET months=? WHERE id=? AND role='reseller'", [$own === $all ? '' : implode(',', $own), $id]);
        }
    }

    public function trialsLeft(array $user): int
    {
        $used = (int) $this->db->value('SELECT COUNT(*) FROM trials WHERE user_id=? AND day=?', [$user['id'], date('Y-m-d')]);
        return max(0, (int) $user['trial_limit'] - $used);
    }

    // ---- clients ---------------------------------------------------------------------------

    /** A reseller only ever sees their own clients. */
    public function client(array $actor, int $id): array
    {
        $row = $this->db->one("SELECT * FROM clients WHERE id=? AND sync_op<>'delete'", [$id]);
        if (!$row || ($actor['role'] !== 'admin' && (int) $row['reseller_id'] !== (int) $actor['id'])) {
            throw new UserError(t('Client not found'));
        }
        return $row;
    }

    public function password(array $client): string
    {
        return $this->sec->decrypt($client['pw_enc'], 'client:' . $client['username']);
    }

    /** Checkboxes send a list, the CLI sends text. */
    private static function groupList(mixed $value): string
    {
        return is_array($value) ? implode(',', array_filter($value, 'is_string')) : (string) $value;
    }

    private function groupsFor(array $actor, string $raw): string
    {
        $wanted = V::groups($raw);
        if ($actor['role'] !== 'admin') {
            $allowed = V::groups($actor['groups']) ?: V::groups($this->cfg['default_group']);
            $wanted = $wanted ?: $allowed;
            if (array_diff($wanted, $allowed)) {
                throw new UserError(t('You may only use groups: ') . implode(', ', $allowed));
            }
        }
        return implode(',', $wanted ?: V::groups($this->cfg['default_group']));
    }

    /** A price shown on a form that has since changed is never charged. */
    private static function samePrices(Billing $bill, array $in): void
    {
        if (isset($in['prices']) && $in['prices'] !== $bill->stamp()) {
            throw new UserError(t('Prices have changed. Check the new amount, then confirm again.'));
        }
    }

    /** @return int the amount taken from the seller's balance */
    public function addClient(array $actor, array $in, string $ip = ''): int
    {
        return $this->db->tx(function () use ($actor, $in, $ip): int {
            $charged = 0;
            $name = V::clientUser((string) ($in['username'] ?? ''));
            $password = V::clientPassword((string) ($in['password'] ?? ''));
            if ($actor['role'] !== 'admin') {
                $count = (int) $this->db->value("SELECT COUNT(*) FROM clients WHERE reseller_id=? AND sync_op<>'delete'", [$actor['id']]);
                if ($actor['max_clients'] > 0 && $count >= $actor['max_clients']) {
                    throw new UserError(t('Your client limit is reached'));
                }
            }
            if (in_array($name, $this->cfg['ignored_users'], true) || $this->db->value('SELECT 1 FROM clients WHERE username=?', [$name])) {
                throw new UserError(t('This client username is already in use'));
            }
            // never pick packages for a seller: they would pay for what they did not see
            if ($actor['role'] !== 'admin' && self::groupList($in['groups'] ?? '') === '') {
                throw new UserError(t('Choose a package'));
            }
            $groups = $this->groupsFor($actor, self::groupList($in['groups'] ?? ''));
            if ($actor['role'] === 'admin') {
                $expiry = V::expiry((string) ($in['expire_date'] ?? ''));
            } elseif (($in['months'] ?? '') === '0') {
                if ($this->trialsLeft($actor) < 1) {
                    throw new UserError(t('No trials left today'));
                }
                $this->db->run('INSERT INTO trials(user_id,day) VALUES(?,?)', [$actor['id'], date('Y-m-d')]);
                $expiry = date('Y-m-d', strtotime('+1 day'));
            } else {
                $bill = new Billing($this);
                $months = (int) ($in['months'] ?? 0);
                if (!in_array($months, $bill->monthsFor($actor), true)) {
                    throw new UserError(t('Choose a subscription'));
                }
                self::samePrices($bill, $in);
                $charged = $bill->cost($groups, $months);
                $bill->move((int) $actor['id'], -$charged, "New $name: $months month(s), groups $groups", $actor['username']);
                $expiry = Billing::addMonths(date('Y-m-d'), $months);
            }
            $wilaya = V::int((string) ($in['wilaya'] ?? '0'), 0, count(WILAYAS), 'Wilaya');
            $this->db->run('INSERT INTO clients(username,pw_enc,reseller_id,expire_date,groups,wilaya,created_at) VALUES(?,?,?,?,?,?,?)', [
                $name, $this->sec->encrypt($password, "client:$name"), $actor['id'],
                $expiry,
                $groups,
                $wilaya,
                date('Y-m-d H:i:s'),
            ]);
            $this->audit($actor['username'], 'client_add', $name, '', $ip);
            return $charged;
        });
    }

    public function editClient(array $actor, int $id, array $in, string $ip = ''): void
    {
        $this->db->tx(function () use ($actor, $id, $in, $ip): void {
            $c = $this->client($actor, $id);
            $enc = $c['pw_enc'];
            if (($in['password'] ?? '') !== '') {
                $enc = $this->sec->encrypt(V::clientPassword((string) $in['password']), 'client:' . $c['username']);
            }
            // an unchanged date is kept as it is, so an expired client can still be edited
            $date = trim((string) ($in['expire_date'] ?? ''));
            $date = $date === $c['expire_date'] ? $date : V::expiry($date);
            // expiry and packages are paid for: resellers change them only by renewing
            $admin = $actor['role'] === 'admin';
            $date = $admin ? $date : $c['expire_date'];
            $groups = $admin ? $this->groupsFor($actor, self::groupList($in['groups'] ?? '')) : $c['groups'];
            $wilaya = V::int((string) ($in['wilaya'] ?? $c['wilaya']), 0, count(WILAYAS), 'Wilaya');
            $this->db->run("UPDATE clients SET pw_enc=?, expire_date=?, groups=?, wilaya=?, rev=rev+1, sync_op='upsert',
                sync_kick=MAX(sync_kick, ?), sync_attempts=0, sync_next=0 WHERE id=?",
                [$enc, $date, $groups, $wilaya,
                    (int) ($enc !== $c['pw_enc']), $id]);
            $name = trim((string) ($in['username'] ?? $c['username']));
            if ($name !== $c['username']) {
                $this->rename_client($actor, $c, $name, $ip);
            }
            $this->audit($actor['username'], 'client_edit', $c['username'], '', $ip);
        });
    }

    /** OSCam has no rename: the new name is added and a hidden row removes the old one. */
    private function rename_client(array $actor, array $c, string $name, string $ip): void
    {
        if (!self::can($actor, 'rename')) {
            throw new UserError(t('You may not change usernames'));
        }
        $name = V::clientUser($name);
        if (in_array($name, $this->cfg['ignored_users'], true) || $this->db->value('SELECT 1 FROM clients WHERE username=? AND id<>?', [$name, $c['id']])) {
            throw new UserError(t('This client username is already in use'));
        }
        $row = $this->db->one('SELECT pw_enc FROM clients WHERE id=?', [$c['id']]);
        $password = $this->password(['username' => $c['username'], 'pw_enc' => $row['pw_enc']]);
        $this->db->run('UPDATE clients SET username=?, pw_enc=? WHERE id=?', [$name, $this->sec->encrypt($password, "client:$name"), $c['id']]);
        $this->db->run("INSERT INTO clients(username,pw_enc,reseller_id,expire_date,groups,created_at,sync_op) VALUES(?,?,?,?,?,?,'delete')",
            [$c['username'], $row['pw_enc'], $c['reseller_id'], $c['expire_date'], $c['groups'], $c['created_at']]);
        $this->audit($actor['username'], 'client_rename', $name, "was {$c['username']}", $ip);
    }

    /** @return int the amount taken from the seller's balance */
    public function renewClient(array $actor, int $id, int $months, string $ip = '', ?string $expect = null, array $in = []): int
    {
        return $this->db->tx(function () use ($actor, $id, $months, $ip, $expect, $in): int {
            $charged = 0;
            $c = $this->client($actor, $id);
            // a repeated or stale form must not charge twice
            if ($expect !== null && $expect !== $c['expire_date']) {
                throw new UserError(t('Already renewed. Check the new date.'));
            }
            if ($c['expire_date'] === '') {
                throw new UserError(t('This client has no expiry date'));
            }
            $bill = new Billing($this);
            $current = V::groups($c['groups']);
            $picked = self::groupList($in['groups'] ?? '');
            $groups = $c['groups'];
            if ($actor['role'] !== 'admin') {
                $this->groupsFor($actor, $c['groups']); // a client with a package this seller may not sell stays untouched
                $groups = $this->groupsFor($actor, $picked === '' ? $c['groups'] : $picked);
                $new = V::groups($groups);
                $days = Billing::daysLeft($c['expire_date']);
                if ($months === 0) { // upgrade only: the date stays, only the difference is paid
                    $rate = $bill->upgradeMonths($actor, $new);
                    if ($rate === null || !$days || !array_diff($new, $current)) {
                        throw new UserError(t('Choose a subscription'));
                    }
                    self::samePrices($bill, $in);
                    $charged = $bill->upgradeFee($current, $new, $rate, $days);
                } else {
                    if (!in_array($months, $bill->monthsFor($actor), true)) {
                        throw new UserError(t('Choose a subscription'));
                    }
                    self::samePrices($bill, $in);
                    $charged = $bill->cost($groups, $months) + $bill->upgradeFee($current, $new, $months, $days);
                }
            } elseif (!in_array($months, $bill->months(), true)) {
                throw new UserError(t('Choose a duration'));
            }
            if ($actor['role'] === 'admin' && $picked !== '') {
                $groups = $this->groupsFor($actor, $picked);
            }
            $changed = V::groups($groups) !== $current;
            $date = $months ? Billing::addMonths(max(date('Y-m-d'), $c['expire_date']), $months) : $c['expire_date'];
            if ($actor['role'] !== 'admin') {
                $note = "Renew {$c['username']}: $months month(s)" . ($changed ? ", groups $groups" : '');
                $bill->move((int) $actor['id'], -$charged, $note, $actor['username']);
            }
            $this->db->run("UPDATE clients SET groups=?, expire_date=?, rev=rev+1, sync_op='upsert', sync_attempts=0, sync_next=0 WHERE id=?", [$groups, $date, $id]);
            $this->audit($actor['username'], 'client_renew', $c['username'], "$months month(s)", $ip);
            return $charged;
        });
    }

    public function toggleClient(array $actor, int $id, string $ip = ''): void
    {
        $c = $this->client($actor, $id);
        $this->db->run("UPDATE clients SET disabled=1-disabled, rev=rev+1, sync_op='upsert', sync_attempts=0, sync_next=0 WHERE id=?", [$id]);
        $this->audit($actor['username'], $c['disabled'] ? 'client_enable' : 'client_disable', $c['username'], '', $ip);
    }

    public function deleteClient(array $actor, int $id, string $ip = ''): void
    {
        $c = $this->client($actor, $id);
        $this->markDeleted($id);
        $this->audit($actor['username'], 'client_delete', $c['username'], '', $ip);
    }

    private function markDeleted(int $id): void
    {
        $this->db->run("UPDATE clients SET rev=rev+1, sync_op='delete', sync_attempts=0, sync_next=0 WHERE id=?", [$id]);
    }

    // ---- OSCam -----------------------------------------------------------------------------

    /** Push pending changes. The row stays queued until OSCam confirms it. */
    public function sync(bool $force = false): array
    {
        $result = ['done' => 0, 'failed' => 0];
        $lock = fopen($this->db->path . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return $result;
        }
        try {
            $rows = $this->db->all("SELECT * FROM clients WHERE sync_op<>'' AND (? OR sync_next<=?) ORDER BY sync_attempts, id LIMIT 50",
                [(int) $force, time()]);
            foreach ($rows as $c) {
                try {
                    if ($c['sync_op'] === 'delete') {
                        $this->api->deleteUser($c['username']);
                        $this->db->run('DELETE FROM clients WHERE id=? AND rev=?', [$c['id'], $c['rev']]);
                    } else {
                        $this->api->saveUser($c['username'], $this->password($c), $c['expire_date'], (bool) $c['disabled'], $c['groups'], $c['description']);
                        if ($c['disabled']) {
                            $this->api->setDisabled($c['username'], true);
                        } elseif ($c['sync_kick']) {
                            $this->api->kick($c['username']);
                        }
                        $this->db->run("UPDATE clients SET sync_op='', sync_kick=0, sync_error='' WHERE id=? AND rev=?", [$c['id'], $c['rev']]);
                    }
                    $result['done']++;
                } catch (Throwable $e) {
                    $n = $c['sync_attempts'] + 1;
                    $this->db->run('UPDATE clients SET sync_attempts=?, sync_next=?, sync_error=? WHERE id=? AND rev=?',
                        [$n, time() + min(30 * 2 ** min($n, 8), 3600), substr($e->getMessage(), 0, 200), $c['id'], $c['rev']]);
                    $result['failed']++;
                    if ($e instanceof ApiDown) {
                        break;
                    }
                }
            }
        } finally {
            flock($lock, LOCK_UN);
        }
        return $result;
    }

    /** Cache OSCam answers briefly to avoid repeated WebIf polling. */
    private function cached(string $key, callable $fetch): array
    {
        $at = (int) ($this->db->value('SELECT value FROM settings WHERE key=?', [$key . '_at']) ?: 0);
        if ($at >= time() - 4) {
            $data = json_decode((string) $this->db->value('SELECT value FROM settings WHERE key=?', [$key]), true);
            if (is_array($data)) {
                return $data;
            }
        }
        $data = $fetch();
        $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', [$key, json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE)]);
        $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', [$key . '_at', (string) time()]);
        return $data;
    }

    public function liveSnapshot(): array
    {
        return $this->cached('live_cache', $this->api->live(...));
    }

    /** Scheduled work: automatic rules, then the sync queue. */
    public function cron(): array
    {
        $purged = 0;
        $days = $this->setting('purge_expired_days');
        if ($days > 0) {
            $rows = $this->db->all("SELECT id, username FROM clients WHERE sync_op<>'delete' AND expire_date<>'' AND expire_date<?",
                [date('Y-m-d', strtotime("-$days days"))]);
            foreach ($rows as $c) {
                $this->markDeleted((int) $c['id']);
                $this->audit('system', 'client_auto_delete', $c['username']);
                $purged++;
            }
        }
        $keep = $this->setting('purge_audit_days');
        if ($keep >= 30) {
            $this->db->run('DELETE FROM audit WHERE created_at<?', [gmdate('Y-m-d H:i:s', strtotime("-$keep days"))]);
        }
        return ['purged' => $purged] + $this->sync();
    }
}
