<?php
namespace WHMCS\Module\Registrar\gateway_srs;

/**
 * Finds domains whose renewal was paid in WHMCS but which the registry still shows as expired or about to expire.
 *
 * WHMCS reports a renewal only when it tries one and the attempt fails. A renewal that was never sent (automatic
 * renewal on payment is off, the invoice was changed after expiry, the request died part-way through an invoice)
 * leaves no failure anywhere, and the domain is later deleted by the registry. The daily cron therefore compares
 * paid renewal invoices with the registry's own expiry date and emails administrators one digest of new findings.
 *
 * Entries are kept per account environment. A domain leaves the list by itself once it is renewed, closed in
 * WHMCS or moved to another registrar.
 */
final class RenewalWatch
{
    /** Renewal invoices paid longer ago than this are not considered: after a renewal the expiry is a year ahead. */
    public const PAID_WITHIN_DAYS = 180;
    /** Report a paid domain when the registry expiry is in the past or within this many days. */
    public const EXPIRY_HORIZON_DAYS = 7;
    /** Registry lookups per run, soonest expiry first. */
    public const CHECK_LIMIT = 50;
    public const DIGEST_LIMIT = 50;
    /** Stop asking the registry after this many lookups in a row failed. */
    public const GIVE_UP_AFTER = 3;

    private RuntimeState $state;
    /** @var callable(string $paidSince, string $expiryUpTo, int $limit): list<array{domain_id: int, domain: string, userid: int, invoice_id: int, paid_at: string}> */
    private $candidates;
    /** @var callable(array $settings, string $domain): ?array{expiry: int, codes: string[]} Null when this account has no such domain. */
    private $registry;

    public function __construct(RuntimeState $state, callable $candidates, callable $registry)
    {
        $this->state = $state;
        $this->candidates = $candidates;
        $this->registry = $registry;
    }

    private static function key(array $settings): string
    {
        return 'renewal-watch-' . RegistryWatch::environment($settings);
    }

    /** Paid domains the registry still shows as unrenewed, soonest expiry first. */
    public function entries(array $settings): array
    {
        $entries = array_values(array_filter($this->state->read(self::key($settings)), 'is_array'));
        usort($entries, static fn (array $a, array $b) => [$a['registry_expiry'], $a['domain']] <=> [$b['registry_expiry'], $b['domain']]);
        return $entries;
    }

    /**
     * Refresh the list and send one digest of domains not yet reported. They are marked notified only when $send
     * returns true, so a failed email is retried by the next run.
     *
     * @param callable(array $newEntries, string $environment, int $total): bool $send
     * @return int Number of domains reported.
     */
    public function run(array $settings, callable $send, ?int $now = null): int
    {
        $now = $now ?? time();
        $key = self::key($settings);
        $lock = $this->state->lock($key);
        try {
            $known = $this->state->read($key);
            $horizon = $now + self::EXPIRY_HORIZON_DAYS * 86400;
            $rows = ($this->candidates)(date('Y-m-d H:i:s', $now - self::PAID_WITHIN_DAYS * 86400), gmdate('Y-m-d', $horizon), self::CHECK_LIMIT);
            $entries = [];
            $failed = 0;
            foreach ($rows as $row) {
                $id = (string) (int) $row['domain_id'];
                $name = strtolower(trim((string) $row['domain']));
                if ($id === '0' || $name === '' || isset($entries[$id])) { continue; }
                try {
                    if ($failed >= self::GIVE_UP_AFTER) { throw new \RuntimeException('Registry lookups stopped for this run.'); }
                    $registry = ($this->registry)($settings, $name);
                    $failed = 0;
                } catch (\Throwable $e) {
                    // An unreachable API fails every lookup the same way. Stop asking, so an outage does not hold the
                    // daily cron for one timeout per domain; the next run checks them again.
                    $failed = $e instanceof RestAPIException && $e->transportCause() !== null ? self::GIVE_UP_AFTER : $failed + 1;
                    // The registry could not be asked now: keep what was known rather than dropping a live warning.
                    if (isset($known[$id]) && is_array($known[$id])) { $entries[$id] = $known[$id]; }
                    continue;
                }
                // No record on this account is the registry watch's subject; a later expiry means it was renewed.
                if ($registry === null || $registry['expiry'] > $horizon) { continue; }
                $entries[$id] = ['domain' => $name, 'domain_id' => (int) $id, 'userid' => (int) $row['userid'],
                    'invoice_id' => (int) $row['invoice_id'], 'paid_at' => (string) $row['paid_at'],
                    'registry_expiry' => (int) $registry['expiry'],
                    'pending_delete' => (bool) array_intersect(['pendingDelete', 'redemptionPeriod', 'pendingRestore'], $registry['codes']),
                    'first_seen' => (int) ($known[$id]['first_seen'] ?? $now), 'notified_at' => (int) ($known[$id]['notified_at'] ?? 0)];
            }
            $pending = array_values(array_filter($entries, static fn (array $entry) => empty($entry['notified_at'])));
            usort($pending, static fn (array $a, array $b) => [$a['registry_expiry'], $a['domain']] <=> [$b['registry_expiry'], $b['domain']]);
            $reported = 0;
            if ($pending && $send($pending, RegistryWatch::environment($settings), count($entries))) {
                foreach ($pending as $entry) { $entries[(string) $entry['domain_id']]['notified_at'] = $now; }
                $reported = count($pending);
            }
            $this->state->write($key, $entries);
            return $reported;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** "expired 5 days ago", "expires today", "expires in 3 days" — whole UTC days. */
    public static function due(int $expiry, ?int $now = null): string
    {
        $days = intdiv($expiry - ($expiry % 86400) - (($now ?? time()) - (($now ?? time()) % 86400)), 86400);
        if ($days === 0) { return 'expires today'; }
        return $days < 0 ? 'expired ' . -$days . ' day' . ($days === -1 ? '' : 's') . ' ago'
            : 'expires in ' . $days . ' day' . ($days === 1 ? '' : 's');
    }
}
