# Changelog

## 5.3.3 — 2026-12-08

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, open a domain's page in the admin area, let the cron run, and check that registrar actions work. Then upgrade production.

5.3.3 shows your Gateway SRS cost on the admin domain lifecycle, and tells you when a domain has been transferred to another registrar instead of reporting it as missing and pointing at your Account Mode.

**How to upgrade**

| Installed version | Upgrade to 5.3.3 |
| --- | --- |
| 5.3.2, 5.3.1, 5.3.0, 5.2.x, 5.1.x, 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.3.3 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only. Upgrading from 5.2.x or older? Read the 5.3.0 notes too.

**Gateway SRS cost on the domain lifecycle**

- The **Domain lifecycle** row on the client's **Domains** tab now shows a **Gateway SRS cost** line under each stage's price: the extension's renewal price from your current Gateway SRS price list while the domain can be renewed (for as many years as the WHMCS price), and its redemption price during redemption. A note under the timeline gives the price list's currency. The price list is read at most once an hour for each extension; if it can't be read, for example because your API user isn't allowed to read the price list, the timeline shows without the cost lines. Premium domains have no cost line, because their price is quoted for each domain. Clients never see your costs.

**Fixes**

- **A domain that was transferred to another registrar now says so.** Its domain page, **Contacts**, **Auth Code**, nameserver and auto-renew actions used to show *No domain record is available to this Gateway SRS account in the production environment (HTTP 404). Check Account Mode and the domain's registrar assignment in the portal.*, which points at a settings problem that isn't there. When Gateway SRS has no record of the domain for your account, the module now asks the registry which registrar sponsors it. If the registry names another registrar, the error reads *The registry shows example.co.za with another registrar, so this Gateway SRS account can no longer manage it. If it was transferred away, set its status to Transferred Away in WHMCS, or let the domain sync set it.* Such a domain is no longer recorded as *Not found at the registry*, so it gets no admin banner, **Registry status** field, client alert or daily email, as Sync already did. When the registry names no other registrar, or can't be asked, the old message stays. Only these pages and actions make the extra lookup, and only after a 404. The cron's checks are unchanged.

Compatibility: the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.3.2 — 2026-12-08

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, open a domain's page in the admin area, let the cron run, and check that registrar actions work. Then upgrade production.

5.3.2 fixes two cases where the module reported domains wrongly: expired domains shown as missing at the registry, and the account's own domains shown as managed by another registrar after the portal changes its EPP username.

**How to upgrade**

| Installed version | Upgrade to 5.3.2 |
| --- | --- |
| 5.3.1, 5.3.0, 5.2.x, 5.1.x, 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.3.2 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only. Upgrading from 5.2.x or older? Read the 5.3.0 notes too.

**Fixes**

- **Expired domains are no longer reported as not found at the registry.** The registry deletes a domain once it has expired, so its HTTP 404 is expected. An Expired domain no longer shows the *not found at the registry* admin banner, the **Registry status** field on its domain page, or the *This domain can't be managed right now* client alert, and it is left out of the daily email. If the domain is renewed or restored, a later 404 is reported again.
- **Your own domains are no longer reported as *managed by another registrar* after the portal changes your EPP username.** Gateway SRS registers and manages domains as the registrar named in the token (its `epp_id`), but the module compared domains with the EPP username the portal reports for your user now. When the two differed, for example a portal-issued JWT saved before the portal moved its user to another EPP username, **Auth Code**, **Generate new code**, the domain lock check and the lifecycle actions refused the account's own domains. The module now uses the registrar in the token, and the portal's answer only for a token without one.

Compatibility: the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.3.1 — 2026-12-08

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, open a domain's page in the admin area, let the cron run, and check that registrar actions work. Then upgrade production.

5.3.1 stops username and password installations from being locked out by Gateway SRS's login rate limit, names that error correctly, and adds a setting that syncs grace and redemption periods from the registry.

