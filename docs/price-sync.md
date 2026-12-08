# Sync your price list

WHMCS can import your Gateway SRS cost prices and set your selling prices from them, so you don't have to type in prices for each extension by hand. This uses the WHMCS **Registrar TLD Sync** tool.

## What gets imported

The sync reads your **current Gateway SRS price list**, the same prices you're billed in the portal. For each extension it imports:

| WHMCS price | Gateway SRS product |
| --- | --- |
| Registration | `<tld>_new`, for example `africa_new` |
| Renewal | `<tld>_renew` |
| Transfer | `<tld>_transfer` |
| Redemption fee | `<tld>_redeem` |

With **Sync Redemption/Grace Fee** on, it also sets each extension's **redemption period** to how long Gateway SRS lets you restore a domain after it expires.

It leaves out:

- **Premium, closed and special products.** Premium prices are looked up per name when a customer searches. See [Sell premium domains](premium-domains.md).
- **Extensions without a registration price.**

Other points:

- Every extension is imported with a **one-year** term. Set longer terms yourself under **Domain Pricing** if the registry allows them.
- The .za second-level domains (`co.za`, `net.za`, `org.za`, `web.za`) are imported without the EPP code requirement, because they don't use EPP codes for transfers.
- If the price list comes back incomplete, **nothing** is imported, rather than a partial list.
- The sync doesn't set the **grace period**. WHMCS imports a grace period only with a grace fee, and Gateway SRS charges nothing extra for renewing in the grace period. Turn on **Sync grace and redemption periods** in the registrar settings, or set it by hand, as step 2 of [Show clients their domain lifecycle](domain-lifecycle.md) explains. WHMCS starts the redemption period when the grace period ends, so the redemption period matches Gateway SRS only once the grace period is set.
- If Gateway SRS can't supply an extension's redemption period, the sync leaves that extension's period as it is and still imports its prices.

## What you need

- Gateway SRS activated and configured under **Configuration → System Settings → Domain Registrars**, with an API user that can read billing and pricing.
- **USD** set up as a currency under **Configuration → System Settings → Currencies**, with a current exchange rate if your default currency is different. Gateway SRS prices are in USD.

> [!IMPORTANT]
> The sync uses the environment set in **Account Mode** under **Domain Registrars → Gateway SRS**. A WHMCS connected to OTE imports **OTE** prices. Only sync prices for your live store from a WHMCS connected to your **Live** account.

![The Account Mode setting, here set to Testing (OTE Account)](images/account-mode.png)

## Run the sync

1. Go to **Utilities → Registrar TLD Sync**. The page is called **TLD Import & Pricing Sync**. You can also open it from **Click here to sync now** at the top of **Domain Pricing**.
2. Click the **Gateway SRS** logo. WHMCS fetches the price list, which can take up to a minute.

   ![Choosing Gateway SRS on the TLD Import & Pricing Sync page](images/tld-sync-choose-registrar.png)

3. Set how WHMCS works out your selling prices:
   - **Margin Type**: **Percentage** or a fixed amount.
   - **Profit Margin**: the markup added to each cost price.
   - **Round to Next**: rounds prices up to a tidy number, for example `.99`.
   - **Sync Redemption/Grace Fee**: **Yes** also imports the redemption fee with the same markup, and sets the redemption period.
   - **Automatic Registration**: **Yes** sets Gateway SRS as the registrar for the extensions you import, so paid orders register automatically.

   ![Margin, rounding, redemption fee and automatic registration options](images/tld-sync-options.png)

4. Tick the extensions to import. **Auto-select TLDs associated with Registrar** ticks every extension already set to Gateway SRS. In the list, **Existing TLD** shows the extensions you already sell. A cell outlined in red means your current price is **below** the Gateway SRS cost.

   ![The price list with cost, current price and margin for each extension (figures blurred)](images/tld-sync-prices.png)

5. Click **Import N TLDs**, where N is the number of extensions you ticked.
6. Go to **Configuration → System Settings → Domain Pricing** and check the imported prices. If you left **Automatic Registration** off, set **Auto Registration** to **Gateway SRS** for each extension you sell through Gateway SRS. If clients should renew after the expiry date, set each extension's grace period there too.

   ![Domain Pricing with Auto Registration set to Gateway SRS](images/domain-pricing-auto-registration.png)

Run the sync again whenever Gateway SRS publishes new prices, for example at a price-list change.

## Troubleshooting

| Error | What it means | What to do |
| --- | --- | --- |
| Gateway SRS returned an incomplete price list. No prices were imported. | The portal sent fewer prices than it said it would. | Try again in a few minutes. If it keeps happening, contact Gateway SRS support. |
| Gateway SRS returned invalid pricing data. | A price-list row was missing a price or currency. | Contact Gateway SRS support. Nothing was imported. |
| Gateway SRS returned mixed currencies for one extension. | One extension's prices weren't all in the same currency. | Contact Gateway SRS support. |
| An authentication or permission error | The portal user or JWT can't read the price list. | Check the credentials under **Domain Registrars → Gateway SRS**, and that the API user has billing and pricing permissions. |
| *Unable to display TLD cost pricing as currency 'USD' is not defined with an exchange rate* | USD isn't set up as a currency in WHMCS, so the sync can't show or import Gateway SRS prices. | Add USD with a current exchange rate under **Configuration → System Settings → Currencies**, or enter prices by hand. The grace and redemption periods don't need the sync: turn on **Sync grace and redemption periods** in the registrar settings. |
| An extension you sell is missing | It has no standard registration price on your price list, or it's a premium or special product. | Ask Gateway SRS support whether it's on your price list. |

Turn on **Debug** in the registrar settings and check **Configuration → System Logs → Module Log** for the request history.
