<?php
namespace WHMCS\Module\Registrar\gateway_srs;

final class Module
{
    /** Gateway SRS accounts, balances and premium quotes operate in USD; operators are not asked for a currency. */
    public const CURRENCY = 'USD';

    private static $apiFactory;

    public static function api(array $params): DNSAPI
    {
        return self::$apiFactory ? (self::$apiFactory)($params) : new DNSAPI($params);
    }

    /** Dependency injection for consumers and offline integration tests; never set from request parameters. */
    public static function setApiFactory(?callable $factory): void { self::$apiFactory = $factory; }

    private static $expiryReader;

    /** Test seam for the WHMCS expiry lookup; never set from request parameters. */
    public static function setExpiryReader(?callable $reader): void { self::$expiryReader = $reader; }

    /** The expiry date WHMCS holds for a domain (Y-m-d), or null when the domain ID is unknown. */
    public static function whmcsExpiry(int $domainId): ?string
    {
        if ($domainId <= 0) { return null; }
        if (self::$expiryReader) { return (self::$expiryReader)($domainId); }
        $value = \WHMCS\Database\Capsule::table('tbldomains')->where('id', $domainId)->value('expirydate');
        return $value === null ? null : (string) $value;
    }

    private static $redirector;

    /** Test seam for redirects; never set from request parameters. */
    public static function setRedirector(?callable $redirector): void { self::$redirector = $redirector; }

    /** Send the browser to a relative client-area URL and end the request (303 so a refresh cannot re-POST). */
    public static function redirect(string $url): void
    {
        if (self::$redirector) { (self::$redirector)($url); return; }
        header('Location: ' . $url, true, 303);
        exit;
    }

    public static function version(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__) . '/version.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function settings(): array
    {
        $module = new \WHMCS\Module\Registrar();
        if (!$module->isActive('gateway_srs') || !$module->load('gateway_srs')) {
            return [];
        }
        return $module->getSettings();
    }

    public static function canManage(): bool
    {
        $admin = (new \WHMCS\Authentication\CurrentUser())->admin();
        return $admin && $admin->hasPermission('Configure Domain Registrars');
    }

    public static function monitor(): Monitor
    {
        return new Monitor(new RuntimeState(), new ReleaseClient(), static function (array $settings) {
            self::api($settings)->validateConnection();
        }, static function (array $status, string $environment): bool {
            if (($status['kind'] ?? '') === 'login') {
                $body = self::escape($status['message'])
                    . '<br>Correct the login in Configuration &gt; System Settings &gt; Domain Registrars &gt; Gateway SRS,'
                    . ' or switch to a portal-issued JWT (required when the account uses two-factor authentication).'
                    . '<br>After it works again, check the WHMCS Activity Log for failed domain orders and renewals and process them.';
                $result = localAPI('SendAdminEmail', ['customsubject' => 'URGENT: Gateway SRS login rejected (' . strtoupper($environment) . ')',
                    'custommessage' => $body, 'type' => 'system']);
                return ($result['result'] ?? '') === 'success';
            }
            $urgent = $status['level'] !== 'warning';
            $subject = ($urgent ? 'URGENT: ' : '') . 'Gateway SRS JWT: ' . $status['level'] . ' (' . strtoupper($environment) . ')';
            $body = self::escape($status['message']);
            if ($status['expiry']) {
                $body .= '<br>Expiry: ' . gmdate('Y-m-d H:i:s', $status['expiry']) . ' UTC.';
            }
            $body .= '<br>Replace the token in Configuration &gt; System Settings &gt; Domain Registrars &gt; Gateway SRS.'
                . '<br>Portal token reroll invalidates the old token immediately. Update every installation using that token.';
            $result = localAPI('SendAdminEmail', ['customsubject' => $subject, 'custommessage' => $body, 'type' => 'system']);
            return ($result['result'] ?? '') === 'success';
        }, self::balanceMonitor());
    }

