<?php
declare(strict_types=1);

/** Seller permissions, limits, trials and offers. */
trait PanelResellers
{
    public function updateReseller(int $id, array $in): void
    {
        $perms = array_intersect(array_keys(self::PERMS), (array) ($in['perms'] ?? []));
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
                empty($in['trial_daily']) ? 0 : 1,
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
