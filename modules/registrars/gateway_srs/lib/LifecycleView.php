<?php
namespace WHMCS\Module\Registrar\gateway_srs;

use WHMCS\Database\Capsule;

/**
 * Domain lifecycle timeline for the WHMCS domain pages: where the domain is between registration and deletion,
 * whether it resolves in each stage and what renewing would take. A PHP port of the Gateway SRS portal's view
 * (portal3 webrar/components/ViewDomain/Lifecycle.tsx) over the same registry-api lifecycle endpoint.
 *
 * The timeline is an optional part of the page: anything that goes wrong draws nothing instead of an error.
 * Where the portal prints the registrar's cost, this view prints what the client pays in WHMCS (RenewalPrices):
 * the renewal price plus any grace or redemption fee, or that WHMCS no longer renews the domain online. Without
 * WHMCS prices (a premium domain, an unpriced extension) it describes the action instead of pricing it.
 *
 * The admin page also shows the account's own cost at Gateway SRS under each stage's price, from its current price
 * list (DNSAPI::tld_costs): the renewal while the domain can be renewed, the redeem price in redemption. A premium
 * domain has no cost line: its price is quoted per domain, not on the price list.
 */
final class LifecycleView
{
    private const ACTIVE = 'Active';
    private const RELEASED = 'Deleted / Released';
    /** Customer-facing names for the registry's stage aliases. Unknown aliases are shown as sent. */
    private const STAGE_LABELS = ['/redemption/i' => 'Redemption period', '/^expired$|grace/i' => 'Grace period',
        '/pending\s*delet/i' => 'Suspended'];
    /** WHMCS statuses for a domain that is not (or no longer) on this registrar account: no API call is made. */
    private const NOT_AT_REGISTRY = ['Pending', 'Pending Registration', 'Pending Transfer', 'Transferred Away', 'Fraud'];

    private static $clock;

    /** Test seam for the current time; never set from request parameters. */
    public static function setClock(?callable $clock): void { self::$clock = $clock; }

    /** Client-area domain details page (ClientAreaDomainDetailsOutput hook): the signed-in client's own domain only. */
    public static function client(int $domainId): string
    {
        return self::page($domainId, true);
    }

    /** Admin area: a row on the client's domain tab. Shown to every admin who can open the domain. */
    public static function admin(int $domainId): string
    {
        return self::page($domainId, false);
    }