**How to upgrade**

| Installed version | Upgrade to 5.3.1 |
| --- | --- |
| 5.3.0, 5.2.x, 5.1.x, 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.3.1 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only. Upgrading from 5.2.x or older? Read the 5.3.0 notes too.

If you use **Portal username and password** authentication and 5.3.0 shows *The registry is busy (session limit reached)* on every registrar action, upgrade to 5.3.1. Nothing needs to be set: the errors stop within a minute of the upgrade.

**One portal login for all of WHMCS**

- With **Portal username and password** authentication, every WHMCS page, AJAX request and cron task used to log in to the portal again. Gateway SRS allows only a few logins a minute for each server and each username, so a busy WHMCS or a cron run went over the limit, and every registrar action failed until the logins stopped.
- The module now logs in once and shares that login with every WHMCS process on the server until the token is two minutes from expiry. Processes that start while another one is logging in wait for it instead of logging in too. The token is kept in the module's private state directory, encrypted with your WHMCS encryption key, and is only reused with the same environment, username and password.
- If Gateway SRS still refuses a login as too frequent, no process tries to log in again for one minute.
- Saving the registrar settings and the daily login check still log in with the saved password, so a changed portal password is still reported.
- Portal-issued JWT installations are unchanged: they never log in.

**Error messages**

- A refused login now reads *Gateway SRS refused the portal login: too many logins from this server or for this username in the last minute (HTTP 429)*. It used to read *The registry is busy (session limit reached)*, which pointed at the registry.
- *The registry is busy (session limit reached)* is now shown only for the registry's own session limit (EPP 2502). Any other HTTP 429 says Gateway SRS is limiting requests from the account.

**Sync grace and redemption periods**

- A new registrar setting, **Sync grace and redemption periods**, sets how long each extension's grace and redemption periods last in **Domain Pricing** to match Gateway SRS, for the extensions whose **Auto Registration** is Gateway SRS. It applies when you save the registrar settings and with the daily cron, and records the changes in the **Activity Log**, one line for each kind of change. Unlike **Utilities → Registrar TLD Sync**, it needs no USD currency in WHMCS and it sets the grace period as well. Fees are not changed: set a grace fee (`0` for none) and a redemption fee in **Domain Pricing**, because WHMCS doesn't offer a period whose fee is switched off. The setting is off by default.

Compatibility: the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.3.0 — 2026-12-08

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, renew a test domain, open a domain's page in the client area and the admin area to check its lifecycle, let the daily cron run once and read any alert email it sends, and only then upgrade production.

5.3.0 tells your administrators when domain commands are not reaching the registry: when the Gateway SRS API cannot be reached, when the saved login is rejected, and when a domain has a paid renewal invoice but is not renewed at the registry. It also shows clients and staff each domain's expiry lifecycle on the domain page, with what renewing costs at each stage, and stops an empty reply from being recorded as a successful renewal.

**How to upgrade**

| Installed version | Upgrade to 5.3.0 |
| --- | --- |
| 5.2.x, 5.1.x, 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.3.0 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only.

**After you upgrade**

- The first daily cron may email a list of domains whose renewal was paid but never reached the registry. These are real: renew them straight away.
- Check that at least one administrator role has **System Emails** turned on (**Configuration → System Settings → Administrator Roles**), or nobody receives the alerts.
- To let clients renew online after the expiry date for as long as the registry allows, set each extension's grace and redemption periods in **Domain Pricing**. The help page **Show clients their domain lifecycle** shows how. The price list sync can set the redemption period for you.
- A custom client area theme must print `$hookOutput` on its domain details template for clients to see the lifecycle. The stock themes do.

**Alerts when domain commands are not reaching the registry**

