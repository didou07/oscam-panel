<?php
declare(strict_types=1);

final class Billing
{
    public function __construct(private Panel $p, private ?array $seller = null)
    {
        if (($seller['role'] ?? '') !== 'reseller') {
            $this->seller = null;
        }
    }

    /** @return array{hidden:string[],only:bool} */

    public function offersOf(int $id): array
    {
        $saved = json_decode($this->setting("seller_offers_$id", ''), true);
        return ['hidden' => (array) ($saved['hidden'] ?? []),
            'only' => (bool) ($saved['only'] ?? $this->setting('bill_only_bundles', '0') === '1')];
    }

    private function setting(string $key, string $default): string
    {
        $v = $this->p->db->value('SELECT value FROM settings WHERE key=?', [$key]);
        return $v === false ? $default : (string) $v;
    }

    public const DURATIONS = [1, 3, 6, 12];

    /** @return int[] durations offered, in months */

    public function months(): array
    {
        return array_values(array_intersect(self::DURATIONS, array_map('intval', explode(',', $this->setting('bill_months', '1,3,6,12')))));
    }

    /** @return int[] durations this account may sell */

    public function monthsFor(array $user): array
    {
        $own = (string) ($user['months'] ?? '');
        return $user['role'] === 'admin' || $own === '' ? $this->months()
            : array_values(array_intersect($this->months(), array_map('intval', explode(',', $own))));
    }

    public function groupCount(): int
    {
        return (int) $this->setting('bill_groups', '8');
    }

    public function names(): array
    {
        return array_column($this->p->db->all('SELECT grp,name FROM packages'), 'name', 'grp');
    }

    public function name(int $group): string
    {
        return bidi(($this->names()[$group] ?? '') ?: t('Group') . " $group");
    }

    /** @return array<int,array<int,int>> price by group and months */

    public function prices(): array
    {
        $out = [];
        foreach ($this->p->db->all('SELECT * FROM prices') as $r) {
            $out[$r['grp']][$r['months']] = (int) $r['price'];
        }
        return $out;
    }

    public function savePrices(array $in): void
    {
        $months = [];
        foreach ((array) ($in['months'] ?? []) as $m) {
            $months[] = V::int((string) $m, 1, 60, 'Duration');
        }
        $months = array_unique(array_intersect($months, self::DURATIONS));
        sort($months);
        if (!$months) {
            throw new UserError(t('Enter at least one duration'));
        }
        $bundles = [];
        foreach ((array) ($in['bundle'] ?? []) as $row) {
            $members = array_values(array_unique(array_map('intval', (array) ($row['groups'] ?? []))));
            $price = [];
            foreach ((array) ($row['price'] ?? []) as $m => $value) {
                if (trim((string) $value) !== '') {
                    $price[(int) $m] = V::int((string) $value, 0, 100000000, 'Price');
                }
            }
            $name = mb_substr(trim((string) ($row['name'] ?? '')), 0, 30);
            if (!$members && !$price && $name === '') {
                continue;
            }
            if (count($members) < 2 || !$price) {
                throw new UserError(t('A bundle needs two packages or more and a price') . ($name === '' ? '' : " ($name)"));
            }
            $id = preg_match('/^[a-f0-9]{8}$/D', (string) ($row['id'] ?? '')) ? $row['id'] : bin2hex(random_bytes(4));
            $bundles[] = ['id' => $id, 'name' => $name ?: t('Bundle'), 'groups' => $members, 'price' => $price];
        }
        usort($bundles, fn(array $a, array $b) => count($b['groups']) <=> count($a['groups']));
        $count = $this->groupCount();
        foreach (array_keys((array) ($in['name'] ?? [])) as $g) {
            $filled = trim((string) $in['name'][$g]) !== '' || array_filter((array) ($in['price'][$g] ?? []), fn($v) => trim((string) $v) !== '');
            if ($filled) {
                $count = max($count, min(64, (int) $g));
            }
        }
        $this->p->db->tx(function () use ($in, $months, $count, $bundles): void {
            $db = $this->p->db;
            foreach ((array) ($in['name'] ?? []) as $g => $name) {
                $name = mb_substr(trim((string) $name), 0, 30);
                $name === '' ? $db->run('DELETE FROM packages WHERE grp=?', [(int) $g])
                    : $db->run('REPLACE INTO packages(grp,name) VALUES(?,?)', [(int) $g, $name]);
            }
            foreach ((array) ($in['price'] ?? []) as $g => $row) {
                foreach ((array) $row as $m => $price) {
                    $db->run('DELETE FROM prices WHERE grp=? AND months=?', [(int) $g, (int) $m]);
                    if (trim((string) $price) !== '') {
                        $db->run('INSERT INTO prices(grp,months,price) VALUES(?,?,?)',
                            [(int) $g, (int) $m, V::int((string) $price, 0, 100000000, 'Price')]);
                    }
                }
            }
            $gone = fn(int $g) => $g > $count;
            $kept = array_values(array_filter($bundles, fn(array $b) => !array_filter($b['groups'], $gone)));
            $db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_bundles', json_encode($kept)]);
            if (!$kept) {
                $db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_only_bundles', '0']);
            }
            $db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_months', implode(',', $months)]);
            $db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_groups', (string) $count]);
            $db->run('DELETE FROM prices WHERE grp>?', [$count]);
            $db->run('DELETE FROM packages WHERE grp>?', [$count]);
        });
    }


