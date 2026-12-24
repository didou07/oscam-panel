<?php
declare(strict_types=1);

/** Asks the root helper (deploy/panel-root) for certificate actions. */
final class System
{
    private string $dir;

    public function __construct()
    {
        $this->dir = getenv('PANEL_OPS_DIR') ?: '/var/lib/oscam-panel';
    }

    public function available(): bool
    {
        return is_writable($this->dir . '/requests');
    }

    public function pending(): bool
    {
        clearstatcache();
        return (bool) glob($this->dir . '/requests/*');
    }

    public function certificate(string $domain, string $email): void
    {
        $domain = strtolower(trim($domain));
        $email = trim($email);
        if (!str_contains($domain, '.') || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new UserError('Enter a valid domain name');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new UserError('Enter a valid email address');
        }
        $this->request('certificate', "$domain\n$email\n");
    }

    public function update(string $tag): void
    {
        $this->request('update', "$tag\n");
    }

    public function updater(string $cache): Updater
    {
        return new Updater($this->dir, $cache);
    }

    public function modified(string $name): int
    {
        clearstatcache();
        return (int) @filemtime($this->dir . '/' . $name);
    }

    /** @return string[] lines of a file written by the helper */
    public function read(string $name): array
    {
        $file = $this->dir . '/' . $name;
        return is_readable($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
    }

    private function request(string $action, string $body): void
    {
        if (!$this->available()) {
            throw new UserError('System actions are not installed. Run install.sh again.');
        }
        if (file_put_contents("{$this->dir}/requests/$action", $body, LOCK_EX) === false) {
            throw new UserError('Could not send the request');
        }
    }
}
