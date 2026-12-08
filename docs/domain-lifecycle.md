# Show clients their domain lifecycle

A domain's page shows where the domain is between registration and deletion. It shows when it expires, what happens at the registry after that, and what renewing costs at each stage. Clients see whether their domain still resolves and can renew it from the timeline. Administrators see the same timeline on the client's domain tab.

## What you need

- A renewal price for the extension in **Configuration → System Settings → Domain Pricing**, in each currency your clients use. Enter it by hand, or import it with [Sync your price list](price-sync.md).
- For clients to renew after the expiry date: a grace period and a redemption grace period set for the extension in WHMCS. The module can set their lengths for you (step 2).
- A client area theme that prints `$hookOutput` on the domain details page. The stock WHMCS themes do.

## What clients and administrators see

- **Clients:** a **Domain lifecycle** section under the domain overview, in **My Domains → Manage Domain**.
- **Administrators:** a **Domain lifecycle** row on the client's **Domains** tab.

The view has three parts:

1. **A summary.** It says whether the domain is in the zone and resolves today, and when that changes. For example: *In zone — the domain resolves* and *Leaves the zone on …*. Once the domain is out of the zone, it says what it costs to put it back.
2. **The auto-renew line.** It follows the domain's WHMCS **Auto Renew** setting. With auto-renew on, WHMCS invoices the renewal before the expiry date; the timeline applies only if that invoice isn't paid.
3. **The timeline.** It shows the registered period, then each stage the registry applies after expiry, ending with the deletion date. For co.za those stages are the grace period, suspended and the redemption period. Each stage shows:
   - how long it lasts and when it starts
   - whether the domain is in the zone
   - whether the domain can be renewed or must be restored
   - what the client pays
   - on the admin page only, what Gateway SRS charges you (see [What administrators see](#what-administrators-see))

The stages and dates come from Gateway SRS, so they match what happens to the domain at the registry.

![The Domain lifecycle section on a client's domain page: the domain is in the zone, a Renew at $8.00 USD button, and the Active, Grace period, Suspended and Redemption period stages with their prices, ending with the deletion date.](images/lifecycle-client.png)

## 1. Check the renewal prices

The timeline shows the price the client pays in WHMCS, never your Gateway SRS cost. It prices a renewal the same way the WHMCS domain renewal page does:

| On the timeline | Where WHMCS takes it from |
| --- | --- |
| **Renew at …** | The extension's renewal price in **Domain Pricing**, in the client's currency and client group, for the shortest period you offer. A period longer than one year is named, for example *for 2 years*. |
| **incl. … grace fee** | From the day after the expiry date, until the extension's grace period ends. |
| **incl. … redemption fee** | During the extension's redemption grace period. The grace fee is added as well. |
| **Not renewable online** | After both periods. WHMCS no longer offers the renewal, so the client is told to contact support. |

Fees are set in your default currency and converted to the client's currency.

Instead of entering prices by hand, you can import them from Gateway SRS with [Sync your price list](price-sync.md). The sync sets the registration, renewal and transfer prices with your markup. If you choose **Sync Redemption/Grace Fee**, it also sets the redemption fee and how long the redemption period lasts. It doesn't set the grace period, because WHMCS imports one only with a grace fee, so use step 2 for the grace period.

## 2. Match the WHMCS grace and redemption periods to the registry

WHMCS has its own grace period and redemption grace period for each extension. They decide how long after the expiry date a client can still renew online. By default WHMCS uses 0 days of grace for .za extensions and no redemption period, so co.za clients see **Not renewable online** from the day after the expiry date.

![The Domain lifecycle row on an admin domain page before the periods are set: only the Active stage has a price, and every stage after the expiry date shows Not renewable online.](images/lifecycle-admin-not-renewable.png)

To let clients renew online for as long as the registry allows, let the module set the periods, or set them by hand.

### Let the module set the periods

1. Go to **Configuration → System Settings → Domain Registrars**, click **Configure** next to Gateway SRS, tick **Sync grace and redemption periods** and click **Save Changes**.

   ![The Sync grace and redemption periods setting, ticked, in the Gateway SRS registrar settings.](images/lifecycle-periods-setting.png)

2. The module sets how long both periods last for every extension whose **Auto Registration** is Gateway SRS, and keeps them in line with the daily cron. The changes are recorded in **Configuration → System Logs → Activity Log**.
3. Set each period's **Fee** yourself in **Domain Pricing**: `0` for the grace period to charge only the renewal price, and a redemption fee that covers the Gateway SRS redemption price on your price list. WHMCS doesn't offer a period whose fee is switched off (`-1`); the Activity Log entry says when that is the case.

This works with any currency, including when the price list sync can't show Gateway SRS prices because USD isn't set up in WHMCS.

### Set the periods by hand

1. Open a co.za domain's page in the admin area and look at its **Domain lifecycle** row. For each stage after the expiry date, note how long it lasts and what the registry allows. The ⓘ next to the stage name says *It can still be renewed*, *It can be restored* or *It can no longer be renewed*.
2. Go to **Configuration → System Settings → Domain Pricing** and click the gear icon at the end of the extension's row. **Grace Period** and **Redemption Period** open under it.
3. Under **Grace Period**, set **Duration** to the total days of the stages that can still be renewed, less one day. WHMCS counts the expiry date itself as a registered day.
4. Under **Redemption Period**, set **Duration** to the length of the stage that can be restored. WHMCS starts the redemption period when the grace period ends, so set both.
5. Enter a **Fee** for each period, or `0` to charge only the renewal price. If the price list sync set the redemption period and fee, keep them.
6. Click **Save Changes** at the bottom of the page, then reload the domain's page. The stages after the expiry date now show prices.

![The .co.za row in Domain Pricing with its settings open: Grace Period 9 days with a 0.00 USD fee, and Redemption Period 20 days with a 22.00 USD fee.](images/lifecycle-domain-pricing-periods.png)

These are the settings for the timeline above: 5 + 5 days that can still be renewed make a 9-day grace period, and the 20-day redemption stage makes a 20-day redemption period. With them, the same domain shows a price for every stage:

![The same Domain lifecycle row after the periods are set: Renew at $8.00 USD through the grace period and suspension, then Restore at $30.00 USD including the $22.00 USD redemption fee.](images/lifecycle-admin.png)

A price can change partway through a stage, because WHMCS counts whole days and the registry counts from the time of expiry. The timeline then lists both prices, with the date the second one starts.

If grace and redemption fees are turned off on the **Domains** tab of **General Settings**, WHMCS turns off both periods, and the timeline shows **Not renewable online** after the expiry date.

## 3. How clients renew and restore

While WHMCS still offers the renewal, the client sees a button with the price:

- **Renew at …** before the expiry date and during the stages the registry still renews.
- **Restore at …** during the redemption period. Renewing a domain during redemption restores it. Set the WHMCS redemption fee to cover the Gateway SRS redemption price on your price list, or import it with [Sync your price list](price-sync.md).

The button opens the WHMCS domain renewal page, where the client pays the same amount.

## What administrators see

Administrators see the client's prices but no button. A note under their timeline says the prices are what the client pays in WHMCS, and in which currency.

Under each price, a **Gateway SRS cost** line shows what Gateway SRS charges you, from your current Gateway SRS price list:

- While the domain can be renewed, it shows the extension's renewal price. If the WHMCS price is for more than one year, it shows the cost for the same number of years.
- During the redemption period, it shows the extension's redemption price.

A second note under the timeline gives the currency of your price list. The module reads the price list at most once an hour for each extension. If the price list can't be read, the timeline shows without the cost lines. Premium domains have no cost line, because their price is quoted for each domain and isn't on the price list. Clients never see your costs.

## Good to know

- **Premium domains** are shown without prices, because WHMCS prices their renewal from the registrar's quote. So are extensions without a renewal price in the client's currency.
- **Auto-renew invoices** use the domain's recurring amount, which can differ from the current renewal price the timeline shows.
- The timeline is left out for domains that are pending or transferred away.
- If Gateway SRS can't be reached, the domain page shows without the timeline.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| No timeline on the client's domain page | Check that the theme's `clientareadomaindetails.tpl` prints `{$hookOutput}`. If the admin domain tab shows no **Domain lifecycle** row either, turn on **Debug**, reload the page, and send Gateway SRS support the domain name and the new entries in **Configuration → System Logs → Module Log**. |
| **Not renewable online** right after the expiry date | Turn on **Sync grace and redemption periods**, or set the extension's grace and redemption periods by hand (step 2). If they are set, check that neither fee is `-1`. |
| *The system could not process your submission because PHP's max_input_vars setting is too low* when you save **Domain Pricing** | You sell more extensions than PHP accepts in one form. Ask your host to raise PHP's `max_input_vars` (for example to 5000), then save again. |
| Stages show *Renew at the standard price* instead of an amount | The domain is premium, or the extension has no renewal price in the client's currency. Add the price in **Domain Pricing**. |
| No **Gateway SRS cost** line on the admin page | The domain is premium, or your price list has no renewal or redemption price for the extension, or the API user can't read the price list. Check the extension's prices in the Gateway SRS portal, and that the API user has billing and pricing permissions. |
| The timeline's price differs from the renewal invoice | Auto-renew invoices use the domain's recurring amount. Update it on the client's **Domains** tab if it should follow your current price list. |
