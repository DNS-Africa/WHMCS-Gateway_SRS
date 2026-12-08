<?php
namespace WHMCS\Module\Registrar\gateway_srs;

/**
 * The portal login of a username-and-password installation, shared by every PHP process of this WHMCS.
 *
 * portal-api rate limits POST /portal/auth-jwt/ per client IP and per username (a handful a minute, then HTTP 429).
 * WHMCS runs each page, AJAX call and cron task in its own PHP process, so logging in once per process exceeded
 * that on a busy installation and every registrar action failed. The token is valid for much longer than a
 * process lives, so one login now serves all of them until it is close to expiry.
 *
 * The token is stored in the private state directory encrypted with WHMCS's own key (encrypt()/decrypt(), the
 * cc_encryption_hash in configuration.php); without them nothing is stored. The state name is derived from the
 * environment and username only, and the encrypted entry carries the caller's key (which covers the password),
 * so a changed password never reuses the old login. After a 429 no process logs in again for COOLDOWN_SECONDS.
 */
final class LoginCache
{
    public const COOLDOWN_SECONDS = 60;
    private const LOCK_WAIT_SECONDS = 15;

    private RuntimeState $state;
    private string $name;
    private string $key;

    public function __construct(RuntimeState $state, string $account, string $key)
    {
        $this->state = $state;
        $this->name = 'portal-login-' . substr(hash('sha256', $account), 0, 32);
        $this->key = $key;
    }

    /** @return array{bearer: string, epp_username: string, expires: int}|null */
    public function get(): ?array
    {
        $sealed = $this->record()['login'] ?? null;
        if (!is_string($sealed) || !self::canEncrypt()) {
            return null;
        }
        $entry = json_decode((string) decrypt($sealed), true);
        if (!is_array($entry) || !is_string($entry['key'] ?? null) || !hash_equals($this->key, $entry['key'])
            || !is_string($entry['bearer'] ?? null) || $entry['bearer'] === ''
            || !is_string($entry['epp_username'] ?? null) || !is_int($entry['expires'] ?? null)) {
            return null;
        }
        return ['bearer' => $entry['bearer'], 'epp_username' => $entry['epp_username'], 'expires' => $entry['expires']];
    }

    /** Store a login that just worked. It also ends a cooldown. */
    public function put(array $entry): void
    {
        if (!self::canEncrypt()) {
            $this->state->remove($this->name);
            return;
        }
        $plain = json_encode(['key' => $this->key, 'bearer' => (string) $entry['bearer'],
            'epp_username' => (string) $entry['epp_username'], 'expires' => (int) $entry['expires']], JSON_THROW_ON_ERROR);
        $this->state->write($this->name, ['login' => encrypt($plain)]);
    }

    /** Seconds until another login may be tried, after portal-api answered a login with HTTP 429. */
    public function cooldown(): int
    {
        return max(0, (int) ($this->record()['throttled_until'] ?? 0) - time());
    }

    public function throttle(): void
    {
        $this->state->write($this->name, ['throttled_until' => time() + self::COOLDOWN_SECONDS]);
    }

    /**
     * Wait for another process that is logging in, so that only one of them does. Returns null when the lock
     * cannot be had in time; the caller then logs in without it rather than failing the request.
     *
     * @return resource|null
     */
    public function lock()
    {
        $deadline = microtime(true) + self::LOCK_WAIT_SECONDS;
        while (true) {
            try {
                return $this->state->lock($this->name);
            } catch (\RuntimeException $e) {
                if (microtime(true) >= $deadline) {
                    return null;
                }
                usleep(100000);
            }
        }
    }

    public static function unlock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function record(): array
    {
        try {
            return $this->state->read($this->name);
        } catch (\RuntimeException $e) {
            return [];
        }
    }

    private static function canEncrypt(): bool
    {
        return function_exists('encrypt') && function_exists('decrypt');
    }
}
