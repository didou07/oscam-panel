<?php
declare(strict_types=1);

/** Panel releases; deploy/panel-root installs the chosen one. */
final class Updater
{
    /** Lowest release the panel can switch to. */
    public const OLDEST = '1.4';

    public function __construct(private string $ops, private string $cache)
    {
    }

    public function repo(): string
    {
        $repo = trim((string) @file_get_contents($this->ops . '/repo'));
        return preg_match('~^[\w.-]+/[\w.-]+$~D', $repo) ? $repo : '';
    }

    /** The newest release above $current, from the saved list only: pages never wait for GitHub. */
    public function newer(string $current): ?string
    {
        $tag = is_file($this->cache) ? ($this->versions(false, -1)[0] ?? null) : null;
        return $tag !== null && version_compare(substr($tag, 1), $current, '>') ? $tag : null;
    }

    /** For the scheduled task: asks GitHub every 6 hours, also after a failed try. */
    public function refresh(): void
    {
        if (is_file($this->cache) && time() - filemtime($this->cache) < 21600) {
            return;
        }
        if ($this->versions(true) === null) {
            is_file($this->cache) ? touch($this->cache) : file_put_contents($this->cache, '[]');
        }
    }

    /** @return string[]|null tags, newest first; null when GitHub cannot be reached */
    public function versions(bool $fresh = false, int $maxAge = 21600): ?array
    {
        if ($this->repo() === '') {
            return [];
        }
        $json = !$fresh && is_file($this->cache) && ($maxAge < 0 || time() - filemtime($this->cache) < $maxAge) ? file_get_contents($this->cache) : false;
        if ($json === false) {
            $ch = curl_init('https://api.github.com/repos/' . $this->repo() . '/releases?per_page=30');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'oscam-panel']);
            $json = curl_exec($ch);
            if ($json === false || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) {
                return null;
            }
            file_put_contents($this->cache, $json);
        }
        $tags = [];
        foreach ((array) json_decode((string) $json, true) as $r) {
            $tag = (string) ($r['tag_name'] ?? '');
            if (empty($r['draft']) && empty($r['prerelease']) && preg_match('/^v\d+\.\d+(\.\d+)?$/D', $tag)
                && version_compare(substr($tag, 1), self::OLDEST, '>=')) {
                $tags[] = $tag;
            }
        }
        usort($tags, fn($a, $b) => version_compare(substr($b, 1), substr($a, 1)));
        return $tags;
    }
}