- **API outage alert.** When the Gateway SRS API has not answered for 15 minutes and at least three requests have failed, administrators get one urgent email and a red notice on admin pages, with the cause: DNS, refused connection, TLS, timeout or a gateway error (HTTP 502, 503 or 504). One more email follows when the API answers again. The start and end of every outage, however short, are written to the WHMCS **Activity Log**, so they are on record when the Module Log is off.
- **Rejected login alert for username and password installations.** The daily cron and **Check now** sign in with the saved login. If Gateway SRS refuses it, administrators get one urgent email and a red admin notice until the login works again. Until now only JWT installations had this check. An API that cannot be reached is not reported as a wrong password.
- **Paid but not renewed.** The daily cron compares renewal invoices paid in the last 180 days with the registry's own expiry dates. A domain whose registry expiry date has passed or is within 7 days is reported in one urgent digest email, in the Activity Log and in a red admin notice that links to the domain, until it is renewed. This catches renewals that WHMCS never sent, which leave no error anywhere. Each domain is emailed once; up to 50 domains are checked a day, soonest expiry first.
- These alerts need no setting. They go to administrators whose role has **System Emails** turned on, and they need the WHMCS daily cron. The new help page **Respond to connection and renewal alerts** explains each one and what to do.

**Domain lifecycle on the domain page**

- **Client area.** The domain overview shows a **Domain lifecycle** section. A summary says whether the domain is in the zone and resolves today, and when that changes. Below it are the domain's **Auto Renew** setting and a timeline: the registered period, then each stage the registry applies after expiry (for co.za: grace period, suspended, redemption period) with its length and start date, whether the domain is in the zone, whether it can still be renewed or must be restored, and the date it is deleted. A **Renew at …** button, or **Restore at …** during redemption, opens the WHMCS renewal page. Renewing during redemption restores the domain.
- **Admin area.** The client's domain tab shows the same timeline in a **Domain lifecycle** row, with the prices but no button.
- **Prices.** Each stage shows what the client pays in WHMCS: the extension's renewal price in the client's currency and client group, plus the grace or redemption fee from **Domain Pricing**. Once WHMCS's grace and redemption periods for the extension have passed, the stage says **Not renewable online**. Premium domains are shown without prices.
- The stages and dates come from Gateway SRS. If it can't be reached, the domain page shows without the timeline. The client view uses the `ClientAreaDomainDetailsOutput` hook. The new help page **Show clients their domain lifecycle** explains the view and how to set the periods.

**Price list sync sets the redemption period**

- With **Sync Redemption/Grace Fee** on, **Utilities → Registrar TLD Sync** now also sets each extension's redemption period to how long Gateway SRS lets a domain be restored, next to the redemption fee it already imported.
- Set the grace period by hand: WHMCS imports a grace period only with a grace fee, and Gateway SRS charges nothing extra for renewing in it.
- If Gateway SRS can't supply an extension's redemption period, its prices are still imported and the period is left as it is. The sync takes a few seconds longer.

**Renewals and transfers need the registry's confirmation**

- A renewal or transfer is now recorded as done only when the reply carries the registry's result. An HTTP 200 with an empty or unrecognised body, for example a page from a proxy between WHMCS and the API, used to be accepted as success; it is now returned as an error asking you to check the domain in the portal.
- An empty reply to a registration is checked against your account, like a timeout: WHMCS records the registration only if the domain is now yours.

**Connection errors that say what went wrong**

- "Cannot connect to Gateway SRS" now names the cause and the cURL error number, for example *DNS could not resolve the API host name (cURL error 6)*. It also says whether anything was sent: when the connection was never set up, it is safe to retry; when the request went out and no answer came back, the registry may have processed it and the message asks you to check the domain first.
- The Module Log entry for a failed request now includes the cause and the cURL error number.
- Domain sync and transfer sync errors caused by the connection start with `cURL error:`, the prefix WHMCS's domain sync looks for to stop calling a registrar that is down instead of waiting for a timeout on every domain.
- Saving working registrar settings clears a rejected-login notice straight away.

