<?php
declare(strict_types=1);

final class Db
{
    private PDO $pdo;
    public readonly string $path;

    public function __construct(string $path)
    {
        $this->path = $path;
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create data directory: $directory");
        }

        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout=10000; PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL');
        $version = (int) $this->value('PRAGMA user_version');

        if ($version === 0) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 0) {
                    $this->pdo->exec(self::SCHEMA . 'PRAGMA user_version=1;');
                }
            });
        } elseif ($version > 7) {
            throw new RuntimeException('Unsupported database schema version.');
        }
        if ((int) $this->value('PRAGMA user_version') === 1) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 1) {
                    $this->pdo->exec(self::BILLING . 'PRAGMA user_version=2;');
                }
            });
        }
        if ((int) $this->value('PRAGMA user_version') === 2) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 2) {
                    $this->pdo->exec('CREATE TABLE ip_fails(ip TEXT PRIMARY KEY, fails INTEGER NOT NULL,
                        last_at INTEGER NOT NULL, blocked_until INTEGER NOT NULL DEFAULT 0); PRAGMA user_version=3;');
                }
            });
        }
        if ((int) $this->value('PRAGMA user_version') === 3) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 3) {
                    $this->pdo->exec("ALTER TABLE users ADD COLUMN months TEXT NOT NULL DEFAULT ''; PRAGMA user_version=4;");
                }
            });
        }
        if ((int) $this->value('PRAGMA user_version') === 4) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 4) {
                    $this->pdo->exec('ALTER TABLE users ADD COLUMN trial_limit INTEGER NOT NULL DEFAULT 0;
                        CREATE TABLE trials(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, day TEXT NOT NULL); PRAGMA user_version=5;');
                }
            });
        }
        if ((int) $this->value('PRAGMA user_version') === 5) {
            $this->tx(function (): void {
                if ((int) $this->value('PRAGMA user_version') === 5) {
                    // wilaya number; 0 means not set
                    $this->pdo->exec('ALTER TABLE clients ADD COLUMN wilaya INTEGER NOT NULL DEFAULT 0; PRAGMA user_version=6;');
                }
            });
        }
        $this->addTrialColumns();
        $this->addAdminMarks();
        $this->addPoints();
    }

    private function addPoints(): void
    {
        $missing = fn(): bool => !$this->value("SELECT 1 FROM pragma_table_info('users') WHERE name='points'");
        if ($missing()) {
            $this->tx(function () use ($missing): void {
                if ($missing()) {
                    // the old "Daily trials" checkbox (1) becomes 10 a day
                    $this->pdo->exec('ALTER TABLE users ADD COLUMN points INTEGER NOT NULL DEFAULT 0;
                        UPDATE users SET trial_limit=10 WHERE trial_limit=1');
                }
            });
        }
    }

    // Columns only: user_version stays 6 so that 1.6 and 1.7 can still open the database.
    private function addTrialColumns(): void
    {
        $missing = fn(): bool => !$this->value("SELECT 1 FROM pragma_table_info('clients') WHERE name='trial'");
        if ($missing()) {
            $this->tx(function () use ($missing): void {
                if ($missing()) {
                    // clients.trial: 0 paid, 1 trial, 2 trial ended and OSCam limits not restored yet
                    $this->pdo->exec("ALTER TABLE users ADD COLUMN trial_hours TEXT NOT NULL DEFAULT '';
                        ALTER TABLE clients ADD COLUMN trial INTEGER NOT NULL DEFAULT 0;
                        ALTER TABLE clients ADD COLUMN trial_hours TEXT NOT NULL DEFAULT '';
                        UPDATE users SET trial_limit=1 WHERE trial_limit>1");
                }
            });
        }
        // 1.8 wrote 7
        if ((int) $this->value('PRAGMA user_version') === 7) {
            $this->pdo->exec('PRAGMA user_version=6');
        }
    }

    // keep user_version for downgrades
    private function addAdminMarks(): void
    {
        $missing = fn(string $table): bool =>
            !$this->value("SELECT 1 FROM pragma_table_info('$table') WHERE name='by_admin'");
        foreach (['audit', 'ledger'] as $table) {
            if (!$missing($table)) {
                continue;
            }
            $this->tx(function () use ($table, $missing): void {
                if (!$missing($table)) {
                    return;
                }
                $this->pdo->exec("ALTER TABLE $table ADD COLUMN by_admin INTEGER NOT NULL DEFAULT 0;
                    DROP TRIGGER IF EXISTS {$table}_no_update;
                    UPDATE $table SET by_admin=1 WHERE actor COLLATE NOCASE IN (SELECT username FROM users WHERE role='admin');
                    CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON $table
                    BEGIN SELECT RAISE(ABORT,'$table is append-only'); END");
            });
        }
    }

    public function run(string $sql, array $args = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st;
    }

    public function all(string $sql, array $args = []): array
    {
        return $this->run($sql, $args)->fetchAll();
    }

    public function one(string $sql, array $args = []): ?array
    {
        return $this->run($sql, $args)->fetch() ?: null;
    }

    public function value(string $sql, array $args = []): mixed
    {
        return $this->run($sql, $args)->fetchColumn();
    }

    public function id(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    /** Takes the write lock first. */
    public function tx(callable $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public function purge(string $table, string $where, array $args): int
    {
        [$name, $guard] = [
            'ledger' => ['ledger_no_delete', "BEGIN SELECT RAISE(ABORT,'ledger is append-only'); END"],
            'audit' => ['audit_keep_recent', "WHEN OLD.created_at > datetime('now','-29 days') BEGIN SELECT RAISE(ABORT,'recent audit rows are kept'); END"],
        ][$table];
        return $this->tx(function () use ($table, $where, $args, $name, $guard): int {
            $this->pdo->exec("DROP TRIGGER IF EXISTS $name");
            $count = $this->run("DELETE FROM $table $where", $args)->rowCount();
            $this->pdo->exec("CREATE TRIGGER $name BEFORE DELETE ON $table $guard");
            return $count;
        });
    }

    private const BILLING = <<<'SQL'
ALTER TABLE users ADD COLUMN balance INTEGER NOT NULL DEFAULT 0;
CREATE TABLE packages(grp INTEGER PRIMARY KEY, name TEXT NOT NULL);
CREATE TABLE prices(grp INTEGER NOT NULL, months INTEGER NOT NULL, price INTEGER NOT NULL, PRIMARY KEY(grp, months));
CREATE TABLE ledger(id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT NOT NULL, user_id INTEGER NOT NULL,
  username TEXT NOT NULL, amount INTEGER NOT NULL, balance INTEGER NOT NULL, note TEXT NOT NULL, actor TEXT NOT NULL);
CREATE INDEX ledger_user ON ledger(user_id, id);
CREATE TRIGGER ledger_no_update BEFORE UPDATE ON ledger BEGIN SELECT RAISE(ABORT,'ledger is append-only'); END;
CREATE TRIGGER ledger_no_delete BEFORE DELETE ON ledger BEGIN SELECT RAISE(ABORT,'ledger is append-only'); END;
SQL;

    private const SCHEMA = <<<'SQL'
CREATE TABLE users(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE COLLATE NOCASE,
  pw_hash TEXT NOT NULL,
  role TEXT NOT NULL CHECK(role IN ('admin','reseller')),
  active INTEGER NOT NULL DEFAULT 1,
  perms TEXT NOT NULL DEFAULT '',
  max_clients INTEGER NOT NULL DEFAULT 0,
  groups TEXT NOT NULL DEFAULT '',
  allowed_ips TEXT NOT NULL DEFAULT '',
  totp_enc TEXT NOT NULL DEFAULT '',
  totp_step INTEGER NOT NULL DEFAULT 0,
  failed INTEGER NOT NULL DEFAULT 0,
  locked_until INTEGER NOT NULL DEFAULT 0,
  session_rev INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL
);
CREATE TABLE clients(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  pw_enc TEXT NOT NULL,
  reseller_id INTEGER NOT NULL REFERENCES users(id),
  expire_date TEXT NOT NULL DEFAULT '',
  disabled INTEGER NOT NULL DEFAULT 0,
  groups TEXT NOT NULL DEFAULT '',
  description TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL,
  rev INTEGER NOT NULL DEFAULT 1,
  sync_op TEXT NOT NULL DEFAULT 'upsert' CHECK(sync_op IN ('','upsert','delete')),
  sync_kick INTEGER NOT NULL DEFAULT 0,
  sync_attempts INTEGER NOT NULL DEFAULT 0,
  sync_next INTEGER NOT NULL DEFAULT 0,
  sync_error TEXT NOT NULL DEFAULT ''
);
CREATE INDEX clients_reseller ON clients(reseller_id);
CREATE INDEX clients_sync_queue ON clients(sync_op, sync_next, sync_attempts, id);
CREATE INDEX clients_username ON clients(username);
CREATE TABLE servers(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL UNIQUE,
  protocol TEXT NOT NULL,
  host TEXT NOT NULL,
  port INTEGER NOT NULL,
  des_key TEXT NOT NULL DEFAULT ''
);
CREATE TABLE settings(key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE audit(
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at TEXT NOT NULL,
  actor TEXT NOT NULL,
  action TEXT NOT NULL,
  target TEXT NOT NULL DEFAULT '',
  detail TEXT NOT NULL DEFAULT '',
  ip TEXT NOT NULL DEFAULT ''
);
CREATE INDEX audit_actor ON audit(actor, action, created_at);
CREATE INDEX audit_created ON audit(created_at);
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit BEGIN SELECT RAISE(ABORT,'audit is append-only'); END;
CREATE TRIGGER audit_keep_recent BEFORE DELETE ON audit
  WHEN OLD.created_at > datetime('now','-29 days') BEGIN SELECT RAISE(ABORT,'recent audit rows are kept'); END;
CREATE TABLE login_hits(ip TEXT NOT NULL, at INTEGER NOT NULL);
CREATE INDEX login_hits_lookup ON login_hits(ip, at);
SQL;
}
