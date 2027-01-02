<?php
declare(strict_types=1);

require __DIR__ . '/panel/Accounts.php';
require __DIR__ . '/panel/Resellers.php';
require __DIR__ . '/panel/Clients.php';
require __DIR__ . '/panel/Renewals.php';
require __DIR__ . '/panel/Settings.php';
require __DIR__ . '/panel/Sync.php';

/** The panel: its configuration, database and OSCam connection. The work is in panel/. */
final class Panel
{
    /** Trial usernames start with this; one Anti-Share pattern then covers them all. */
    public const TRIAL_PREFIX = 'test-';
    /** New username of a trial that has just become a paid account. */
    public string $renamedTo = '';

    /** True while test- names are reserved: the option is on, or the pattern is still in OSCam. */
    public function prefixReserved(): bool
    {
        return $this->setting('trial_prefix') === 1 || (bool) $this->db->value("SELECT 1 FROM settings WHERE key='trial_pattern' AND value='1'");
    }

    use PanelAccounts;
    use PanelResellers;
    use PanelClients;
    use PanelRenewals;
    use PanelSettings;
    use PanelSync;

    public const PERMS = [
        'add' => 'Add clients',
        'renew' => 'Renew',
        'addpack' => 'Add packages',
        'removepack' => 'Remove packages',
        'delete' => 'Delete clients',
        'edit' => 'Edit password',
        'rename' => 'Edit username',
        'toggle' => 'Enable / disable',
        'online' => 'Who is online',
        'wilaya' => 'Wilaya',
    ];
    public const SETTINGS = [
        'ban_after' => ['Wrong attempts', 3, 100, 5],
        'ban_minutes' => ['Block minutes', 0, 525600, 60],
        'trial_prefix' => ['Trial names start with test-', 0, 1, 1],
        'points_rate' => ['Points (% of sales)', 0, 100, 5],
        'points_min' => ['Lowest conversion', 0, 1000000, 100],
        'purge_expired_days' => ['Delete expired (days)', 0, 3650, 0],
        'purge_audit_days' => ['Keep log (days)', 0, 3650, 0],
    ];

    public Db $db;
    public Security $sec;
    public OscamApi $api;

    public function __construct(public array $cfg)
    {
        $this->sec = new Security($cfg['app_key']);
        $dataDir = getenv('PANEL_DATA_DIR') ?: dirname(__DIR__) . '/data';
        $this->db = new Db(rtrim($dataDir, '/') . '/panel.db');
        $saved = fn(string $k) => $this->db->value('SELECT value FROM settings WHERE key=?', ['cfg_' . $k]);
        foreach (['url', 'username', 'password'] as $k) {
            if (($v = $saved($k)) !== false) {
                $this->cfg['oscam'][$k] = $k === 'password' ? $this->sec->decrypt($v, 'oscam') : $v;
            }
        }
        $this->cfg['timezone'] = $saved('timezone') ?: $this->cfg['timezone'];
        date_default_timezone_set($this->cfg['timezone']);
        $this->cfg['currency'] = $saved('currency') ?: 'DZD';
        currency($this->cfg['currency']);
        $this->api = new OscamApi($this->cfg['oscam']['url'], $this->cfg['oscam']['username'], $this->cfg['oscam']['password']);
    }

    public function audit(string $actor, string $action, string $target = '', string $detail = '', string $ip = ''): void
    {
        // UTC to match the retention trigger
        $this->db->run("INSERT INTO audit(created_at,actor,action,target,detail,ip,by_admin)
            VALUES(?,?,?,?,?,?,EXISTS(SELECT 1 FROM users WHERE username=? AND role='admin'))",
            [gmdate('Y-m-d H:i:s'), $actor, $action, substr($target, 0, 100), substr($detail, 0, 300), $ip, $actor]);
    }
}