    public function deleteBundle(int $index): void
    {
        $this->p->db->tx(function () use ($index): void {
            $bundles = $this->bundles();
            unset($bundles[$index]);
            $this->storeBundles(array_values($bundles));
        });
    }

    public function deletePackage(int $group): void
    {
        $this->p->db->tx(function () use ($group): void {
            $db = $this->p->db;
            $db->run('DELETE FROM prices WHERE grp=?', [$group]);
            $db->run('DELETE FROM packages WHERE grp=?', [$group]);
            $count = $this->groupCount();
            if ($group === $count && $count > 1) {
                $db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_groups', (string) ($count - 1)]);
            }
            $this->storeBundles(array_values(array_filter($this->bundles(), fn(array $b) => !in_array($group, $b['groups'], true))));
        });
    }

    private function storeBundles(array $bundles): void
    {
        $this->p->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_bundles', json_encode($bundles)]);
        if (!$bundles) {
            $this->p->db->run('REPLACE INTO settings(key,value) VALUES(?,?)', ['bill_only_bundles', '0']);
        }
    }

    public function bundlesOnly(): bool
    {
        return $this->seller !== null && $this->offersOf((int) $this->seller['id'])['only'] && $this->bundles();
    }

    public function bundles(): array
    {
        $all = json_decode($this->setting('bill_bundles', '[]'), true) ?: [];
        foreach ($all as &$b) { // older bundles have no id
            $b['id'] ??= substr(md5($b['name'] . ':' . implode(',', $b['groups'])), 0, 8);
        }
        unset($b);
        if ($this->seller === null) {
            return $all;
        }
        $hidden = $this->offersOf((int) $this->seller['id'])['hidden'];
        return array_values(array_filter($all, fn(array $b) => !in_array($b['id'], $hidden, true)));
    }

    public function total(array $groups, int $months, bool $strict = true): ?int
    {
        $bundles = $this->bundles();
        $prices = $this->prices();
        $only = $strict && $this->bundlesOnly();
        $all = array_map('intval', $groups);
        $best = function (array $left, int $i) use (&$best, $all, $bundles, $prices, $months, $strict, $only): ?int {
            if ($i === count($bundles)) {
                if ($only && $left) {
                    return null;
                }
                $sum = 0;
                foreach ($left as $g) {
                    if (!isset($prices[$g][$months]) && $strict) {
                        return null;
                    }
                    $sum += $prices[$g][$months] ?? 0;
                }
                return $sum;
            }
            $options = [$best($left, $i + 1)];
            $b = $bundles[$i];
            if (isset($b['price'][$months]) && !array_diff($b['groups'], $all) && array_intersect($b['groups'], $left)) {
                $rest = $best(array_diff($left, $b['groups']), $i + 1);
                $options[] = $rest === null ? null : $rest + $b['price'][$months];
            }
            $options = array_filter($options, fn(?int $v) => $v !== null);
            return $options ? min($options) : null;
        };
        return $best($all, 0);
    }