    private static function page(int $domainId, bool $client): string
    {
        try {
            if ($domainId <= 0) { return ''; }
            $row = Capsule::table('tbldomains')->where('id', $domainId)->where('registrar', 'gateway_srs')->first();
            if (!$row || in_array((string) ($row->status ?? ''), self::NOT_AT_REGISTRY, true)) { return ''; }
            if ($client) {
                $viewer = (new \WHMCS\Authentication\CurrentUser())->client();
                if (!$viewer || (int) $viewer->id !== (int) $row->userid) { return ''; }
            }
            $settings = Module::settings();
            $name = strtolower(trim((string) $row->domain));
            if (!$settings || $name === '') { return ''; }
            $api = Module::api($settings);
            $response = $api->lifecycle($name);
            // "failed" is the registry's answer for a zone without a lifecycle configuration.
            if (($response['status'] ?? '') !== 'success' || !is_array($response['result'] ?? null)) { return ''; }
            $costs = [];
            if (!$client && empty($row->is_premium)) {
                try {
                    $costs = $api->tld_costs(explode('.', $name, 2)[1] ?? '');
                } catch (\Throwable $e) {
                    $costs = []; // The timeline without costs.
                }
            }
            try {
                $prices = RenewalPrices::forDomain($row);
            } catch (\Throwable $e) {
                $prices = null; // Unpriced rather than no timeline.
            }
            $model = self::model($response['result'], isset($row->registrationdate) ? (string) $row->registrationdate : null,
                self::$clock ? (int) (self::$clock)() : time(), $prices);
            if (!$model) { return ''; }
            return self::render($model, ['client' => $client,
                // WHMCS's own setting, shown on the same page. The module registers domains with registry auto-renew off.
                'autoRenew' => isset($row->donotrenew) ? !$row->donotrenew : null,
                'renewUrl' => $client ? self::renewUrl($name) : null, 'costs' => $costs]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** WHMCS's renewal page for one domain; it prices the renewal, including any grace or redemption fee. */
    private static function renewUrl(string $domain): string
    {
        return function_exists('routePath') ? (string) routePath('domain-renewal', $domain) : 'cart.php?gid=renewals';
    }

    /**
     * The timeline computed from the API's "result" object: one entry per stage, the stage the domain is in now
     * and how much of it has passed.
     *
     * @param string|null $created Registration date, for the leading Active stage. The API's stages start at expiry.
     * @param RenewalPrices|null $prices WHMCS's prices for the domain; each stage then gets the prices that apply in it.
     * @return array|null null when the response cannot be drawn.
     */
    public static function model(array $result, ?string $created, int $now, ?RenewalPrices $prices = null): ?array
    {
        $delete = self::date($result['deleteDate'] ?? null);
        $raw = $result['stages'] ?? null;
        if (!$delete || !is_array($raw) || !array_is_list($raw)) { return null; }
        $stages = [];
        foreach ($raw as $stage) {
            $name = is_array($stage) ? ($stage['name'] ?? null) : null;
            $start = is_array($stage) ? self::date($stage['startDate'] ?? null) : null;
            if (!is_string($name) || trim($name) === '' || !$start) { return null; }
            $stages[] = ['api' => $name, 'label' => self::label($name), 'registered' => false, 'start' => $start,
                'inZone' => is_bool($stage['inZone'] ?? null) ? $stage['inZone'] : null,
                'actions' => self::actions($stage['actionIfRenew'] ?? null)];
        }
        // A registered, unexpired domain is active and in the zone.
        $registered = self::date($created);
        if ($registered && $registered < ($stages[0]['start'] ?? $delete)) {
            array_unshift($stages, ['api' => self::ACTIVE, 'label' => self::ACTIVE, 'registered' => true, 'start' => $registered,
                'inZone' => true, 'actions' => ['renew']]);
        }
        if (!$stages) { return null; }
        // Each stage runs until the next one starts; the last runs until deletion.
        foreach (array_keys($stages) as $i) {
            $end = $stages[$i + 1]['start'] ?? $delete;
            if ($end < $stages[$i]['start']) { return null; }
            $stages[$i] += ['end' => $end, 'days' => self::days($stages[$i]['start'], $end)];
        }

        $today = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone('UTC'));
        $deleted = $today >= $delete;
        $current = self::current($stages, $result['currentExpirationStage'] ?? null, $deleted, $today);
        foreach ($stages as $i => $stage) {
            $past = $deleted || ($current >= 0 && $i < $current);
            $elapsed = $past ? 100.0 : 0.0;
            $length = $stage['end']->getTimestamp() - $stage['start']->getTimestamp();
            if (!$past && $i === $current && $length > 0) {
                $elapsed = max(0.0, min(($now - $stage['start']->getTimestamp()) / $length * 100, 100.0));
            }
            $stages[$i] += ['past' => $past, 'elapsed' => $elapsed,
                'charges' => $prices && !$past && self::action($stage['actions']) ? self::charges($stage, $prices, $today, $i === $current) : []];
        }
        $stage = $current >= 0 ? $stages[$current] : null;
        // The next stage in which the domain's zone status differs from today's.
        $change = null;
        foreach ($stage ? array_slice($stages, $current + 1) : [] as $later) {
            if ($later['inZone'] !== null && $later['inZone'] !== $stage['inZone']) { $change = $later; break; }
        }
        return ['stages' => $stages, 'current' => $current, 'deleted' => $deleted, 'delete' => $delete, 'today' => $today,
            'daysLeft' => $stage ? max(self::days($today, $stage['end']), 0) : 0, 'change' => $change, 'prices' => $prices,
            // Today's WHMCS price, when the registry still renews the domain today; null if WHMCS no longer does.
            'charge' => $prices && $stage && self::action($stage['actions']) ? $prices->on($today) : null];
    }

    /**
     * WHMCS's prices over one stage, from today for the current stage: [['from' => day, 'price' => on() result]], one
     * entry per change. A price that holds only on a stage's first day is dropped: it comes from WHMCS counting its
     * expiry date as the last registered day while the registry expires the domain on that date.
     */
    private static function charges(array $stage, RenewalPrices $prices, \DateTimeImmutable $today, bool $current): array
    {
        $from = ($current && $today > $stage['start'] ? $today : $stage['start'])->setTime(0, 0);
        $charges = [['from' => $from, 'price' => $prices->on($from)]];
        foreach ($prices->changes() as $day) {
            if ($day <= $from || $day >= $stage['end']) { continue; }
            $price = $prices->on($day);
            if ($price !== end($charges)['price']) { $charges[] = ['from' => $day, 'price' => $price]; }
        }
        if (!$current && count($charges) > 1 && self::days($charges[0]['from'], $charges[1]['from']) <= 1) { array_shift($charges); }
        return $charges;
    }

    /** Index of the stage the domain is in now, or -1 when it is deleted or outside every stage. */
    private static function current(array $stages, $reported, bool $deleted, \DateTimeImmutable $today): int
    {
        if ($deleted) { return -1; }
        // Trust the registry's view of the current stage when it gives one, otherwise go by dates.
        if (is_string($reported) && $reported !== '') {
            foreach ($stages as $i => $stage) {
                if (!$stage['registered'] && $stage['api'] === $reported) { return $i; }
            }
        }
        foreach ($stages as $i => $stage) {
            if ($today >= $stage['start'] && $today < $stage['end']) { return $i; }
        }
        return -1;
    }

    /** Headline and detail for the status block above the timeline, and the one action that applies today. */
    public static function summary(array $model, bool $client): array
    {
        if ($model['deleted']) {
            return ['inZone' => false, 'action' => null, 'headline' => self::RELEASED,
                'detail' => 'Deleted on ' . self::day($model['delete']) . '. The name is open for anyone to register.'];
        }
        $stage = $model['current'] >= 0 ? $model['stages'][$model['current']] : null;
        $action = $stage ? self::action($stage['actions']) : null;
        $prices = $model['prices'] ?? null;
        $charge = $model['charge'] ?? null;
        // The registry would still renew it, but WHMCS is past its grace and redemption periods for the extension.
        $offline = $prices && $action && !$charge;
        $past = $prices ? 'it is past the grace and redemption periods set for .' . $prices->tld . ' in Domain Pricing.' : '';
        if (!$stage || $stage['inZone'] === null) {
            return ['inZone' => null, 'action' => $action, 'headline' => 'Zone status unknown',
                'detail' => $stage ? 'Currently in ' . $stage['label'] . '.' : 'Today falls outside the known lifecycle dates.'];
        }
        $left = self::plural($model['daysLeft'], 'day') . ' left';
        if ($stage['inZone']) {
            $leaves = $model['change']
                ? 'Leaves the zone on ' . self::day($model['change']['start']) . ' (' . self::relative($model['change']['start'], $model['today'])
                    . ') unless renewed.'
                : 'Stays in the zone until deletion on ' . self::day($model['delete']) . '.';
            if ($offline) { $leaves .= $client ? ' It can no longer be renewed online: contact support.' : ' The client can no longer renew it online: ' . $past; }
            return ['inZone' => true, 'action' => $action, 'headline' => 'In zone — the domain resolves',
                'detail' => $stage['registered'] ? $leaves : $stage['label'] . ': ' . $left . '. ' . $leaves];
        }
        $fix = 'It will not resolve and can no longer be renewed.';
        if ($action === 'renew') {
            $fix = $charge ? 'Renew at ' . self::charge($prices, $charge) . ' to put it back in the zone.'
                : 'Renew at the standard price to put it back in the zone.';
        }
        if ($action === 'restore') {
            // A renewal sent during redemption restores the domain, so WHMCS's renewal page restores it at its price.
            $fix = $charge ? 'It can still be restored for ' . self::charge($prices, $charge) . '.'
                : 'It can still be restored, but a redemption fee applies. ' . ($client ? 'Contact support to restore it.' : 'Restore it in the Gateway SRS portal.');
        }
        if ($offline) {
            $fix = 'It can still be ' . ($action === 'restore' ? 'restored' : 'renewed') . ', but '
                . ($client ? 'not online: contact support.' : 'the client can no longer renew it online: ' . $past);
        }
        return ['inZone' => false, 'action' => $action, 'headline' => 'Out of zone — the domain does not resolve',
            'detail' => $stage['label'] . ' since ' . self::day($stage['start']) . ', ' . $left . '. ' . $fix];
    }

    /**
     * @param array $options client (bool), autoRenew (bool|null, WHMCS's setting), renewUrl (string|null), costs (the
     *     account's costs from DNSAPI::tld_costs; admin page only).
     */
    public static function render(array $model, array $options = []): string
    {
        $e = [Module::class, 'escape'];
        $client = !empty($options['client']);
        $costs = !$client && is_array($options['costs'] ?? null) && is_string($options['costs']['currency'] ?? null) ? $options['costs'] : [];
        $summary = self::summary($model, $client);
        $html = '<section class="gateway-srs-lifecycle" aria-label="Domain lifecycle">' . self::STYLE
            . ($client ? '<h4 class="gsl-title">Domain lifecycle</h4>' : '');
        $auto = $options['autoRenew'] ?? null;
        if (is_bool($auto) && !$model['deleted']) {
            $html .= '<p class="gsl-chip ' . ($auto ? 'gsl-in' : 'gsl-warn') . '" data-gsl="auto-renew">' . self::icon($auto ? 'check' : 'cross')
                . '<span>' . ($auto
                    ? 'Auto-renew is ON — a renewal invoice is issued before the expiry date and the domain is renewed once it is paid.'
                        . ' If it is not paid, the timeline below applies.'
                    : 'Auto-renew is OFF — this domain will follow the expiry timeline below unless renewed.') . '</span></p>';
        }
        // WHMCS's renewal page, priced as above; without prices only a plain renewal is offered there.
        $prices = $model['prices'] ?? null;
        $charge = $model['charge'] ?? null;
        $button = null;
        if ($summary['action'] && is_string($options['renewUrl'] ?? null) && $options['renewUrl'] !== '') {
            $button = $prices ? ($charge ? ucfirst($summary['action']) . ' at ' . self::amount($prices, $charge['amount']) : null)
                : ($summary['action'] === 'renew' ? 'Renew' : null);
        }
        $html .= '<div class="gsl-summary ' . self::zoneClass($summary['inZone']) . '" data-gsl="summary" data-in-zone="'
            . self::flag($summary['inZone']) . '">' . self::zoneIcon($summary['inZone'])
            . '<div class="gsl-summary-text"><p class="gsl-headline">' . $e($summary['headline']) . '</p><p class="gsl-detail">'
            . $e($summary['detail']) . '</p></div>'
            . ($button ? '<a class="btn btn-primary gsl-action" href="' . $e($options['renewUrl']) . '">' . $e($button) . '</a>' : '') . '</div>';

        $html .= '<div class="gsl-scroll"><ol class="gsl-timeline" style="--gsl-n:' . count($model['stages']) . '">';
        foreach ($model['stages'] as $i => $stage) {
            $current = $i === $model['current'];
            $percent = rtrim(rtrim(number_format($stage['elapsed'], 1, '.', ''), '0'), '.');
            $html .= '<li class="gsl-stage ' . self::zoneClass($stage['inZone']) . ($stage['past'] ? ' gsl-past' : '')
                . ($current ? ' gsl-current' : '') . '" data-gsl="stage" data-in-zone="' . self::flag($stage['inZone']) . '"'
                . ($current ? ' aria-current="step"' : '') . ' style="--gsl-p:' . $percent . '%">';
            if ($current) {
                // Centred on its marker, but kept inside the bar near either end.
                $html .= '<span class="gsl-today' . ($stage['elapsed'] < 8 ? ' gsl-today-start' : ($stage['elapsed'] > 92 ? ' gsl-today-end' : ''))
                    . '" data-gsl="today">Today</span>';
            }
            $about = $stage['registered'] ? 'The domain is registered and resolves.' : self::describe($stage);
            $starts = $stage['past'] || $current ? '' : ' title="Starts ' . $e(self::relative($stage['start'], $model['today'])) . '"';
            $html .= '<span class="gsl-bar" aria-hidden="true"></span><div class="gsl-body">'
                . self::name($stage['label'], $about)
                . '<p class="gsl-when"' . $starts . '>' . self::duration($stage['days']) . ' · from ' . self::day($stage['start']) . '</p>'
                . ($current && !$stage['registered'] ? '<p class="gsl-left" data-gsl="days-left">' . self::plural($model['daysLeft'], 'day') . ' left</p>' : '')
                . '<p class="gsl-zone">' . self::zoneIcon($stage['inZone']) . '<span>' . self::zoneLabel($stage['inZone']) . '</span></p>'
                . ($stage['past'] ? '' : self::cost($stage, $prices) . self::ourCost($stage, $costs, $prices))
                . '</div></li>';
        }
        return $html . '<li class="gsl-end' . ($model['deleted'] ? ' gsl-out gsl-current' : '') . '" data-gsl="deletion"'
            . ($model['deleted'] ? ' aria-current="step"' : '') . '><span class="gsl-dot" aria-hidden="true"></span><div class="gsl-body">'
            . self::name(self::RELEASED, 'The domain is deleted and the name is open for anyone to register.') . '<p class="gsl-when">' . self::day($model['delete']) . '</p></div></li></ol></div>'
            . ($prices && !$client && !$model['deleted'] ? '<p class="gsl-note" data-gsl="price-note">Prices are what the client pays in WHMCS'
                . ($prices->currencyCode() !== '' ? ', in ' . $e($prices->currencyCode()) : '') . '.</p>' : '')
            . ($costs && !$model['deleted'] ? '<p class="gsl-note" data-gsl="cost-note">Gateway SRS costs are the renewal and redemption'
                . ' prices on your current Gateway SRS price list, in ' . $e($costs['currency']) . '.</p>' : '')
            . '</section>';
    }

    private static function label(string $name): string
    {
        foreach (self::STAGE_LABELS as $pattern => $label) {
            if (preg_match($pattern, trim($name))) { return $label; }
        }
        return trim($name);
    }

    /**
     * The WHMCS grace and redemption grace periods, in whole days, that match a zone's expiry stages. WHMCS counts
     * whole days after the expiry date, itself a registered day; the registry counts from the moment of expiry. So
     * the grace period is the renewable stages less one day, and the redemption grace period (which WHMCS starts
     * when the grace period ends) the restore stages after them. They end at a stage that can't be renewed or
     * restored, or at a renewal after a restore, so WHMCS never offers a plain renewal when the registry would
     * charge a restore, or a restore after the registry has deleted the domain. Null when a stage's length can't
     * be read.
     *
     * @param array $stages a zone lifecycle's expirationLifecycle (timeTillNext in days, actionIfRenew)
     * @return array{grace: int, redemption: int}|null
     */
    public static function periods(array $stages): ?array
    {
        if (!$stages) { return null; }
        $days = ['renew' => 0.0, 'restore' => 0.0];
        $phase = 'renew';
        foreach ($stages as $stage) {
            $action = is_array($stage) ? self::action(self::actions($stage['actionIfRenew'] ?? null)) : null;
            if ($action === 'restore') { $phase = 'restore'; }
            elseif ($action !== 'renew' || $phase === 'restore') { break; }
            if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:days?)?\s*$/i', (string) ($stage['timeTillNext'] ?? ''), $m)) { return null; }
            $days[$phase] += (float) $m[1];
        }
        return ['grace' => max(0, (int) floor($days['renew']) - 1), 'redemption' => (int) floor($days['restore'])];
    }

    /**
     * Normalises actionIfRenew (a list, or a comma-separated string) into the actions shown.
     * The registry calls an EPP restore both "restore" and "redeem"; it is always shown as "Restore".
     *
     * @return string[]
     */
    private static function actions($value): array
    {
        $actions = [];
        foreach (is_string($value) ? explode(',', $value) : (is_array($value) ? $value : []) as $action) {
            $action = is_string($action) ? strtolower(trim($action)) : '';
            if ($action === 'renew') { $actions['renew'] = 'renew'; }
            if ($action === 'restore' || $action === 'redeem') { $actions['restore'] = 'restore'; }
        }
        return array_values($actions);
    }

    /** The single action offered in a stage: a restore (which includes the renewal) wins over a plain renew. */
    private static function action(array $actions): ?string
    {
        if (in_array('restore', $actions, true)) { return 'restore'; }
        return in_array('renew', $actions, true) ? 'renew' : null;
    }

    /** A stage's price line: WHMCS's price and the fees in it, one line per change; or the action when unpriced. */
    private static function cost(array $stage, ?RenewalPrices $prices): string
    {
        $action = self::action($stage['actions']);
        if (!$prices || !$action) {
            return '<p class="gsl-cost" data-gsl="cost">' . ['restore' => 'Restore — redemption fee applies', 'renew' => 'Renew at the standard price',
                '' => 'Cannot be renewed'][(string) $action] . '</p>';
        }
        $html = '';
        foreach ($stage['charges'] as $n => $charge) {
            $price = $charge['price'];
            $text = $price ? ($n === 0 ? ucfirst($action) . ' at ' : '') . self::amount($prices, $price['amount']) : 'Not renewable online';
            $fees = $price ? self::fees($prices, $price) : '';
            $html .= '<span class="gsl-price">' . Module::escape($text . ($n === 0 ? '' : ' from ' . self::day($charge['from']))) . '</span>'
                . ($fees !== '' ? '<span class="gsl-fee">' . Module::escape($fees) . '</span>' : '');
        }
        return '<p class="gsl-cost" data-gsl="cost">' . $html . '</p>';
    }

    /**
     * The account's cost at Gateway SRS for a stage (admin page): the renewal, for as many years as the WHMCS price
     * covers, or in redemption the redeem price. '' when the price list doesn't price the stage's action.
     */
    private static function ourCost(array $stage, array $costs, ?RenewalPrices $prices): string
    {
        $action = self::action($stage['actions']);
        $amount = $costs ? ['renew' => $costs['renew'] ?? null, 'restore' => $costs['redeem'] ?? null][(string) $action] ?? null : null;
        if ($amount === null) { return ''; }
        $years = $action === 'renew' && $prices && $prices->years > 1 ? $prices->years : 1;
        return '<p class="gsl-our-cost" data-gsl="our-cost">' . Module::escape('Gateway SRS cost: '
            . number_format($amount * $years, 2, '.', ',') . ' ' . $costs['currency'] . ($years > 1 ? ' for ' . $years . ' years' : '')) . '</p>';
    }

    /** A renewal amount, with its period when that is longer than a year. */
    private static function amount(RenewalPrices $prices, float $amount): string
    {
        return $prices->format($amount) . ($prices->years > 1 ? ' for ' . $prices->years . ' years' : '');
    }

    /** "incl. R50.00 grace fee and R500.00 redemption fee", or '' when the price has no fees. */
    private static function fees(RenewalPrices $prices, array $price): string
    {
        $fees = [];
        if ($price['grace'] > 0) { $fees[] = $prices->format($price['grace']) . ' grace fee'; }
        if ($price['redemption'] > 0) { $fees[] = $prices->format($price['redemption']) . ' redemption fee'; }
        return $fees ? 'incl. ' . implode(' and ', $fees) : '';
    }

    /** "R600.00 (incl. R450.00 redemption fee)". */
    private static function charge(RenewalPrices $prices, array $price): string
    {
        $fees = self::fees($prices, $price);
        return self::amount($prices, $price['amount']) . ($fees !== '' ? ' (' . $fees . ')' : '');
    }

    private static function describe(array $stage): string
    {
        $zone = 'Zone status is unknown.';
        if ($stage['inZone'] !== null) {
            $zone = $stage['inZone'] ? 'The domain stays in the zone and resolves.' : 'The domain is out of the zone and does not resolve.';
        }
        return $zone . ' ' . ['renew' => 'It can still be renewed.',
            'restore' => 'It can be restored, but a redemption fee applies on top of the renewal.',
            '' => 'It can no longer be renewed.'][(string) self::action($stage['actions'])];
    }

    private static function zoneLabel(?bool $inZone): string
    {
        return $inZone === null ? 'Zone status unknown' : ($inZone ? 'In zone' : 'Out of zone');
    }

    private static function zoneClass(?bool $inZone): string
    {
        return $inZone === null ? 'gsl-unknown' : ($inZone ? 'gsl-in' : 'gsl-out');
    }

    private static function flag(?bool $inZone): string
    {
        return $inZone === null ? 'null' : ($inZone ? 'true' : 'false');
    }

    private static function zoneIcon(?bool $inZone): string
    {
        return self::icon($inZone === null ? 'unknown' : ($inZone ? 'check' : 'cross'));
    }

    private const ICONS = [
        'check' => 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z',
        'cross' => 'M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41'
            . ' 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z',
        'unknown' => 'M11 18h2v-2h-2v2zm1-16C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8'
            . ' 3.59 8 8-3.59 8-8 8zm0-14c-2.21 0-4 1.79-4 4h2c0-1.1.9-2 2-2s2 .9 2 2c0 2-3 1.75-3 5h2c0-2.25 3-2.5 3-5 0-2.21-1.79-4-4-4z',
        'info' => 'M11 7h2v2h-2zm0 4h2v6h-2zm1-9C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8'
            . ' 3.59 8 8-3.59 8-8 8z',
    ];

    private static function icon(string $name): string
    {
        return '<svg class="gsl-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . self::ICONS[$name] . '"/></svg>';
    }

    /** Hover text for a stage. It repeats what the stage's own lines say, so nothing is lost without a pointer. */
    /** A stage's name with its explanation; the last word carries the icon so the icon never wraps onto a line of its own. */
    private static function name(string $label, string $about): string
    {
        $cut = strrpos($label, ' ');
        $info = '<span class="gsl-info" role="img" aria-label="' . Module::escape('About ' . $label . ': ' . $about) . '" title="'
            . Module::escape($about) . '">' . self::icon('info') . '</span>';
        return '<p class="gsl-name">' . Module::escape($cut === false ? '' : substr($label, 0, $cut + 1)) . '<span class="gsl-last">'
            . Module::escape($cut === false ? $label : substr($label, $cut + 1)) . $info . '</span></p>';
    }

    /**
     * registry-api sends Python's str(datetime), "2027-01-02 00:00:00+00:00"; ISO 8601 and bare dates (WHMCS's
     * registration date) are accepted too. Anything else, including 0000-00-00, is no date.
     */
    private static function date($value): ?\DateTimeImmutable
    {
        if (!is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $value)) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            return null;
        }
        // PHP rolls an impossible date (2027-02-31, 0000-00-00) over instead of rejecting it.
        return $date->format('Y-m-d') === substr($value, 0, 10) ? $date->setTimezone(new \DateTimeZone('UTC')) : null;
    }

    /** Whole calendar days (UTC) from one date to another. */
    private static function days(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return intdiv($to->setTime(0, 0)->getTimestamp() - $from->setTime(0, 0)->getTimestamp(), 86400);
    }

    /** "2 Jan 2027": unambiguous whatever date format the WHMCS installation uses. */
    private static function day(\DateTimeImmutable $date): string
    {
        return $date->format('j M Y');
    }

    private static function plural(int $count, string $unit): string
    {
        return $count . ' ' . $unit . ($count === 1 ? '' : 's');
    }

    /** A span of days in the most readable unit: days under 90, months under a year, then years. */
    public static function duration(int $days): string
    {
        $days = abs($days);
        if ($days < 90) { return self::plural($days, 'day'); }
        if ($days < 365) { return self::plural((int) round($days / 30.44), 'month'); }
        return self::plural((int) round($days / 365.25), 'year');
    }

    /** "today", "tomorrow", "in 12 days", "in 4 months", "yesterday", "3 days ago". */
    private static function relative(\DateTimeImmutable $date, \DateTimeImmutable $today): string
    {
        $days = self::days($today, $date);
        if (abs($days) <= 1) { return ['yesterday', 'today', 'tomorrow'][$days + 1]; }
        return $days > 0 ? 'in ' . self::duration($days) : self::duration($days) . ' ago';
    }

    /**
     * Self-contained styles: the view sits inside any client theme (Bootstrap 3, 4 or 5) and the admin area, so it
     * inherits their font and text colour and only sets its own layout and zone colours. Every rule is scoped to the
     * root class. Narrow containers stack the stages instead of scrolling sideways.
     */
    private const STYLE = '<style>'
        . '.gateway-srs-lifecycle{container:gsl/inline-size;margin:16px 0;padding:16px 20px;border:1px solid rgba(128,128,128,.35);'
        . 'border-radius:8px;text-align:left;line-height:1.45}'
        . '.gateway-srs-lifecycle p{margin:0}'
        . '.gateway-srs-lifecycle .gsl-in{--gsl-c:#2e7d32;--gsl-m:rgba(46,125,50,.25)}'
        . '.gateway-srs-lifecycle .gsl-out{--gsl-c:#d32f2f;--gsl-m:rgba(211,47,47,.25)}'
        . '.gateway-srs-lifecycle .gsl-unknown{--gsl-c:#8a9099;--gsl-m:rgba(138,144,153,.3)}'
        . '.gateway-srs-lifecycle .gsl-warn{--gsl-c:#b45309}'
        . '.gateway-srs-lifecycle .gsl-title{margin:0 0 12px;font-size:1.1em;font-weight:600}'
        . '.gateway-srs-lifecycle .gsl-icon{flex:none;width:1.25em;height:1.25em;fill:var(--gsl-c)}'
        . '.gateway-srs-lifecycle .gsl-chip{display:inline-flex;align-items:center;gap:6px;margin:0 0 16px;padding:5px 12px;'
        . 'border:1px solid var(--gsl-c);border-radius:16px;color:var(--gsl-c);font-size:.875em}'
        . '.gateway-srs-lifecycle .gsl-summary{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin-bottom:8px}'
        . '.gateway-srs-lifecycle .gsl-summary>.gsl-icon{width:2.4em;height:2.4em}'
        . '.gateway-srs-lifecycle .gsl-summary-text{flex:1 1 180px;min-width:0}'
        . '.gateway-srs-lifecycle .gsl-headline{font-size:1.15em;font-weight:600;color:var(--gsl-c)}'
        . '.gateway-srs-lifecycle .gsl-unknown .gsl-headline{color:inherit}'
        . '.gateway-srs-lifecycle .gsl-detail{opacity:.8}'
        . '.gateway-srs-lifecycle .gsl-action{flex:none}'
        . '.gateway-srs-lifecycle .gsl-scroll{overflow-x:auto}'
        . '.gateway-srs-lifecycle .gsl-timeline{display:flex;gap:6px;margin:0;padding:0;list-style:none;'
        . 'min-width:calc(var(--gsl-n,4)*118px + 150px)}'
        . '.gateway-srs-lifecycle .gsl-stage{position:relative;flex:1 1 0;min-width:0;margin:0;padding:22px 0 0}'
        . '.gateway-srs-lifecycle .gsl-end{flex:none;width:150px;margin:0;padding:22px 0 0}'
        . '.gateway-srs-lifecycle .gsl-bar{display:block;height:8px;border-radius:4px;'
        . 'background:linear-gradient(to right,var(--gsl-c) var(--gsl-p,0%),var(--gsl-m) var(--gsl-p,0%))}'
        . '.gateway-srs-lifecycle .gsl-dot{display:block;width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4}'
        . '.gateway-srs-lifecycle .gsl-end.gsl-out .gsl-dot{background:var(--gsl-c);opacity:1}'
        . '.gateway-srs-lifecycle .gsl-today{position:absolute;top:4px;left:var(--gsl-p,0%);transform:translateX(-50%);font-size:.7em;'
        . 'font-weight:700;line-height:1;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;opacity:.75}'
        . '.gateway-srs-lifecycle .gsl-today-start{transform:none}'
        . '.gateway-srs-lifecycle .gsl-today-end{transform:translateX(-100%)}'
        . '.gateway-srs-lifecycle .gsl-body{margin-top:10px;padding-right:10px;font-size:.875em}'
        . '.gateway-srs-lifecycle .gsl-past .gsl-body{opacity:.6}'
        . '.gateway-srs-lifecycle .gsl-name{font-size:1.1em;font-weight:600;opacity:.8}'
        . '.gateway-srs-lifecycle .gsl-current .gsl-name{opacity:1}'
        . '.gateway-srs-lifecycle .gsl-last{white-space:nowrap}'
        . '.gateway-srs-lifecycle .gsl-info{display:inline-flex;margin-left:4px;vertical-align:-.15em;cursor:help;opacity:.55}'
        . '.gateway-srs-lifecycle .gsl-info .gsl-icon{width:1.1em;height:1.1em;fill:currentColor}'
        . '.gateway-srs-lifecycle .gsl-when,.gateway-srs-lifecycle .gsl-cost{opacity:.75}'
        . '.gateway-srs-lifecycle .gsl-left{font-weight:600}'
        . '.gateway-srs-lifecycle .gsl-price,.gateway-srs-lifecycle .gsl-fee{display:block}'
        . '.gateway-srs-lifecycle .gsl-fee{font-size:.9em}'
        . '.gateway-srs-lifecycle .gsl-our-cost{margin-top:2px;font-size:.9em;font-style:italic;opacity:.75}'
        . '.gateway-srs-lifecycle .gsl-note{margin-top:12px;font-size:.8em;opacity:.7}'
        . '.gateway-srs-lifecycle .gsl-zone{display:flex;align-items:center;gap:4px}'
        . '.gateway-srs-lifecycle .gsl-zone .gsl-icon{width:1.15em;height:1.15em}'
        . '@container gsl (max-width:639px){'
        . '.gateway-srs-lifecycle .gsl-timeline{flex-direction:column;gap:2px;min-width:0}'
        . '.gateway-srs-lifecycle .gsl-end{width:auto}'
        . '.gateway-srs-lifecycle .gsl-body{padding-right:0}}'
        . '</style>';
}
