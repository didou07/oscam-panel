<?php
declare(strict_types=1);

/** Renewing a client and adding packages. */
trait PanelRenewals
{
    /** @return array{int[],int[]} groups the seller can still sell, and the rest */
    public function splitGroups(Billing $bill, array $seller, array $groups): array
    {
        $allowed = V::groups($seller['groups']);
        $months = $bill->monthsFor($seller);
        $kept = array_values(array_filter($groups,
            fn(int $g) => in_array($g, $allowed, true) && $bill->sellable($g, $months, $allowed)));
        return [$kept, array_values(array_diff($groups, $kept))];
    }

    /** Refuses a change the account may not make. Packages no longer sold may always go. */
    private function mayChange(array $actor, array $old, array $new, array $dropped = []): void
    {
        if (array_diff($new, $old) && !self::can($actor, 'addpack')) {
            throw new UserError(t('You may not add packages'));
        }
        if (array_diff($old, $new, $dropped) && !self::can($actor, 'removepack')) {
            throw new UserError(t('You may not remove packages'));
        }
    }

    private static function samePrices(Billing $bill, array $in): void
    {
        if (isset($in['prices']) && $in['prices'] !== $bill->stamp()) {
            throw new UserError(t('Prices have changed. Check the new amount, then confirm again.'));
        }
    }

    /** @return int the amount taken from the seller's balance */

    public function renewClient(array $actor, int $id, int $months, string $ip = '', ?string $expect = null, array $in = []): int
    {
        return $this->db->tx(function () use ($actor, $id, $months, $ip, $expect, $in): int {
            $charged = 0;
            $c = $this->client($actor, $id);
            // no double charge
            if ($expect !== null && $expect !== $c['expire_date']) {
                throw new UserError(t('Already renewed. Check the new date.'));
            }
            if ($c['expire_date'] === '') {
                throw new UserError(t('This client has no expiry date'));
            }
            $bill = new Billing($this, $actor);
            $current = V::groups($c['groups']);
            $picked = self::groupList($in['groups'] ?? '');
            $groups = $c['groups'];
            if ($months > 0 && !self::can($actor, 'renew')) {
                throw new UserError(t('You may not renew clients'));
            }
            if ($months > 0 && ($opens = $this->renewOpens($actor, $c)) !== null) {
                throw new UserError(sprintf(t('Renewal opens on %s.'), bidi($opens)));
            }
            if ($actor['role'] !== 'admin') {
                [$kept, $dropped] = $this->splitGroups($bill, $actor, $current);
                $wanted = $picked === '' ? $kept : V::groups($picked);
                if ($months === 0) {
                    $wanted = array_values(array_diff($wanted, $dropped));
                }
                if (!$wanted) {
                    throw new UserError(t('Choose a package'));
                }
                $groups = $this->groupsFor($actor, implode(',', $wanted));
                $new = V::groups($groups);
                $days = Billing::daysLeft($c['expire_date']);
                $lost = array_diff($current, $new, $months === 0 ? $dropped : []);
                $this->mayChange($actor, $current, $new, $dropped);
                if ($lost && $days && (int) $c['trial'] !== 1 && $this->rulesOf((int) $actor['id'])['remove'] !== 'anytime') {
                    throw new UserError(sprintf(t('%s still has paid days. It can be removed after %s.'),
                        implode(', ', array_map($bill->name(...), $lost)), $c['expire_date']));
                }
                if ($months === 0) {
                    $rate = $bill->upgradeMonths($actor, $new);
                    if ($rate === null || !$days || !array_diff($new, $kept)) {
                        throw new UserError(t('Choose a subscription'));
                    }
                    self::samePrices($bill, $in);
                    $charged = $bill->upgradeFee($kept, $new, $rate, Billing::feeDays($c));
                    $groups = implode(',', V::groups(implode(',', array_merge($new, $dropped))));
                } else {
                    if (!in_array($months, $bill->monthsFor($actor), true)) {
                        throw new UserError(t('Choose a subscription'));
                    }
                    self::samePrices($bill, $in);
                    $charged = $bill->cost($groups, $months) + $bill->upgradeFee($kept, $new, $months, Billing::feeDays($c));
                }
            } elseif (!in_array($months, $bill->months(), true)) {
                throw new UserError(t('Choose a duration'));
            }
            if ($actor['role'] === 'admin' && $picked !== '') {
                $groups = $this->groupsFor($actor, $picked);
                $this->mayChange($actor, $current, V::groups($groups));
            }
            $changed = V::groups($groups) !== $current;
            $date = $months ? Billing::addMonths(max(date('Y-m-d'), $c['expire_date']), $months) : $c['expire_date'];
            // adding to a trial moves no money, like starting one
            $free = $months === 0 && (int) $c['trial'] === 1;
            if ($actor['role'] !== 'admin' && !$free) {
                $note = "Renew {$c['username']}: $months month(s)" . ($changed ? ", groups $groups" : '');
                $bill->move((int) $actor['id'], -$charged, $note, $actor['username']);
                $bill->earn((int) $actor['id'], $charged);
            }
            $this->db->run("UPDATE clients SET groups=?, expire_date=?, rev=rev+1, sync_op='upsert', sync_attempts=0, sync_next=0 WHERE id=?", [$groups, $date, $id]);
            if ($months > 0) {
                $this->endTrial($id);
            }
            $this->audit($actor['username'], 'client_renew', $c['username'], "$months month(s)", $ip);
            return $charged;
        });
    }
}
