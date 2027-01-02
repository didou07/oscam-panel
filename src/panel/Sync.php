<?php
declare(strict_types=1);

/** Sending changes to OSCam, live data and the cron job. */
trait PanelSync
{
    /**
     * Account options for OSCam: a trial skips anti-cascading and keeps its hours;
     * an ended trial goes back to the global defaults. Paid accounts are left alone.
     */
    private static function trialLimits(array $client): array
    {
        if (!$client['trial']) {
            return [];
        }
        $on = (int) $client['trial'] === 1;
        $off = $on ? '0' : '';
        return ['numusers' => $off, 'acosc_max_active_sids' => $off, 'acosc_zap_limit' => $off,
            'acosc_max_ecms_per_minute' => $off, 'allowedtimeframe' => $on ? $client['trial_hours'] : ''];
    }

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
                        if ($c['trial']) {
                            $this->api->setShareExempt($c['username'], false);
                        }
                        $this->db->run('DELETE FROM clients WHERE id=? AND rev=?', [$c['id'], $c['rev']]);
                    } else {
                        $this->api->saveUser($c['username'], $this->password($c), $c['expire_date'], (bool) $c['disabled'], $c['groups'], $c['description'], self::trialLimits($c));
                        if ($c['trial']) {
                            $on = (int) $c['trial'] === 1;
                            $pattern = $on && $this->setting('trial_prefix') === 1 && str_starts_with($c['username'], self::TRIAL_PREFIX);
                            $this->api->setShareExempt($pattern ? self::TRIAL_PREFIX . '*' : $c['username'], $on);
                            if ($pattern) {
                                $this->db->run("REPLACE INTO settings(key,value) VALUES('trial_pattern','1')");
                            }
                        }
                        if ($c['disabled']) {
                            $this->api->setDisabled($c['username'], true);
                        } elseif ($c['sync_kick']) {
                            $this->api->kick($c['username']);
                        }
                        $this->db->run("UPDATE clients SET sync_op='', sync_kick=0, sync_error='', trial=CASE trial WHEN 2 THEN 0 ELSE trial END WHERE id=? AND rev=?", [$c['id'], $c['rev']]);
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

    /** Option switched off: remove test-* once the last prefixed trial has ended. */
    private function dropPattern(): void
    {
        if ($this->setting('trial_prefix') === 1 || !$this->prefixReserved()
            || $this->db->value("SELECT 1 FROM clients WHERE trial=1 AND sync_op<>'delete' AND username LIKE 'test-%'")) {
            return;
        }
        try {
            $this->api->setShareExempt(self::TRIAL_PREFIX . '*', false);
            $this->db->run("DELETE FROM settings WHERE key='trial_pattern'");
        } catch (Throwable) {
            // OSCam is not reachable: the next run tries again
        }
    }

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
        // an ended trial leaves the panel, OSCam and the Anti-Share exempt list
        foreach ($this->db->all("SELECT id, username FROM clients WHERE trial=1 AND sync_op<>'delete' AND expire_date<?", [date('Y-m-d')]) as $c) {
            $this->markDeleted((int) $c['id']);
            $this->audit('system', 'client_auto_delete', $c['username']);
            $purged++;
        }
        $this->dropPattern();
        $keep = $this->setting('purge_audit_days');
        if ($keep >= 30) {
            $this->db->run('DELETE FROM audit WHERE created_at<?', [gmdate('Y-m-d H:i:s', strtotime("-$keep days"))]);
        }
        return ['purged' => $purged] + $this->sync();
    }
}