Compatibility: the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.2.0 — 2026-11-14

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, open a domain that has hosting or email on it in both the client area and the admin area, check the new links, and only then upgrade production.

5.2.0 links each domain to the hosting, email and other services that use it, so clients and staff can go straight from the domain to the service.

**How to upgrade**

| Installed version | Upgrade to 5.2.0 |
| --- | --- |
| 5.1.x, 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.2.0 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only.

**Related services on the domain page**

- **Client area.** A Gateway SRS domain's pages show a **Related Services** panel in the sidebar, listing the client's services on that domain or one of its subdomains with their status. Each entry opens the service's page.
- **Admin area.** The client's domain tab shows a **Related services** row with a link to each service in **Clients → Products/Services**, its domain and its status. Every administrator who can open the domain sees this row; WHMCS still applies their service permissions on the linked page.
- **How services are found.** WHMCS links a service to a domain only through the service's *Domain* field, so a service is listed when that field is the domain itself or a subdomain of it (for example `mail.example.com`). Services with an empty or different domain there are not listed, nor are cancelled, terminated or fraud services. Email sold as a product addon rather than as its own product is not listed.

Compatibility: the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.1.0 — 2026-11-12

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, run through registration, renewal, nameserver and child-nameserver changes and a transfer approval, and only then upgrade production.

5.1.0 stops a slow or failed registry response from turning into a second registration or renewal, and error messages in WHMCS now say what the registry refused and why.

**How to upgrade**

| Installed version | Upgrade to 5.1.0 |
| --- | --- |
| 5.0.x or 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release.** Only the registrar folder changes; Gateway SRS Manager stays at 1.1.0. |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.1.0 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Upgrading from 4.x? Read the 5.0.0 notes below as well: 5.0 operates in USD only.

**No duplicate registrations or renewals**

- **Registrations that time out are checked.** When a registration times out, or the registry reports a server error, the module checks whether the domain is now on your account. If it is, WHMCS records the registration as done instead of showing an error that invites a second attempt.
- **No second renewal after a timeout.** If the registry's expiry date is more than 30 days later than the date in WHMCS, the domain has probably been renewed already. The renewal is stopped with a request to run **Sync** first. A renewal for a domain that is not on your account now stops with a clear message instead of sending an empty expiry date.

**Error messages that explain the problem**

- **Clearer registry errors.** Errors now say what the registry refused, for example a billing failure (insufficient credit), an incorrect EPP code, a status that prohibits the change, a pending transfer or a busy registry, instead of only "request failed (HTTP 409)". Rejected request fields are named; their values are not shown.
- **Registry reasons.** When the registry gives a reason, such as *"Registrant must have a South African address"*, the message includes it. A domain, host or IP address the reason refers to is added in brackets; addresses, e-mail addresses and phone numbers that were submitted are not repeated. Reasons appear once the Gateway SRS registry API sends them; until then you see the messages above.
- **Transaction reference for support.** Each registry error ends with *(Reference: …)*, the registry's transaction ID, which is also written to the Module Log. Quote it when you contact Gateway SRS support.
- PHP errors inside registrar functions (for example a `TypeError`) are returned to WHMCS as an error message instead of failing the page. The **Update EPP Key** admin button now shows its error instead of throwing.

**Fixes**

- **Deleting a child nameserver works again.** The registry API rejected the update with HTTP 400 because it did not include the domain's registration period.
- Approving or rejecting a transfer no longer makes an unneeded domain list lookup first.

**Other changes**

- The module reports its module, WHMCS and PHP versions to Gateway SRS once a day, to help plan version support. No domain, client or credential data is included, and API requests carry the same versions in their `User-Agent`.

Compatibility: tested on WHMCS 9.1 with PHP 8.3, and the automated tests pass on PHP 8.1 to 8.5. Requirements are unchanged from 5.0.0: WHMCS 8.6 or later and PHP 8.1 or later.

