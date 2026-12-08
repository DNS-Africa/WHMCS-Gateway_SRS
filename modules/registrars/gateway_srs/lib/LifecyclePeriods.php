<?php
namespace WHMCS\Module\Registrar\gateway_srs;

use WHMCS\Database\Capsule;

/**
 * The "Sync grace and redemption periods" setting: sets how long WHMCS's grace and redemption grace periods last for
 * the extensions that auto-register with Gateway SRS, from each zone's expiry stages at the registry (see
 * LifecycleView::periods). Only the lengths change. Fees are prices, in the operator's currency, so they stay as set;
 * a period whose fee is switched off (negative) stays off in WHMCS, and the Activity Log says so.
 *
 * Unlike the Registrar TLD Sync it needs no USD currency, sets the grace period as well, and runs on its own.
 */
final class LifecyclePeriods
{
    /**
     * Update the periods that differ from the registry's and record each change in the Activity Log. Best-effort:
     * extensions whose zone lifecycle can't be read are left as they are. The API client is only built (and signs
     * in) when an extension auto-registers with Gateway SRS.
     *
     * @param \Closure(): DNSAPI $api
     * @return array<string, array{grace: int, redemption: int}> the new periods, by extension (".co.za"), of the rows changed
     */
    public static function sync(\Closure $api): array
    {
        $rows = [];
        foreach (Capsule::table('tbldomainpricing')->where('autoreg', 'gateway_srs')->get() as $row) {
            $zone = strtolower(ltrim(trim((string) $row->extension), '.'));
            if ($zone !== '') { $rows[$zone] = $row; }
        }
        if (!$rows) { return []; }
        $changed = [];
        $groups = [];
        $feeOff = ['grace' => [], 'redemption' => []];
        foreach ($api()->zone_lifecycles(array_keys($rows)) as $zone => $stages) {
            $row = $rows[$zone] ?? null;
            $periods = $row ? LifecycleView::periods($stages) : null;
            if (!$periods) { continue; }
            $was = ['grace' => (int) $row->grace_period, 'redemption' => (int) $row->redemption_grace_period];
            if ($was === $periods) { continue; }
            Capsule::table('tbldomainpricing')->where('id', $row->id)->update(['grace_period' => $periods['grace'],
                'redemption_grace_period' => $periods['redemption'], 'updated_at' => date('Y-m-d H:i:s')]);
            $extension = (string) $row->extension;
            $changed[$extension] = $periods;
            $groups[json_encode([$periods, $was])][] = $extension;
            foreach (['grace' => 'grace_period_fee', 'redemption' => 'redemption_grace_period_fee'] as $period => $fee) {
                if ($periods[$period] > 0 && (float) $row->$fee < 0) { $feeOff[$period][] = $extension; }
            }
        }
        // One Activity Log line per kind of change, so a first run over hundreds of extensions stays readable.
        $days = static fn (int $n) => $n < 0 ? 'the WHMCS default' : $n . ($n === 1 ? ' day' : ' days');
        foreach ($groups as $key => $extensions) {
            [$now, $was] = json_decode($key, true);
            Module::activity(sprintf('Gateway SRS: set the grace period to %s and the redemption grace period to %s (were %s and %s)'
                . ' to match the registry, for %s.', $days($now['grace']), $days($now['redemption']), $days($was['grace']),
                $days($was['redemption']), self::extensions($extensions)));
        }
        if ($feeOff['grace']) {
            Module::activity('Gateway SRS: the grace fee is switched off for ' . self::extensions($feeOff['grace']) . ', so WHMCS'
                . ' won\'t offer the grace period until you set one in Domain Pricing (0.00 for no extra charge).');
        }
        if ($feeOff['redemption']) {
            Module::activity('Gateway SRS: the redemption fee is switched off for ' . self::extensions($feeOff['redemption'])
                . ', so WHMCS won\'t offer the redemption period until you set one in Domain Pricing.');
        }
        return $changed;
    }

    /** ".co.za", or "3 extensions: .a, .b, .c" in alphabetical order. */
    private static function extensions(array $extensions): string
    {
        sort($extensions);
        return count($extensions) === 1 ? $extensions[0] : count($extensions) . ' extensions: ' . implode(', ', $extensions);
    }
}