    public static function balanceMonitor(): BalanceMonitor
    {
        return new BalanceMonitor(new RuntimeState(), static fn (array $settings) => self::api($settings)->balances(),
            static function (array $status, string $environment): bool {
                $recovered = !empty($status['recovered']);
                $subject = ($status['level'] === 'critical' ? 'URGENT: ' : '') . 'Gateway SRS funds: '
                    . ($recovered ? 'recovered' : $status['level']) . ' (' . strtoupper($environment) . ')';
                $body = self::escape($status['message']);
                if (isset($status['available'])) {
                    $body .= '<br>Available credit: ' . self::escape($status['available'] . ' ' . $status['currency'])
                        . '. Checked ' . gmdate('Y-m-d H:i:s', $status['checked_at']) . ' UTC.';
                }
                $body .= '<br>Open Gateway SRS Manager to check the account balance. Alert thresholds are configured under Domain Registrars &gt; Gateway SRS.';
                $result = localAPI('SendAdminEmail', ['customsubject' => $subject, 'custommessage' => $body, 'type' => 'system']);
                return ($result['result'] ?? '') === 'success';
            });
    }

    /** Canonical WHMCS version, or '' when the application is not available (CLI tooling, tests). */
    public static function whmcsVersion(): string
    {
        try {
            return class_exists('\App') ? InstallationReport::cleanVersion(\App::getVersion()->getCanonical()) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function installationReport(): InstallationReport
    {
        return new InstallationReport(new RuntimeState(),
            static function (array $settings, array $payload): void { self::api($settings)->reportInstallation($payload); },
            static fn (): string => self::whmcsVersion(),
            static function (?string $id = null): ?string {
                if ($id !== null) {
                    \WHMCS\Config\Setting::setValue(InstallationReport::SETTING, $id);
                    return $id;
                }
                return (string) \WHMCS\Config\Setting::getValue(InstallationReport::SETTING) ?: null;
            });
    }

    /**
     * Silent best-effort: the installation report must never change the cron run or settings save that triggered it,
     * and its failures (the endpoint may not be deployed yet) are only logged when Debug is on.
     */
    public static function reportInstallation(array $settings): void
    {
        try { self::installationReport()->run($settings); }
        catch (\Throwable $e) {
            if (!empty($settings['debug'])) { SafeLog::write('Installation report unavailable', ['event' => 'installation_report_error']); }
        }
    }

    /**
     * Error text for Sync and TransferSync. WHMCS's domain sync cron treats an error that starts with "cURL" as a
     * connection failure: it reports it once and skips the registrar's remaining domains in that run instead of
     * waiting for a timeout on each of them.
     */
    public static function syncError(\Throwable $e): string
    {
        return ($e instanceof RestAPIException && $e->transportCause() !== null ? 'cURL error: ' : '') . $e->getMessage();
    }

    /**
     * The "Sync grace and redemption periods" setting, run when the settings are saved and by the daily cron.
     * Best-effort: a failure leaves the periods as they are and is logged only with Debug on.
     */
    public static function syncLifecyclePeriods(array $settings): void
    {
        if (empty($settings['Lifecycle_Periods'])) { return; }
        try { LifecyclePeriods::sync(static fn () => self::api($settings)); }
        catch (\Throwable $e) {
            if (!empty($settings['debug'])) { SafeLog::write('Grace and redemption period sync failed', ['event' => 'lifecycle_periods_error']); }
        }
    }

    /** WHMCS Activity Log (Configuration > System Logs). Unlike the Module Log it is always on. Never pass secrets. */
    public static function activity(string $line): void
    {
        if (function_exists('logActivity')) { logActivity($line); }
    }

    public static function apiHealth(): ApiHealth
    {
        return new ApiHealth(new RuntimeState(), static function (array $incident, string $environment): bool {
            [$subject, $body] = self::apiHealthEmail($incident, $environment);
            $result = localAPI('SendAdminEmail', ['customsubject' => $subject, 'custommessage' => $body, 'type' => 'system']);
            return ($result['result'] ?? '') === 'success';
        }, [self::class, 'activity']);
    }

    /** Best-effort: health tracking must never change the result of the API request that reported it. */
    public static function apiFailure(string $environment, string $cause): void
    {
        try { self::apiHealth()->failure($environment, $cause); }
        catch (\Throwable $e) { SafeLog::write('API health tracking unavailable', ['event' => 'api_health_error']); }
    }

    public static function apiReachable(string $environment): void
    {
        if (ApiHealth::settled($environment)) { return; }
        try { self::apiHealth()->reachable($environment); }
        catch (\Throwable $e) { SafeLog::write('API health tracking unavailable', ['event' => 'api_health_error']); }
    }

    /** @return array{0: string, 1: string} Subject and HTML body of the outage or recovery email. */
    public static function apiHealthEmail(array $incident, string $environment): array
    {
        $label = self::escape(RegistryWatch::label($environment));
        $since = gmdate('Y-m-d H:i', (int) $incident['since']) . ' UTC';
        $count = (int) ($incident['failures'] ?? 0);
        $requests = $count . ' request' . ($count === 1 ? '' : 's');
        $check = 'Registrations, renewals and transfers attempted in that period did not reach the registry, or their outcome'
            . ' is unknown. Check the WHMCS Activity Log for failed domain orders and renewals from that period and process them.';
        if (!empty($incident['recovered_at'])) {
            return ['Gateway SRS API reachable again (' . strtoupper($environment) . ')',
                'WHMCS can reach the Gateway SRS API in the ' . $label . ' environment again. It was unreachable from ' . $since
                . ' to ' . gmdate('Y-m-d H:i', (int) $incident['recovered_at']) . ' UTC; ' . $requests . ' failed.<br><br>' . $check];
        }
        return ['URGENT: Gateway SRS API unreachable (' . strtoupper($environment) . ')',
            'WHMCS has not been able to reach the Gateway SRS API in the ' . $label . ' environment since ' . $since . ': '
            . self::escape(DNSAPI::transportCauseText((string) ($incident['cause'] ?? ''))) . '. ' . ucfirst($requests) . ' failed.<br><br>'
            . $check . '<br><br>Check that this server can resolve and reach ' . self::escape(DNSAPI::HOSTS[$environment] ?? DNSAPI::HOSTS['live'])
            . ' on port 443 (DNS, firewall, CA certificates). You will get one more email when the connection works again.'];
    }

    public static function apiHealthNotice(array $settings): string
    {
        $environment = RegistryWatch::environment($settings);
        try { $incident = self::apiHealth()->incident($environment); }
        catch (\Throwable $e) { SafeLog::write('API health tracking unavailable', ['event' => 'api_health_error']); return ''; }
        if (!ApiHealth::sustained($incident)) { return ''; }
        return '<div class="alert alert-danger"><strong>Gateway SRS:</strong> WHMCS has not been able to reach the Gateway SRS API in the '
            . self::escape(RegistryWatch::label($environment)) . ' environment since ' . gmdate('Y-m-d H:i', (int) $incident['since']) . ' UTC: '
            . self::escape(DNSAPI::transportCauseText((string) ($incident['cause'] ?? ''))) . '. Registrations, renewals and transfers are not'
            . ' reaching the registry. Check this server\'s DNS, firewall and CA certificates.</div>';
    }

    public static function renewalWatch(): RenewalWatch
    {
        $apis = [];
        return new RenewalWatch(new RuntimeState(), static function (string $paidSince, string $expiryUpTo, int $limit): array {
            // tblinvoiceitems.type "Domain" is a renewal; registrations and transfers are "DomainRegister" and "DomainTransfer".
            $rows = \WHMCS\Database\Capsule::table('tbldomains')
                ->join('tblinvoiceitems', 'tblinvoiceitems.relid', '=', 'tbldomains.id')
                ->join('tblinvoices', 'tblinvoices.id', '=', 'tblinvoiceitems.invoiceid')
                ->where('tblinvoiceitems.type', 'Domain')
                ->where('tblinvoices.status', 'Paid')
                ->where('tblinvoices.datepaid', '>=', $paidSince)
                ->where('tbldomains.registrar', 'gateway_srs')
                ->whereIn('tbldomains.status', ['Active', 'Grace', 'Redemption', 'Expired'])
                ->where('tbldomains.expirydate', '>', '1970-01-01')
                ->where('tbldomains.expirydate', '<=', $expiryUpTo)
                ->orderBy('tbldomains.expirydate')->orderBy('tbldomains.id')->orderBy('tblinvoices.datepaid', 'desc')
                ->limit($limit * 4)
                ->get(['tbldomains.id', 'tbldomains.domain', 'tbldomains.userid', 'tblinvoices.id as invoice_id', 'tblinvoices.datepaid']);
            $found = [];
            foreach ($rows as $row) {
                // One row per domain: its most recently paid renewal invoice.
                if (isset($found[(int) $row->id]) || count($found) >= $limit) { continue; }
                $found[(int) $row->id] = ['domain_id' => (int) $row->id, 'domain' => (string) $row->domain, 'userid' => (int) $row->userid,
                    'invoice_id' => (int) $row->invoice_id, 'paid_at' => (string) $row->datepaid];
            }
            return array_values($found);
        }, static function (array $settings, string $domain) use (&$apis): ?array {
            $api = $apis[0] ?? ($apis[0] = self::api($settings));
            try {
                $info = $api->view_domain($domain);
            } catch (RestAPIException $e) {
                if ($e->getCode() === 404) { return null; }
                throw $e;
            }
            return ['expiry' => Lifecycle::expiry($info), 'codes' => Lifecycle::codes($info)];
        });
    }

    /** Daily cron: one digest email of paid domains the registry still shows as unrenewed. */
    public static function notifyUnrenewed(array $settings): int
    {
        return self::renewalWatch()->run($settings, static function (array $entries, string $environment, int $total): bool {
            foreach ($entries as $entry) {
                self::activity('Gateway SRS: ' . $entry['domain'] . ' has a paid renewal invoice (#' . (int) $entry['invoice_id']
                    . ') but is not renewed at the registry: registry expiry ' . gmdate('Y-m-d', (int) $entry['registry_expiry']) . '.');
            }
            [$subject, $body] = self::renewalDigest($entries, $environment, $total);
            $result = localAPI('SendAdminEmail', ['customsubject' => $subject, 'custommessage' => $body, 'type' => 'system']);
            return ($result['result'] ?? '') === 'success';
        });
    }

    /** @return array{0: string, 1: string} Subject and HTML body of the paid-but-unrenewed digest. */
    public static function renewalDigest(array $entries, string $environment, int $total): array
    {
        $count = count($entries);
        $plural = $count !== 1;
        $subject = 'URGENT: Gateway SRS: ' . $count . ' paid domain' . ($plural ? 's' : '') . ' not renewed at the registry (' . strtoupper($environment) . ')';
        $body = ($plural ? 'These domains have' : 'This domain has') . ' a paid renewal invoice in WHMCS, but the registry ('
            . self::escape(RegistryWatch::label($environment)) . ' environment) still shows ' . ($plural ? 'them' : 'it')
            . ' as expired or about to expire. No renewal has reached the registry.<br><br>'
            . '<table border="1" cellpadding="4" cellspacing="0"><tr><th>Domain</th><th>WHMCS domain ID</th><th>Client ID</th>'
            . '<th>Invoice</th><th>Paid</th><th>Registry expiry (UTC)</th><th>State</th></tr>';
        foreach (array_slice($entries, 0, RenewalWatch::DIGEST_LIMIT) as $entry) {
            $body .= '<tr><td>' . self::escape($entry['domain']) . '</td><td>' . (int) $entry['domain_id'] . '</td><td>' . (int) $entry['userid']
                . '</td><td>#' . (int) $entry['invoice_id'] . '</td><td>' . self::escape(substr((string) $entry['paid_at'], 0, 10)) . '</td><td>'
                . gmdate('Y-m-d', (int) $entry['registry_expiry']) . '</td><td>' . RenewalWatch::due((int) $entry['registry_expiry'])
                . (!empty($entry['pending_delete']) ? ', pending deletion' : '') . '</td></tr>';
        }
        $body .= '</table>';
        if ($count > RenewalWatch::DIGEST_LIMIT) { $body .= '<br>And ' . ($count - RenewalWatch::DIGEST_LIMIT) . ' more.'; }
        $earlier = $total - $count;
        if ($earlier > 0) { $body .= '<br>' . $earlier . ' previously reported domain' . ($earlier === 1 ? ' is' : 's are') . ' still not renewed.'; }
        $body .= '<br><br>Open each domain in WHMCS and use <strong>Registrar Commands &gt; Renew</strong>, or renew it in the Gateway SRS portal.'
            . ' A domain left unrenewed after expiry is deleted by the registry and can then be registered by someone else.'
            . '<br>Likely causes: automatic renewal on payment is switched off; the invoice was paid after the domain expired;'
            . ' or the renewal failed (see the WHMCS Activity Log).'
            . '<br>You will not be emailed about these domains again. They stay in the admin-area notice until they are renewed.';
        return [$subject, $body];
    }

    public static function renewalNotice(array $settings): string
    {
        try { $entries = self::renewalWatch()->entries($settings); }
        catch (\Throwable $e) { SafeLog::write('Renewal watch unavailable', ['event' => 'renewal_watch_error']); return ''; }
        if (!$entries) { return ''; }
        $count = count($entries);
        $links = [];
        foreach (array_slice($entries, 0, 5) as $entry) {
            $links[] = '<a href="clientsdomains.php?userid=' . (int) $entry['userid'] . '&amp;id=' . (int) $entry['domain_id'] . '">'
                . self::escape($entry['domain']) . '</a> (' . RenewalWatch::due((int) $entry['registry_expiry']) . ')';
        }
        return '<div class="alert alert-danger"><strong>Gateway SRS:</strong> ' . $count . ' domain' . ($count === 1 ? ' has' : 's have')
            . ' a paid renewal invoice but ' . ($count === 1 ? 'is' : 'are') . ' not renewed at the registry: ' . implode(', ', $links)
            . ($count > 5 ? ' and ' . ($count - 5) . ' more' : '') . '. Renew ' . ($count === 1 ? 'it' : 'them')
            . ' now: an expired domain is deleted by the registry.</div>';
    }

    public static function registryWatch(): RegistryWatch
    {
        return new RegistryWatch(new RuntimeState(), static function (array $ids): array {
            $rows = [];
            foreach (\WHMCS\Database\Capsule::table('tbldomains')->whereIn('id', $ids)->get(['id', 'domain', 'userid', 'status', 'registrar']) as $row) {
                $rows[(int) $row->id] = ['domain' => (string) $row->domain, 'userid' => (int) $row->userid,
                    'status' => (string) $row->status, 'registrar' => (string) $row->registrar];
            }
            return $rows;
        });
    }

    /** Best-effort: recording a registry 404 must never change the result of the registrar call that found it. */
    public static function registryMissing(array $params, string $domain): void
    {
        try { self::registryWatch()->missing($params, $domain, (int) ($params['domainid'] ?? 0)); }
        catch (\Throwable $e) { SafeLog::write('Registry watch unavailable', ['event' => 'registry_watch_error']); }
    }

    public static function registryFound(array $params, string $domain): void
    {
        try { self::registryWatch()->found($params, $domain); }
        catch (\Throwable $e) { SafeLog::write('Registry watch unavailable', ['event' => 'registry_watch_error']); }
    }

    public static function registryMissingFor(array $settings, string $domain): ?array
    {
        try { return self::registryWatch()->isMissing($settings, $domain); }
        catch (\Throwable $e) { return null; }
    }

    /**
     * The domain owner's live services (hosting, email, ...) set up on this domain or one of its subdomains.
     * WHMCS links a service to a domain only by the text in tblhosting.domain, so services are matched by name.
     * @return list<array{id: int, userid: int, name: string, domain: string, status: string}>
     */
    public static function relatedServices(int $domainId): array
    {
        try {
            $owner = \WHMCS\Database\Capsule::table('tbldomains')->where('id', $domainId)->first(['userid', 'domain']);
            if (!$owner) { return []; }
            $domain = strtolower(rtrim(trim((string) $owner->domain), '.'));
            if ($domain === '') { return []; }
            $rows = \WHMCS\Database\Capsule::table('tblhosting')
                ->leftJoin('tblproducts', 'tblproducts.id', '=', 'tblhosting.packageid')
                ->where('tblhosting.userid', (int) $owner->userid)
                ->whereNotIn('tblhosting.domainstatus', ['Cancelled', 'Terminated', 'Fraud'])
                ->where('tblhosting.domain', '!=', '')
                ->orderBy('tblhosting.id')
                ->get(['tblhosting.id', 'tblhosting.domain', 'tblhosting.domainstatus', 'tblproducts.name']);
            $services = [];
            foreach ($rows as $row) {
                $host = strtolower(rtrim(trim((string) $row->domain), '.'));
                if ($host !== $domain && !str_ends_with($host, '.' . $domain)) { continue; }
                $name = trim((string) ($row->name ?? ''));
                $services[] = ['id' => (int) $row->id, 'userid' => (int) $owner->userid,
                    'name' => $name !== '' ? $name : 'Service #' . (int) $row->id,
                    'domain' => $host, 'status' => (string) $row->domainstatus];
            }
            return $services;
        } catch (\Throwable $e) {
            // Links are a convenience: a lookup failure must never break the domain page.
            return [];
        }
    }

    /** Daily cron: one digest email of domains newly reported missing by the registry. */
    public static function notifyRegistryMissing(array $settings): int
    {
        return self::registryWatch()->notify($settings, static function (array $entries, string $environment, int $total): bool {
            [$subject, $body] = self::registryDigest($entries, $environment, $total);
            $result = localAPI('SendAdminEmail', ['customsubject' => $subject, 'custommessage' => $body, 'type' => 'system']);
            return ($result['result'] ?? '') === 'success';
        });
    }

    /** @return array{0: string, 1: string} Subject and HTML body of the registry-404 digest. */
    public static function registryDigest(array $entries, string $environment, int $total): array
    {
        $count = count($entries);
        $plural = $count !== 1;
        $subject = 'Gateway SRS: ' . $count . ' domain' . ($plural ? 's' : '') . ' not found at the registry (' . strtoupper($environment) . ')';
        $body = 'The Gateway SRS API returned HTTP 404 (no domain record available to this account) in the '
            . self::escape(RegistryWatch::label($environment)) . ' environment for ' . ($plural ? 'these domains' : 'this domain')
            . '. Clients cannot manage ' . ($plural ? 'them' : 'it') . ' until this is resolved.<br><br>'
            . '<table border="1" cellpadding="4" cellspacing="0"><tr><th>Domain</th><th>WHMCS domain ID</th><th>Client ID</th><th>First seen (UTC)</th></tr>';
        foreach (array_slice($entries, 0, RegistryWatch::DIGEST_LIMIT) as $entry) {
            $body .= '<tr><td>' . self::escape($entry['domain']) . '</td><td>' . ((int) ($entry['domain_id'] ?? 0) ?: '-') . '</td><td>'
                . ((int) ($entry['userid'] ?? 0) ?: '-') . '</td><td>' . gmdate('Y-m-d H:i', (int) ($entry['first_seen'] ?? 0)) . '</td></tr>';
        }
        $body .= '</table>';
        if ($count > RegistryWatch::DIGEST_LIMIT) { $body .= '<br>And ' . ($count - RegistryWatch::DIGEST_LIMIT) . ' more.'; }
        $earlier = $total - $count;
        if ($earlier > 0) { $body .= '<br>' . $earlier . ' previously reported domain' . ($earlier === 1 ? ' is' : 's are') . ' still missing.'; }
        $body .= '<br><br>Likely causes: Account Mode is set to the wrong environment; the domain is not on this registrar account'
            . ' in the Gateway SRS portal; or the domain was transferred out or deleted.'
            . '<br>You will not be emailed about these domains again unless the registry finds them and they go missing again.';
        return [$subject, $body];
    }

    public static function registryNotice(array $settings): string
    {
        try { $entries = self::registryWatch()->entries($settings); }
        catch (\Throwable $e) { SafeLog::write('Registry watch unavailable', ['event' => 'registry_watch_error']); return ''; }
        if (!$entries) { return ''; }
        $count = count($entries);
        $links = [];
        foreach (array_slice($entries, 0, 5) as $entry) {
            $name = self::escape($entry['domain']);
            $links[] = !empty($entry['domain_id']) && !empty($entry['userid'])
                ? '<a href="clientsdomains.php?userid=' . (int) $entry['userid'] . '&amp;id=' . (int) $entry['domain_id'] . '">' . $name . '</a>'
                : $name;
        }
        return '<div class="alert alert-warning"><strong>Gateway SRS:</strong> ' . $count . ' domain' . ($count === 1 ? ' was' : 's were')
            . ' not found at the registry in the ' . self::escape(RegistryWatch::label(RegistryWatch::environment($settings)))
            . ' environment: ' . implode(', ', $links) . ($count > 5 ? ' and ' . ($count - 5) . ' more' : '')
            . '. Clients cannot manage ' . ($count === 1 ? 'it' : 'them') . '. Check Account Mode and the registrar assignment in the Gateway SRS portal.</div>';
    }

    public static function escape($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function adminNotice(): string
    {
        if (!self::canManage()) {
            return '';
        }
        try {
            $settings = self::settings();
            if (!$settings) { return ''; }
            $monitor = self::monitor();
            $status = $monitor->tokenStatus($settings);
            $html = '';
            $balance = self::balanceMonitor()->status($settings);
            if (in_array($balance['level'], ['low', 'critical', 'configuration'], true) || !empty($balance['error']) || !empty($balance['stale'])) {
                $html .= '<div class="alert alert-' . ($balance['level'] === 'critical' ? 'danger' : 'warning')
                    . '"><strong>Gateway SRS funds:</strong> ' . self::escape($balance['message'])
                    . (!empty($balance['error']) ? ' ' . self::escape($balance['error']) : '')
                    . (!empty($balance['stale']) ? ' The balance is out of date. Run Check now and verify the daily cron.' : '')
                    . ' <a href="addonmodules.php?module=gateway_srs_manager">View account balance</a>.</div>';
            }
            if ($status && $status['level'] !== 'healthy') {
                $class = $status['level'] === 'warning' ? 'warning' : 'danger';
                $html .= '<div class="alert alert-' . $class . '"><strong>Gateway SRS:</strong> ' . self::escape($status['message']);
                if ($status['expiry']) {
                    $html .= ' Expiry: ' . gmdate('Y-m-d H:i:s', $status['expiry']) . ' UTC.';
                }
                $html .= '</div>';
            }
            $login = $monitor->loginStatus($settings);
            if ($login) {
                $html .= '<div class="alert alert-danger"><strong>Gateway SRS:</strong> ' . self::escape($login['message'])
                    . ' Last checked ' . gmdate('Y-m-d H:i', (int) $login['checked_at']) . ' UTC.</div>';
            }
            $html .= self::apiHealthNotice($settings);
            $html .= self::renewalNotice($settings);
            $html .= self::registryNotice($settings);
            $release = (new RuntimeState())->read('release');
            if (!empty($release['version']) && version_compare($release['version'], self::version()['version'], '>')) {
                $html .= '<div class="alert alert-info">Gateway SRS ' . self::escape($release['version'])
                    . ' is available. <a href="addonmodules.php?module=gateway_srs_manager">View module updates</a>'
                    . ' or <a href="' . ReleaseClient::RELEASES_URL . '" target="_blank" rel="noopener">download the release</a>.</div>';
            }
            return $html;
        } catch (\Throwable $e) {
            SafeLog::write('Status unavailable', ['event' => 'status_error']);
            return '<div class="alert alert-warning">Gateway SRS monitoring is unavailable. Check the private state directory configuration.</div>';
        }
    }
}