## 5.0.0 — 2026-11-06

> [!WARNING]
> **Test this release in your OTE environment before installing it on a live WHMCS.** Install it on a WHMCS that uses the Gateway SRS OTE account, run through domain management (DNSSEC, Domain Lock, Contacts, Auth Code), the setup page and low-funds alerts, and only then upgrade production.

This is the first published release since 4.0.126; it also contains everything listed under 4.1.0, 4.2.0 and 4.2.1 below.

**How to upgrade**

| Installed version | Upgrade to 5.0.0 |
| --- | --- |
| 4.2.x | **Addons → Gateway SRS Manager → Check now → Install latest stable release** (see below). |
| 4.1.x | Install the full ZIP manually, replacing **both** module folders: 5.0.0 needs Gateway SRS Manager 1.1.0, which the 4.1 updater cannot install. |
| 4.0.x or older | Install the full ZIP manually; these versions have no updater. |

Manual installation: back up your WHMCS files and the existing module, then extract `gateway_srs.zip` into the WHMCS root. It installs `modules/registrars/gateway_srs/` (the registrar) and `modules/addons/gateway_srs_manager/` (Gateway SRS Manager).

**Gateway SRS Manager (admin addon)**

Gateway SRS Manager is the companion admin page for the registrar. It shows the installed and latest module versions, the account balance and low-funds status, and the API token's expiry, and it installs signed updates. Set it up once after a manual installation:

1. Activate the registrar under **Configuration → System Settings → Domain Registrars → Gateway SRS**.
2. Activate **Gateway SRS Manager** under **Configuration → System Settings → Addon Modules**. In its **Configure** settings, give access only to the administrator roles that manage registrars; those administrators also need the **Configure Domain Registrars** permission.
3. Open **Addons → Gateway SRS Manager**. Use **Check now** to refresh the release, balance and token status (the daily WHMCS cron also does this).
4. When a newer release is published, **Install latest stable release** appears. It downloads the release, verifies the publisher's signature and every file, and replaces only the registrar folder; the manager itself is not changed. The registrar's parent folder must be writable by the PHP user; otherwise install manually.
5. **Restore previous version** puts back the registrar files from before the last install. If an install is interrupted, reopen the manager and use **Recover previous module**.

**Fixes**

- WHMCS 9.1: opening DNSSEC from the domain sidebar no longer ends the session. WHMCS 9.1 CSRF-checks custom module links and destroys the whole PHP session (logging out administrators using *Login as Client*) when the token is missing; the module now adds the token to the sidebar link and to its own DNSSEC button.
- Domain Lock (and unlock, block/unblock, suspend/unsuspend, transfer approve/reject) failed with HTTP 500 because an empty request body was sent as a JSON list; it is now sent as an object.
- DNSSEC permission checks use WHMCS's own `checkContactPermission('managedomains', true)`, which works for owners, delegated users and *Login as Client* on WHMCS 8.12 through 9.1.

**Faster pages**

- Contacts: one domain lookup replaces seven API calls (about 1.1 s to 0.2 s on OTE); the domain view already contains each full contact.
- Auth Code: the stored code from the domain lookup replaces the live registry query (about 5.4 s to 0.2 s on OTE, same code); the live query remains a fallback when no stored code exists.

**New**

- *Generate new code* on the Auth Code page creates and sets a new auth code (POST only, CSRF-checked, not for .za SLDs). Nameservers, contacts and DNSSEC are unchanged. The button needs a small addition to the client theme's `clientareadomaingetepp.tpl`; see the operator guide.
- Registry 404 alerts: domains the API reports as missing are recorded per environment, administrators receive one digest email for newly missing domains and an admin-area notice, the admin domain tab shows the registry status, and clients see that the domain cannot be managed right now instead of a silently broken page. Entries clear when the registry finds the domain again.
- DNSSEC page redesigned to the client theme's card layout (published DS records, label-left form, help text); the admin page keeps a Bootstrap 3 layout.
- Live Playwright acceptance tests click the real sidebar DNSSEC link as a client and through *Login as Client* and assert both sessions survive; session capture now uses the same browser profile as the tests.

