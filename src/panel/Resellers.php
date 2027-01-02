<?php
declare(strict_types=1);

/** Seller permissions, limits, trials and offers. */
trait PanelResellers
{
    public function updateReseller(int $id, array $in): void
    {
        $perms = self::permList((array) ($in['perms'] ?? []));
        if (!empty($in['rules_sent'])) {
            $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ["seller_rules_$id", json_encode([
                'diff' => in_array($in['diff'] ?? '', ['days', 'full', 'none'], true) ? $in['diff'] : 'days',
                'remove' => ($in['remove'] ?? '') === 'anytime' ? 'anytime' : 'expired',
                'renew_days' => V::int((string) ($in['renew_days'] ?? '') ?: '0', 0, 3650, 'Renewal opens (days before expiry)'),
            ])]);
        }
        if (!empty($in['offers_sent'])) {
            $ids = array_column((new Billing($this))->bundles(), 'id');
            $shown = array_intersect($ids, (array) ($in['offers'] ?? []));
            $only = !empty($in['offers_only']);
            if ($only && !$shown) {
                throw new UserError(t('Add a bundle before selling bundles only'));
            }
            $this->db->run('REPLACE INTO settings(key,value) VALUES(?,?)',
                ["seller_offers_$id", json_encode(['hidden' => array_values(array_diff($ids, $shown)), 'only' => $only])]);
        }
        $this->db->run("UPDATE users SET active=?, perms=?, max_clients=?, groups=?, allowed_ips=?
            WHERE id=? AND role='reseller'", [
            empty($in['active']) ? 0 : 1,
            implode(',', $perms),
            V::int((string) ($in['max_clients'] ?? ''), 0, 1000000, 'Client limit'),
            implode(',', V::groups(self::groupList($in['groups'] ?? ''))),
            V::ipList((string) ($in['allowed_ips'] ?? '')),
            $id,
        ]);
        if (!empty($in['trial_sent'])) {
            $this->db->run("UPDATE users SET trial_limit=?, trial_hours=? WHERE id=? AND role='reseller'", [
                V::int((string) ($in['trial_limit'] ?? '0'), 0, 1000, 'Daily trials'),
                self::trialHours((string) ($in['trial_from'] ?? ''), (string) ($in['trial_to'] ?? '')),
                $id,
            ]);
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

    /** Unticked ones are stored as "-name", so "off" differs from "never saved". */
    public static function permList(array $ticked): array
    {
        return array_map(fn(string $k) => in_array($k, $ticked, true) ? $k : "-$k", array_keys(self::PERMS));
    }

    /** @return array{diff:string,remove:string,renew_days:int} how a seller renews and changes packages */
    public function rulesOf(int $id): array
    {
        $v = $this->db->value('SELECT value FROM settings WHERE key=?', ["seller_rules_$id"]);
        $saved = $v === false ? [] : (array) json_decode((string) $v, true);
        return $saved + ['diff' => 'days', 'remove' => 'expired', 'renew_days' => 0];
    }

    /** The date from which this account may renew the client, or null if it may now. */
    public function renewOpens(array $actor, array $client): ?string
    {
        $days = $actor['role'] === 'admin' ? 0 : (int) $this->rulesOf((int) $actor['id'])['renew_days'];
        if (!$days || (int) $client['trial'] === 1 || $client['expire_date'] === '' || Billing::daysLeft($client['expire_date']) <= $days) {
            return null;
        }
        return (new DateTimeImmutable($client['expire_date']))->modify("-$days days")->format('Y-m-d');
    }

    /** OSCam allowedtimeframe value; empty means all day. */
    private static function trialHours(string $from, string $to): string
    {
        if ($from === '' && $to === '') {
            return '';
        }
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/D';
        if (!preg_match($time, $from) || !preg_match($time, $to) || $from === $to) {
            throw new UserError(t('Enter two different trial hours, or leave both empty'));
        }
        return "$from-$to";
    }

    public function trialsLeft(array $user): int
    {
        $used = (int) $this->db->value('SELECT COUNT(*) FROM trials WHERE user_id=? AND day=?', [$user['id'], date('Y-m-d')]);
        return max(0, (int) $user['trial_limit'] - $used);
    }
}