    public function sellable(int $group, array $months, array $allowed): bool
    {
        $rows = [$this->bundlesOnly() ? [] : ($this->prices()[$group] ?? [])];
        foreach ($this->bundles() as $b) {
            if (in_array($group, $b['groups'], true) && !array_diff($b['groups'], $allowed)) {
                $rows[] = $b['price'];
            }
        }
        foreach ($rows as $row) {
            if (array_intersect($months, array_keys($row))) {
                return true;
            }
        }
        return false;
    }

    /** Unpriced groups outside a full bundle. */
    public function loose(array $groups): array
    {
        $prices = $this->bundlesOnly() ? [] : $this->prices();
        $covered = [];
        foreach ($this->bundles() as $b) {
            if (!array_diff($b['groups'], $groups)) {
                $covered = array_merge($covered, $b['groups']);
            }
        }
        return array_values(array_filter($groups, fn(int $g) => empty($prices[$g]) && !in_array($g, $covered, true)));
    }

    public function quote(array $groups, int $months): ?int
    {
        return $groups ? $this->total($groups, $months) : null;
    }

    public function cost(string $groups, int $months): int
    {
        if (!in_array($months, $this->months(), true)) {
            throw new UserError(t('Choose a duration'));
        }
        $list = V::groups($groups);
        $total = $this->quote($list, $months);
        if ($total !== null) {
            return $total;
        }
        foreach ($list as $g) {
            if ($this->quote([$g], $months) === null) {
                throw new UserError(sprintf(t('%s is not sold for %s'), $this->name($g), months_label($months)));
            }
        }
        throw new UserError(t('Choose a package'));
    }

    public function upgradeFee(array $old, array $new, int $months, int $days): int
    {
        $added = array_diff($new, $old);
        if (!$added || $days <= 0 || $months <= 0) {
            return 0;
        }
        $gap = max(0, $this->total($new, $months, false) - $this->total($old, $months, false));
        $year = $months * 365;
        return intdiv($gap * $days * 12 + $year - 1, $year);
    }

    public function upgradeMonths(array $user, array $groups): ?int
    {
        foreach ($this->monthsFor($user) as $m) {
            if ($this->quote($groups, $m) !== null) {
                return $m;
            }
        }
        return null;
    }

    public static function daysLeft(string $until): int
    {
        return max(0, (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($until))->format('%r%a'));
    }

    public function stamp(): string
    {
        return substr(hash('sha256', json_encode([$this->prices(), $this->bundles(), $this->bundlesOnly()])), 0, 16);
    }

    /** Must run inside a transaction. */
    public function move(int $userId, int $amount, string $note, string $actor): void
    {
        $user = $this->p->db->one('SELECT * FROM users WHERE id=?', [$userId]) ?? throw new UserError(t('Account not found'));
        $balance = (int) $user['balance'] + $amount;
        if ($balance < 0) {
            throw new UserError(t('Not enough balance. Available: ') . money((int) $user['balance']));
        }
        $this->p->db->run('UPDATE users SET balance=? WHERE id=?', [$balance, $userId]);
        $this->p->db->run("INSERT INTO ledger(created_at,user_id,username,amount,balance,note,actor,by_admin)
            VALUES(?,?,?,?,?,?,?,EXISTS(SELECT 1 FROM users WHERE username=? AND role='admin'))",
            [date('Y-m-d H:i:s'), $userId, $user['username'], $amount, $balance, mb_substr($note, 0, 120), $actor, $actor]);
    }

    public static function addMonths(string $from, int $months): string
    {
        $start = new DateTimeImmutable($from);
        $end = $start->modify("+$months months");
        return ($end->format('d') === $start->format('d') ? $end : $end->modify('last day of previous month'))->format('Y-m-d');
    }
}