Compatibility: checked against WHMCS 8.12.1 and 9.1 behaviour and PHP 8.1 language features. WHMCS 8.6–8.11 were not re-verified for this release.

## 4.2.1 — 2026-11-06

- Keep the registrar name stable across WHMCS registrar lists, domain selectors and module metadata; show the installed module version separately from `version.json`.
- Keep ZIP and unpacked public distribution metadata identical, with release checks that reject versioned product names and stale staged assets.
- Explain account/environment-specific domain-detail 404 responses without treating them as authentication failures, guessing ownership or changing domain state.

## 4.2.0 — 2026-11-06

- Synchronize domain lifecycle from EPP and redemption statuses; holds, pending transfers and deletion states no longer reactivate solely because expiry is in the future.
- Require positive sponsoring-registrar evidence before marking a domain transferred away. Poll explicit incoming transfer outcomes and report approved, rejected and cancelled transfers with current ownership checks.
- Return the WHMCS Domain information object with hold, redemption and server-lock state; throw on information errors as required by WHMCS.
- Recheck premium prices before registration, renewal and transfer. Compare exact decimal costs and configured currency, support fee and charge quotes, reject conflicting or missing quotes, and send supported EPP price agreements.
- Block premium terms beyond the API's verifiable one-year quote and charge-only premium renewals/transfers where the current API cannot enforce the agreement.
- Add client and administrator DNSSEC DS record management, modern digest validation, domain ownership/permission checks, CSRF protection, stale-form rejection, preservation of unrelated settings and read-back confirmation.
- Show account balance, credit limit, available credit, currency and freshness in Gateway SRS Manager. Add configurable low/critical available-credit alerts, administrator notices, email retries, escalation, recovery and deduplication for both authentication modes.
- Keep balance snapshots and alert history isolated by environment and credentials. Preserve stale values on API failure without inventing zero balances or recovery.
- Add manager API 2 and companion version 1.1.0. Install both module directories manually when upgrading from 4.1; future registrar updates continue to preserve the manager bootstrap.
- Expand offline regression coverage and opt-in read-only API checks. Authenticated OTE and real WHMCS acceptance remain deployment checks.

## 4.1.0 — 2026-11-06

- Add explicit portal-password and portal-issued JWT authentication, with encrypted WHMCS settings and API validation.
- Add isolated Live, OTE and Development origins; remove authentication against production in test modes.
- Replace session-wide bearer storage with an environment/account/credential-scoped process cache. Bound password re-authentication to one retry; never re-authenticate a supplied JWT with portal credentials.
- Add 30-day and urgent 7-day JWT warnings, expiry/rejection status, daily administrator emails and notification deduplication.
- Add daily GitHub stable-release checks, cached notices, release notes and an optional admin manager.
- Add signed update manifests, archive/file checksums, strict archive validation, compatibility checks, staged replacement, rollback and independent interrupted-update recovery.
- Update domain/contact routes to name/ID lookup, handle empty DELETE responses and current renewal action responses, and use the current pricing API's complete-list option.
- Preserve EPP codes during unrelated nameserver changes, support IPv6 glue and consolidate domain information reads.
- Avoid treating a missing domain or an API failure as proof of an outgoing transfer; keep unknown incoming transfers pending.
- Remove credential-bearing logs, hard-coded test/documentation credentials and hooks that logged cart data or created unattached contacts.
- Add deterministic release packaging, signing tools, restricted public staging and PHP test/build workflows.

The first installation of 4.1.0 and its public verification key is manual. The companion manager API is version 1; registrar self-updates preserve that recovery bootstrap. Authenticated automated acceptance checks are read-only and never contact production.
