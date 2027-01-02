<?php
declare(strict_types=1);

/** Client accounts: add, edit, rename, enable, delete. */
trait PanelClients
{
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
            $allowed = V::groups($actor['groups']);
            $wanted = $wanted ?: $allowed;
            if (array_diff($wanted, $allowed)) {
                throw new UserError(t('You may only use groups: ') . implode(', ', $allowed));
            }
        }
        if (!$wanted) {
            throw new UserError(t('Choose a package'));
        }
        return implode(',', $wanted);
    }

    /** @return int the amount taken from the seller's balance */

    public function addClient(array $actor, array $in, string $ip = ''): int
    {
        return $this->db->tx(function () use ($actor, $in, $ip): int {
            $charged = $trial = 0;
            $hours = '';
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
            if ($actor['role'] !== 'admin' && self::groupList($in['groups'] ?? '') === '') {
                throw new UserError(t('Choose a package'));
            }
            $groups = $this->groupsFor($actor, self::groupList($in['groups'] ?? ''));
            if ($actor['role'] === 'admin') {
                $expiry = V::expiry((string) ($in['expire_date'] ?? ''));
                // the admin's trials are not counted; a date changed by hand is a normal account
                $trial = (int) (($in['term'] ?? '') === 'trial' && $expiry === date('Y-m-d', strtotime('+1 day')));
            } elseif (($in['months'] ?? '') === '0') {
                if ($this->trialsLeft($actor) < 1) {
                    throw new UserError(t('No trials left today'));
                }
                $this->db->run('INSERT INTO trials(user_id,day) VALUES(?,?)', [$actor['id'], date('Y-m-d')]);
                $expiry = date('Y-m-d', strtotime('+1 day'));
                $trial = 1;
                $hours = (string) $actor['trial_hours'];
            } else {
                $bill = new Billing($this, $actor);
                $months = (int) ($in['months'] ?? 0);
                if (!in_array($months, $bill->monthsFor($actor), true)) {
                    throw new UserError(t('Choose a subscription'));
                }
                self::samePrices($bill, $in);
                $charged = $bill->cost($groups, $months);
                $bill->move((int) $actor['id'], -$charged, "New $name: $months month(s), groups $groups", $actor['username']);
                $bill->earn((int) $actor['id'], $charged);
                $expiry = Billing::addMonths(date('Y-m-d'), $months);
            }
            if ($trial && $this->setting('trial_prefix') === 1 && !str_starts_with($name, self::TRIAL_PREFIX)) {
                $name = V::clientUser(self::TRIAL_PREFIX . $name);
                if ($this->db->value('SELECT 1 FROM clients WHERE username=?', [$name])) {
                    throw new UserError(t('This client username is already in use'));
                }
            } elseif (!$trial && str_starts_with($name, self::TRIAL_PREFIX) && $this->prefixReserved()) {
                throw new UserError(t('Names starting with test- are for trials only'));
            }
            $wilaya = $this->showsWilaya($actor) ? V::int((string) ($in['wilaya'] ?? '0'), 0, count(WILAYAS), 'Wilaya') : 0;
            $this->db->run('INSERT INTO clients(username,pw_enc,reseller_id,expire_date,groups,wilaya,created_at,trial,trial_hours) VALUES(?,?,?,?,?,?,?,?,?)', [
                $name, $this->sec->encrypt($password, "client:$name"), $actor['id'],
                $expiry,
                $groups,
                $wilaya,
                date('Y-m-d H:i:s'),
                $trial,
                $hours,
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
            $date = trim((string) ($in['expire_date'] ?? ''));
            $date = $date === $c['expire_date'] ? $date : V::expiry($date);
            $admin = $actor['role'] === 'admin';
            $date = $admin ? $date : $c['expire_date'];
            $groups = $admin ? $this->groupsFor($actor, self::groupList($in['groups'] ?? '')) : $c['groups'];
            if ($admin) {
                if ($date !== $c['expire_date'] && !self::can($actor, 'renew')) {
                    throw new UserError(t('You may not renew clients'));
                }
                $this->mayChange($actor, V::groups($c['groups']), V::groups($groups));
            }
            // switched off or not permitted: keep the stored value
            $wilaya = $this->showsWilaya($actor) ? V::int((string) ($in['wilaya'] ?? $c['wilaya']), 0, count(WILAYAS), 'Wilaya') : (int) $c['wilaya'];
            $this->db->run("UPDATE clients SET pw_enc=?, expire_date=?, groups=?, wilaya=?, rev=rev+1, sync_op='upsert',
                sync_kick=MAX(sync_kick, ?), sync_attempts=0, sync_next=0 WHERE id=?",
                [$enc, $date, $groups, $wilaya,
                    (int) ($enc !== $c['pw_enc']), $id]);
            $name = trim((string) ($in['username'] ?? $c['username']));
            if ($name !== $c['username']) {
                $this->rename_client($actor, $c, $name, $ip);
            }
            if ($date !== $c['expire_date']) {
                $this->endTrial($id);
            }
            $this->audit($actor['username'], 'client_edit', $c['username'], '', $ip);
        });
    }

    private function rename_client(array $actor, array $c, string $name, string $ip): void
    {
        if (!self::can($actor, 'rename')) {
            throw new UserError(t('You may not change usernames'));
        }
        $name = V::clientUser($name);
        if ($this->prefixReserved() && str_starts_with($name, self::TRIAL_PREFIX) !== str_starts_with($c['username'], self::TRIAL_PREFIX)) {
            throw new UserError(t('Names starting with test- are for trials only'));
        }
        if (in_array($name, $this->cfg['ignored_users'], true) || $this->db->value('SELECT 1 FROM clients WHERE username=? AND id<>?', [$name, $c['id']])) {
            throw new UserError(t('This client username is already in use'));
        }
        $row = $this->db->one('SELECT pw_enc FROM clients WHERE id=?', [$c['id']]);
        $password = $this->password(['username' => $c['username'], 'pw_enc' => $row['pw_enc']]);
        $this->db->run('UPDATE clients SET username=?, pw_enc=? WHERE id=?', [$name, $this->sec->encrypt($password, "client:$name"), $c['id']]);
        $this->db->run("INSERT INTO clients(username,pw_enc,reseller_id,expire_date,groups,created_at,trial,sync_op) VALUES(?,?,?,?,?,?,?,'delete')",
            [$c['username'], $row['pw_enc'], $c['reseller_id'], $c['expire_date'], $c['groups'], $c['created_at'], $c['trial']]);
        $this->audit($actor['username'], 'client_rename', $name, "was {$c['username']}", $ip);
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

    private function endTrial(int $id): void
    {
        $c = $this->db->one('SELECT * FROM clients WHERE id=? AND trial=1', [$id]);
        if (!$c) {
            return;
        }
        $this->db->run('UPDATE clients SET trial=2 WHERE id=?', [$id]);
        if (!str_starts_with($c['username'], self::TRIAL_PREFIX) || !$this->prefixReserved()) {
            return;
        }
        // a paid account must not match the exempt pattern: drop the prefix
        $base = substr($c['username'], strlen(self::TRIAL_PREFIX));
        $base = strlen($base) < 3 ? "u-$base" : $base;
        $name = $base;
        for ($i = 2; in_array($name, $this->cfg['ignored_users'], true) || $this->db->value('SELECT 1 FROM clients WHERE username=?', [$name]); $i++) {
            $name = substr($base, 0, 28) . "-$i";
        }
        $password = $this->password($c);
        $this->db->run('UPDATE clients SET username=?, pw_enc=? WHERE id=?', [$name, $this->sec->encrypt($password, "client:$name"), $id]);
        $this->db->run("INSERT INTO clients(username,pw_enc,reseller_id,expire_date,groups,created_at,trial,sync_op) VALUES(?,?,?,?,?,?,1,'delete')",
            [$c['username'], $c['pw_enc'], $c['reseller_id'], $c['expire_date'], $c['groups'], $c['created_at']]);
        $this->audit('system', 'client_rename', $name, "was {$c['username']}");
        $this->renamedTo = $name;
    }

    private function markDeleted(int $id): void
    {
        $this->db->run("UPDATE clients SET rev=rev+1, sync_op='delete', sync_attempts=0, sync_next=0 WHERE id=?", [$id]);
    }
}
