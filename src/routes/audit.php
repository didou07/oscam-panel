<?php
declare(strict_types=1);

// The log (admin).

function audit_routes(): array
{
    return [
        ['GET', '/audit', 'admin', function (Panel $p): void {
            [$q, $type, $where, $args] = audit_filter($_GET);
            view('audit', ['q' => $q, 'type' => $type, 'rows' => $p->db->all("SELECT * FROM audit $where ORDER BY id DESC LIMIT 200", $args)]);
        }],
        ['POST', '/audit/clear', 'admin', function (Panel $p, array $u): void {
            [$q, $type, $where, $args] = audit_filter($_POST);
            if ($p->db->purge('audit', $where, $args)) {
                $p->audit($u['username'], 'log_clear', '', '', client_ip());
                flash(t('Log cleared'));
            }
            go('/audit?' . http_build_query(['type' => $type, 'q' => $q]));
        }],
    ];
}

function audit_filter(array $in): array
{
    $q = is_string($in['q'] ?? null) ? trim($in['q']) : '';
    $types = [
        'clients' => "action LIKE 'client%'", 'sellers' => "action LIKE 'reseller%'",
        'money' => "action IN ('balance','prices','ledger_clear')",
        'signin' => "action IN ('login','logout','login_failed','ip_blocked','ip_unblocked','2fa_on','2fa_off')",
        'system' => "action IN ('settings','server_save','server_delete','duckdns','certificate','account_edit','update','log_clear')",
    ];
    $type = is_string($in['type'] ?? null) && isset($types[$in['type']]) ? $in['type'] : '';
    // _ and % are ordinary characters in a username; clearing deletes what this matches
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    return [$q, $type, "WHERE (actor LIKE ? ESCAPE '\\' OR target LIKE ? ESCAPE '\\' OR action LIKE ? ESCAPE '\\')" . ($type ? ' AND ' . $types[$type] : ''), [$like, $like, $like]];
}
