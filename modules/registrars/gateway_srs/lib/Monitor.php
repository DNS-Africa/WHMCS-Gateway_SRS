<?php
namespace WHMCS\Module\Registrar\gateway_srs;

final class Monitor
{
    private RuntimeState $state;
    private ReleaseClient $releases;
    private $verify;
    private $notify;
    private ?BalanceMonitor $balance;

    public function __construct(RuntimeState $state, ReleaseClient $releases, callable $verify, callable $notify, ?BalanceMonitor $balance = null)
    {
        $this->state = $state;
        $this->releases = $releases;
        $this->verify = $verify;
        $this->notify = $notify;
        $this->balance = $balance;
    }

    public function run(array $settings): void
    {
        $lock = $this->state->lock('monitor');
        try {
            if (($settings['Authentication'] ?? 'password') === 'jwt') {
                $status = TokenStatus::inspect($settings['JWT_Token'] ?? '');
                if (!in_array($status['level'], ['expired', 'invalid'], true)) {
                    try {
                        ($this->verify)($settings);
                    } catch (RestAPIException $e) {
                        if (in_array($e->getCode(), [401, 403], true)) {
                            $status['level'] = 'rejected';
                            $status['message'] = 'Gateway SRS rejected the configured JWT. Replace it or correct the API user permissions; registrar automation cannot authenticate.';
                        } else {
                            $status['verification_error'] = true;
                        }
                    } catch (\Throwable $e) {
                        $status['verification_error'] = true;
                    }
                }
                $status['checked_at'] = time();
                $environment = in_array($settings['AccountMode'] ?? '', ['ote', 'dev'], true) ? $settings['AccountMode'] : 'live';
                $this->state->write('token-' . $environment, $status);
                if ($status['level'] !== 'healthy') {
                    $sent = $this->state->read('notifications-' . $environment);
                    if (($sent['fingerprint'] ?? '') !== $status['fingerprint']) {
                        $sent = ['fingerprint' => $status['fingerprint'], 'levels' => []];
                    }
                    if (empty($sent['levels'][$status['level']]) && ($this->notify)($status, $environment)) {
                        $sent['levels'][$status['level']] = time();
                        $this->state->write('notifications-' . $environment, $sent);
                    }
                }
            } else {
                $this->checkLogin($settings);
            }
            if ($this->balance) {
                try { $this->balance->run($settings); }
                catch (\Throwable $e) { SafeLog::write('Balance monitoring failed', ['event' => 'balance_error']); }
            }
            $this->checkRelease();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Username and password installs: the daily check is the only warning that the saved login stopped working.
     * Only a refusal (HTTP 401/403) says so; an unreachable or failing API is ApiHealth's subject.
     */
    private function checkLogin(array $settings): void
    {
        $key = 'login-' . RegistryWatch::environment($settings);
        $previous = $this->state->read($key);
        try {
            ($this->verify)($settings);
            if ($previous) { $this->state->remove($key); }
            return;
        } catch (RestAPIException $e) {
            if (!in_array($e->getCode(), [401, 403], true)) { return; }
        } catch (\Throwable $e) {
            return;
        }
        $status = ['kind' => 'login', 'level' => 'rejected', 'expiry' => null,
            'message' => 'Gateway SRS refused the saved portal username and password, or the account lacks API access.'
                . ' Registrar automation cannot sign in, so registrations, renewals and transfers are not being sent.',
            'since' => (int) ($previous['since'] ?? time()), 'checked_at' => time(), 'notified_at' => (int) ($previous['notified_at'] ?? 0)];
        if (!$status['notified_at'] && ($this->notify)($status, RegistryWatch::environment($settings))) {
            $status['notified_at'] = time();
        }
        $this->state->write($key, $status);
    }

    /** The settings were just validated against the API, so a rejected-login warning from an earlier check is over. */
    public function loginAccepted(array $settings): void
    {
        $key = 'login-' . RegistryWatch::environment($settings);
        if ($this->state->read($key)) { $this->state->remove($key); }
    }

    /** The rejected-login status recorded by the daily check, or null (JWT installs, or the login works). */
    public function loginStatus(array $settings): ?array
    {
        if (($settings['Authentication'] ?? 'password') === 'jwt') {
            return null;
        }
        return $this->state->read('login-' . RegistryWatch::environment($settings)) ?: null;
    }

    public function checkRelease(bool $force = false): array
    {
        $cached = $this->state->read('release');
        if (!$force && time() - ($cached['attempted_at'] ?? 0) < 86400) {
            return $cached;
        }
        $lock = $this->state->lock('release-check');
        try {
            try {
                $cached = $this->releases->latest();
            } catch (\Throwable $e) {
                $cached['error'] = 'The release check failed. Try again later or open the public releases page.';
            }
            $cached['attempted_at'] = time();
            $this->state->write('release', $cached);
            return $cached;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function tokenStatus(array $settings): ?array
    {
        if (($settings['Authentication'] ?? 'password') !== 'jwt') {
            return null;
        }
        $status = TokenStatus::inspect($settings['JWT_Token'] ?? '');
        $environment = in_array($settings['AccountMode'] ?? '', ['ote', 'dev'], true) ? $settings['AccountMode'] : 'live';
        $last = $this->state->read('token-' . $environment);
        if (($last['fingerprint'] ?? '') === $status['fingerprint']) {
            $status = array_merge($status, array_intersect_key($last, array_flip(['checked_at', 'verification_error'])));
            if (($last['level'] ?? '') === 'rejected' && !in_array($status['level'], ['expired', 'invalid'], true)) {
                $status['level'] = 'rejected';
                $status['message'] = $last['message'];
            }
        }
        return $status;
    }
}
