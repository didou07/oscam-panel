<?php
declare(strict_types=1);

/** Editing packages, prices and bundles (the Prices page). */
trait BillingCatalog
{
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
}
