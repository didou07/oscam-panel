<?php
declare(strict_types=1);

require __DIR__ . '/billing/Catalog.php';

/** Prices, quotes and the sellers' balance. */
final class Billing
{
    use BillingCatalog;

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
        $mode = $this->diffMode();
        if (!$added || $days <= 0 || $months <= 0 || $mode === 'none') {
            return 0;
        }
        // compare at real prices: an unpriced package counted as zero would be added for free
        $rate = $months;
        $before = null;
        $own = $this->seller ? $this->monthsFor($this->seller) : $this->months();
        foreach ($mode === 'full' ? $own : [$months, ...$own] as $m) {
            $price = $this->total($old, $m);
            if ($price !== null && $this->total($new, $m) !== null) {
                [$rate, $before] = [$m, $price];
                break;
            }
        }
        $gap = max(0, ($this->total($new, $rate) ?? $this->total($new, $rate, false)) - ($before ?? $this->total($old, $rate, false)));
        $year = $rate * 365;
        if ($mode === 'full') {
            // one day of slack: a 31-day month is still one month
            return $gap * max(1, intdiv(($days - 1) * 12 + $year - 1, $year));
        }
        return intdiv($gap * $days * 12 + $year - 1, $year);
    }

    /** How a package added before expiry is charged: by days left, in whole periods, or free. */
    public function diffMode(): string
    {
        return $this->seller ? $this->p->rulesOf((int) $this->seller['id'])['diff'] : 'days';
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

    /** Days an added package is charged for. A trial is free, so it has none. */
    public static function feeDays(array $client): int
    {
        return (int) $client['trial'] === 1 ? 0 : self::daysLeft($client['expire_date']);
    }

    public function stamp(): string
    {
        return substr(hash('sha256', json_encode([$this->prices(), $this->bundles(), $this->bundlesOnly(), $this->diffMode()])), 0, 16);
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

    /** A seller earns points on money spent on subscriptions. Must run inside a transaction. */
    public function earn(int $userId, int $charged): void
    {
        $points = intdiv(max(0, $charged) * $this->p->setting('points_rate'), 100);
        $this->p->db->run('UPDATE users SET points=points+? WHERE id=?', [$points, $userId]);
    }

    /** All points move to the balance, 1 point = 1 unit of money. */
    public function redeem(int $userId): int
    {
        return $this->p->db->tx(function () use ($userId): int {
            $user = $this->p->db->one('SELECT username, points FROM users WHERE id=?', [$userId]);
            $points = (int) ($user['points'] ?? 0);
            if ($points < max(1, $this->p->setting('points_min'))) {
                throw new UserError(t('Not enough points'));
            }
            $this->p->db->run('UPDATE users SET points=0 WHERE id=?', [$userId]);
            $this->move($userId, $points, 'Points', $user['username']);
            return $points;
        });
    }

    public static function addMonths(string $from, int $months): string
    {
        $start = new DateTimeImmutable($from);
        $end = $start->modify("+$months months");
        return ($end->format('d') === $start->format('d') ? $end : $end->modify('last day of previous month'))->format('Y-m-d');
    }
}
