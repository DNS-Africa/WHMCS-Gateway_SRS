# Sell premium domains

Some names, such as `bottle.africa`, are **premium**: the registry charges more than the standard price. To register one, WHMCS has to know the premium cost before the order is placed. The module then sends that price to the registry as a price agreement. If the price is missing, the registry refuses the registration.

This guide sets WHMCS up so premium prices are looked up, marked up and passed through automatically.

## What you need

- Gateway SRS module **5.0.0 or later**. Older versions also send premium prices, but they don't stop early with a clear error when the price is missing. See [Troubleshooting](#troubleshooting).
- **USD** set up as a currency in WHMCS. Gateway SRS quotes premium costs in USD.
- Gateway SRS selected as the registrar for the TLDs you sell.

## 1. Add USD as a currency

1. Go to **Configuration → System Settings → Currencies**.
2. If USD isn't listed, add it with code `USD` and a current exchange rate against your default currency.
3. If your default currency isn't USD, keep exchange rates up to date (for example with **Update Exchange Rates** in the WHMCS cron settings). WHMCS converts the USD cost to the customer's currency with this rate.

## 2. Make Gateway SRS the lookup provider

WHMCS only finds premium prices when the domain search asks Gateway SRS.

1. Go to **Configuration → System Settings → Domain Pricing**.
2. In the **Lookup Provider** panel on the right, click **Change**.
3. Choose **Domain Registrars**, then **Gateway SRS**, and save. The panel then shows the Gateway SRS logo.

## 3. Turn on premium domains and set your markup

1. On the same **Domain Pricing** page, switch **Premium Domains** to **ON**. It's in the panel below Lookup Provider.
2. Click **Configure** next to it and set your markup tiers. WHMCS adds the markup for the matching cost tier to the Gateway SRS cost. The button only becomes clickable once premium domains are on.
3. Save.

![Lookup Provider set to Gateway SRS, and the Premium Domains switch, shown here OFF](images/lookup-provider-premium.png)

## 4. Check it works

On a WHMCS connected to your **OTE** account:

1. Search for a premium name in the client area cart.
2. The result should be labelled **Premium** and show the marked-up price.
3. Order it for **one year** and pay the invoice. The domain should register without errors.

If the name shows the standard price, go back to steps 2 and 3.

## If the price changes after the order

The module gets a fresh quote before every premium registration, renewal and transfer. If the price has changed since the customer ordered, it stops instead of buying at a price nobody agreed to.

## Orders placed outside the cart

This is the most common reason premium registrations fail.

WHMCS only passes the premium cost to the module when **both** of these are true:

- **Premium Domains** is switched on (step 3), **and**
- the domain was ordered after a domain search found it premium, so WHMCS saved the cost with the domain.

Orders created another way don't have a saved cost. That includes custom ordering code, scripts that call the WHMCS API, and domains an admin adds by hand. When there's no saved cost, the module can't send a price agreement and the registration fails.

To fix an order that failed this way:

1. Complete steps 1–3 above.
2. Cancel the failed order.
3. Place the order again through the cart, starting with a domain search, so WHMCS saves the premium cost.

> [!NOTE]
> **For developers of custom ordering flows:** WHMCS reads the registration cost from the domain's `registrarCostPrice` extra field (and `registrarRenewalCostPrice` for renewals), and only when Premium Domains is on. Your flow must save the premium cost on the domain in the same way the WHMCS cart does, or send customers through the cart for premium names.

## Limits

- **One-year terms only.** Gateway SRS quotes premium prices for one year, so longer premium terms are refused.
- **Some premium renewals and transfers need support.** If the module can't confirm the price of a premium renewal or transfer before buying it, it stops. Contact Gateway SRS support to renew or transfer the name.
- **USD only.** A quote in any other currency stops the purchase.
- The module never changes or approves a price on its own. Pricing and markup stay under your control in WHMCS.

## Troubleshooting

| Error | Cause | Fix |
| --- | --- | --- |
| `Required extension 'http://www.unitedtld.com/epp/charge-1.0' not provided` | Module 4.x registered a premium name without a price. Premium Domains is off, or the order didn't go through a domain search. | Follow steps 1–3, then place the order again through the cart. Upgrade to 5.0.0 or later for clearer errors. |
| This domain requires an approved premium price. Enable premium domains and refresh the WHMCS quote. | Same cause, reported by 5.0.0 or later before anything is sent to the registry. | Same fix. |
| The premium cost has changed. Refresh and approve the WHMCS price before retrying. | The registry price changed after the customer ordered. | Search for the domain again so WHMCS saves the new cost, and confirm the new price with the customer. |
| Premium operations require a one-year term because the API quotes one year. | The order is for more than one year. | Change the order to one year. |
| The registry quoted this premium price in …, but this module operates in USD; purchase stopped. | The quote wasn't in USD. | Contact Gateway SRS support. |
| The current premium price is unavailable for this operation; purchase stopped. | The registry returned no price for this action. | Try again later. If it keeps happening, contact Gateway SRS support with the domain name. |
| The API cannot enforce a charge-only premium price for renewal or transfer. … | See **Limits** above. | Contact Gateway SRS support to renew or transfer this name. |

Turn on **Debug** in the registrar settings and check **Configuration → System Logs → Module Log** for the full request history.
