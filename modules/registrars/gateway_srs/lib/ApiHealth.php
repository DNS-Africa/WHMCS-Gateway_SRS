<?php
namespace WHMCS\Module\Registrar\gateway_srs;

/**
 * Tracks whether WHMCS can reach the Gateway SRS API, per account environment (live/OTE/dev).
 *
 * An incident opens with the first request that gets no answer (a transport failure, or a gateway HTTP 502/503/504)
 * and closes with the first request the API answers. Opening and closing are written to the WHMCS Activity Log,
 * so an outage is on record even when the Module Log is off. When an incident lasts, administrators get one
 * email: registrations, renewals and transfers attempted meanwhile did not reach the registry.
 *
 * Callers must treat every method as best-effort: see Module::apiFailure().
 */
final class ApiHealth
{
    /** Alert once the API has been unreachable for this long... */
    public const ALERT_AFTER_SECONDS = 900;
    /** ...and this many requests have failed, so a single slow request never raises an alert. */
    public const ALERT_AFTER_FAILURES = 3;

    private RuntimeState $state;
    /** @var callable(array $incident, string $environment): bool */
    private $notify;
    /** @var callable(string $line): void */
    private $log;
    /** @var array<string, bool> Whether this PHP process last saw an open incident, so a healthy request costs no I/O. */
    private static array $open = [];

    public function __construct(RuntimeState $state, callable $notify, callable $log)
    {
        $this->state = $state;
        $this->notify = $notify;
        $this->log = $log;
    }

    private static function key(string $environment): string
    {
        return 'api-health-' . (in_array($environment, ['ote', 'dev'], true) ? $environment : 'live');
    }

    /** True when this process already knows there is no open incident; lets callers skip building the monitor. */
    public static function settled(string $environment): bool
    {
        return (self::$open[self::key($environment)] ?? null) === false;
    }

    /** Test seam: forget what this process has seen. */
    public static function forget(): void
    {
        self::$open = [];
    }

    /** A sustained incident is shown to administrators; a brief one is only logged. */
    public static function sustained(array $incident, ?int $now = null): bool
    {
        return !empty($incident['since']) && (!empty($incident['notified_at'])
            || (($incident['failures'] ?? 0) >= self::ALERT_AFTER_FAILURES
                && ($now ?? time()) - $incident['since'] >= self::ALERT_AFTER_SECONDS));
    }

    /** A request got no answer from the API. $cause is a RestAPIException::transport() category or "http_503". */
    public function failure(string $environment, string $cause, ?int $now = null): void
    {
        $now = $now ?? time();
        $key = self::key($environment);
        $lock = $this->state->lock($key);
        try {
            $incident = $this->state->read($key);
            if (empty($incident['since'])) {
                $incident = ['since' => $now, 'failures' => 0, 'notified_at' => 0];
                ($this->log)('Gateway SRS: the API cannot be reached (' . RegistryWatch::label($environment) . '): '
                    . DNSAPI::transportCauseText($cause) . '. Domain commands are not reaching the registry.');
            }
            $incident['failures']++;
            $incident['last_failure'] = $now;
            $incident['cause'] = $cause;
            if (empty($incident['notified_at']) && self::sustained($incident, $now) && ($this->notify)($incident, $environment)) {
                $incident['notified_at'] = $now;
            }
            $this->state->write($key, $incident);
            self::$open[$key] = true;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** The API answered a request (any HTTP status other than a gateway error). */
    public function reachable(string $environment, ?int $now = null): void
    {
        $key = self::key($environment);
        if ((self::$open[$key] ?? null) === false) { return; }
        if (!$this->state->read($key)) { self::$open[$key] = false; return; }
        $lock = $this->state->lock($key);
        try {
            $incident = $this->state->read($key);
            if (!empty($incident['since'])) {
                $now = $now ?? time();
                ($this->log)('Gateway SRS: the API is reachable again (' . RegistryWatch::label($environment) . ') after '
                    . (int) $incident['failures'] . ' failed request' . ((int) $incident['failures'] === 1 ? '' : 's') . ' since '
                    . gmdate('Y-m-d H:i', (int) $incident['since']) . ' UTC. Check domain orders and renewals from that period.');
                if (!empty($incident['notified_at'])) {
                    // Only tell administrators it is over when they were told it began.
                    ($this->notify)($incident + ['recovered_at' => $now], $environment);
                }
            }
            $this->state->remove($key);
            self::$open[$key] = false;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** The open incident, or an empty array. */
    public function incident(string $environment): array
    {
        return $this->state->read(self::key($environment));
    }
}
