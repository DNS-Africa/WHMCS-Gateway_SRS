<?php
namespace WHMCS\Module\Registrar\gateway_srs;

use WHMCS\Database\Capsule;

/**
 * What WHMCS charges a client to renew one domain, priced the way its domain renewal page prices it: the TLD's
 * renewal price for the shortest period in the client's currency and client group; after the expiry date, plus the
 * TLD's grace period fee for the grace period, then the redemption grace period fee as well for the redemption
 * grace period. Past both periods WHMCS no longer offers the renewal.
 *
 * The grace and redemption terms come from WHMCS's domain model, which applies the TLD's defaults and the global
 * "Disable Domain Grace and Redemption Fees" setting. Amounts are WHMCS's, not the registrar's cost.
 */
final class RenewalPrices
{
    /** The tblpricing columns that hold a domain price, by number of years. */
    private const YEARS = ['msetupfee' => 1, 'qsetupfee' => 2, 'ssetupfee' => 3, 'asetupfee' => 4, 'bsetupfee' => 5,
        'monthly' => 6, 'quarterly' => 7, 'semiannually' => 8, 'annually' => 9, 'biennially' => 10];

    private function __construct(
        public readonly string $tld,
        public readonly float $renewal,
        public readonly int $years,
        private readonly \DateTimeImmutable $expiry,
        private readonly int $grace,
        private readonly float $graceFee,
        private readonly int $redemption,
        private readonly float $redemptionFee,
        private readonly object $currency,
    ) {}

    /**
     * Prices for a tbldomains row, or null when WHMCS prices its renewal some other way or not at all: a premium
     * domain (priced from the registrar's quote), an extension without a renewal price in the client's currency,
     * or a domain without an expiry date.
     */
    public static function forDomain(object $row): ?self
    {
        if (!empty($row->is_premium) || !class_exists(\WHMCS\Domain\Domain::class)) { return null; }
        $tld = explode('.', strtolower(trim((string) ($row->domain ?? ''))), 2)[1] ?? '';
        // As WHMCS does, a domain without an expiry date is renewed from its next due date.
        $expiry = self::date($row->expirydate ?? null) ?? self::date($row->nextduedate ?? null);
        if ($tld === '' || !$expiry) { return null; }

        $client = Capsule::table('tblclients')->where('id', (int) ($row->userid ?? 0))->first();
        $currencies = Capsule::table('tblcurrencies')->get()->keyBy(static fn ($c) => (int) $c->id);
        $default = $currencies->first(static fn ($c) => (int) $c->default === 1);
        $currency = $currencies->get((int) ($client->currency ?? 0)) ?? $default;
        $extension = Capsule::table('tbldomainpricing')->where('extension', '.' . $tld)->first();
        if (!$currency || !$extension) { return null; }

        // Domain prices keep the client group in tsetupfee: 0 is the standard price list, which a group's own replaces.
        $group = (int) ($client->groupid ?? 0);
        $lists = Capsule::table('tblpricing')->where('type', 'domainrenew')->where('relid', (int) $extension->id)
            ->where('currency', (int) $currency->id)->get();
        $list = $lists->first(static fn ($p) => $group > 0 && (int) $p->tsetupfee === $group)
            ?? $lists->first(static fn ($p) => (int) $p->tsetupfee === 0);
        $renewal = null;
        foreach ($list ? self::YEARS : [] as $column => $years) {
            $price = $list->$column ?? null;
            // -1 switches a period off; the renewal page offers the shortest period that is on.
            if (is_numeric($price) && (float) $price >= 0) { $renewal = [(float) $price, $years]; break; }
        }
        $terms = $renewal ? \WHMCS\Domain\Domain::find((int) ($row->id ?? 0)) : null;
        if (!$terms) { return null; }

        // Grace and redemption fees are kept in the default currency and charged in the client's.
        $from = $default ?? $currency;
        [$grace, $graceFee] = self::period($terms->gracePeriod ?? null, $terms->gracePeriodFee ?? null, $from, $currency);
        [$redemption, $redemptionFee] = self::period($terms->redemptionGracePeriod ?? null, $terms->redemptionGracePeriodFee ?? null,
            $from, $currency);
        return new self($tld, $renewal[0], $renewal[1], $expiry, $grace, $graceFee, $redemption, $redemptionFee, $currency);
    }

    /**
     * WHMCS's price for renewing on a day: the amount and the fees it includes, or null when WHMCS no longer offers
     * the renewal online. The expiry date itself still renews at the plain renewal price.
     *
     * @return array{amount: float, grace: float, redemption: float}|null
     */
    public function on(\DateTimeImmutable $day): ?array
    {
        $after = intdiv(self::midnight($day)->getTimestamp() - $this->expiry->getTimestamp(), 86400);
        if ($after <= 0) { return ['amount' => $this->renewal, 'grace' => 0.0, 'redemption' => 0.0]; }
        if ($after <= $this->grace) {
            return ['amount' => round($this->renewal + $this->graceFee, 2), 'grace' => $this->graceFee, 'redemption' => 0.0];
        }
        if ($this->redemption > 0 && $after <= $this->grace + $this->redemption) {
            return ['amount' => round($this->renewal + $this->graceFee + $this->redemptionFee, 2), 'grace' => $this->graceFee,
                'redemption' => $this->redemptionFee];
        }
        return null;
    }

    /** @return \DateTimeImmutable[] The days on which the price can change: grace, redemption and the end of both. */
    public function changes(): array
    {
        $days = array_unique([1, $this->grace + 1, $this->grace + $this->redemption + 1]);
        sort($days);
        return array_map(fn (int $n) => $this->expiry->modify('+' . $n . ' days'), $days);
    }

    /** An amount in the client's currency, as WHMCS prints it. Plain text: entities in a currency prefix are decoded. */
    public function format(float $amount): string
    {
        $text = null;
        if (function_exists('formatCurrency')) {
            try { $text = (string) formatCurrency($amount, (int) $this->currency->id); } catch (\Throwable $e) { $text = null; }
        }
        $text ??= ($this->currency->prefix ?? '') . self::number($amount, (int) ($this->currency->format ?? 1)) . ($this->currency->suffix ?? '');
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function currencyCode(): string
    {
        return (string) ($this->currency->code ?? '');
    }

    /** [days, fee in the client's currency]; a period that is off, or has a negative (switched off) fee, is [0, 0.0]. */
    private static function period($days, $fee, object $from, object $to): array
    {
        $days = is_numeric($days) ? (int) $days : 0;
        $fee = is_numeric($fee) ? (float) $fee : -1.0;
        if ($days <= 0 || $fee < 0) { return [0, 0.0]; }
        if ($fee > 0 && (int) $from->id !== (int) $to->id) {
            $fee = function_exists('convertCurrency') ? (float) convertCurrency($fee, (int) $from->id, (int) $to->id)
                : ((float) $from->rate > 0 ? round($fee / (float) $from->rate * (float) $to->rate, 2) : $fee);
        }
        return [$days, $fee];
    }

    /** WHMCS's currency formats: 1 = 1234.56, 2 = 1,234.56, 3 = 1.234,56, 4 = 1,234. */
    private static function number(float $amount, int $format): string
    {
        return match ($format) {
            2 => number_format($amount, 2, '.', ','),
            3 => number_format($amount, 2, ',', '.'),
            4 => number_format($amount, 0, '', ','),
            default => number_format($amount, 2, '.', ''),
        };
    }

    private static function date($value): ?\DateTimeImmutable
    {
        $value = is_string($value) ? substr(trim($value), 0, 10) : '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function midnight(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $day->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
    }
}
