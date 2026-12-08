# Respond to connection and renewal alerts

When WHMCS can't reach Gateway SRS, registrations, renewals and transfers don't reach the registry. If nobody notices, a domain that a client has paid for can expire and be deleted.

The module watches for three situations and tells your WHMCS administrators about each one by email and with a red banner on admin pages:

- the Gateway SRS API can't be reached
- Gateway SRS refuses the saved login
- a domain has a paid renewal invoice but isn't renewed at the registry

There is nothing to turn on. This page explains what each alert means and what to do about it.

These alerts are part of Gateway SRS **5.3.0 and later**. The module version is shown in **Addons → Gateway SRS Manager**.

## What you need

- The WHMCS **daily cron** running. The login check and the paid-renewal check run once a day.
- At least one administrator role with **System Emails** turned on. The alerts go to the administrators in those roles, and customers never see them. See [Make sure administrators receive system emails](low-funds-alerts.md#1-make-sure-administrators-receive-system-emails).

  ![The Email Messages setting on an administrator role, with System Emails highlighted. Here it is still unticked.](images/role-system-emails.png)

- A [private state directory](../README.md#private-state-directory) that both cron and web PHP can write to. The module keeps the alert history there.

## The API can't be reached

| | |
| --- | --- |
| **Email** | *URGENT: Gateway SRS API unreachable (LIVE)* |
| **Banner** | "WHMCS has not been able to reach the Gateway SRS API in the production environment since …" |
| **Sent when** | No request has been answered for 15 minutes and at least three requests have failed. |
| **Ends with** | One email, *Gateway SRS API reachable again (LIVE)*, when a request is answered again. |

![The red Gateway SRS notice at the top of a WHMCS admin page, above the menu bar. It says since when the API has not been reachable, and why.](images/alert-api-unreachable.png)

The banner appears at the top of every admin page, for administrators who may configure domain registrars. This one is from an OTE account. The email and the banner give the reason: DNS, a refused connection, a TLS (certificate) problem, a timeout, or a gateway error (HTTP 502, 503 or 504).

What to do:

1. From the WHMCS server, check that it can resolve and reach the API host named in the email on port 443. Check DNS, the firewall, and the server's CA certificates and clock.
2. If the server's network is fine, the problem may be on the Gateway SRS side. Contact [support@gatewaysrs.com](mailto:support@gatewaysrs.com).
3. When the *reachable again* email arrives, follow [After an outage](#after-an-outage).

The module notices an outage when one of its own requests fails; it doesn't poll the API. On a quiet WHMCS the alert can therefore arrive with the next cron run or admin action rather than 15 minutes after the outage began. A short outage (under 15 minutes, or fewer than three failed requests) is written to the Activity Log but not emailed.

## The login is rejected

| | |
| --- | --- |
| **Email** | *URGENT: Gateway SRS login rejected (LIVE)* |
| **Banner** | "Gateway SRS refused the saved portal username and password, or the account lacks API access. …" |
| **Sent when** | The daily cron's sign-in with the saved username and password is refused. |
| **Ends when** | The login works again: you save working settings, or the next daily check signs in. The banner then disappears. |

This check is for **Portal username and password** installations. With **Portal-issued JWT**, the token checks described in the [module guide](../README.md#expiry-and-release-monitoring) cover the same case.

What to do:

1. Go to **Configuration → System Settings → Domain Registrars**, click **Configure** next to **Gateway SRS**, and correct the username and password. If the portal account uses two-factor authentication, switch to a portal-issued JWT instead.
2. Click **Save Changes**. The module signs in when you save: if the login is still wrong, WHMCS shows the error and doesn't save.
3. Follow [After an outage](#after-an-outage) for the period the login was rejected.

An API that can't be reached is not reported as a rejected login. You get the *API unreachable* alert for that.

## A paid domain isn't renewed at the registry

| | |
| --- | --- |
| **Email** | *URGENT: Gateway SRS: 2 paid domains not renewed at the registry (LIVE)* |
| **Banner** | "2 domains have a paid renewal invoice but are not renewed at the registry: …", with links to the first five domains |
| **Sent when** | The daily cron finds a domain with a renewal invoice paid in the last 180 days whose expiry date **at the registry** has passed or is within 7 days. |
| **Ends when** | The domain is renewed, closed in WHMCS or moved to another registrar. |

![The red Gateway SRS notice listing two domains that have a paid renewal invoice but are not renewed at the registry, each with how long ago it expired or when it expires.](images/alert-paid-not-renewed.png)

WHMCS only reports a renewal that it tried and that failed. A renewal that was never sent leaves no error anywhere, so this check compares your paid invoices with the registry's own expiry dates. The email lists each domain with its invoice, payment date, registry expiry date and whether the registry already has it pending deletion.

What to do:

1. Open each domain in WHMCS (the banner links to the first five; the email lists all of them) and use **Registrar Commands → Renew**, or renew it in the Gateway SRS portal.
2. Do it straight away for a domain that has already expired. After expiry the registry deletes the domain, and someone else can then register it.
3. Find out why the renewal wasn't sent. The usual causes are: automatic renewal on payment is switched off (**Configuration → System Settings → General Settings → Domains**), the invoice was paid after the domain expired, or the renewal failed and the error is in the Activity Log.

Each domain is emailed **once**. It stays in the banner until it's renewed. The check looks at up to 50 domains a day, soonest expiry first.

## Error messages on a single command

A registration, renewal or transfer that fails shows the reason on the domain page:

| Message | What it means |
| --- | --- |
| "Cannot connect to Gateway SRS: … (cURL error *N*). Nothing was sent to the registry, so it is safe to retry once the connection works." | The connection was never set up (DNS, refused, TLS or connect timeout). Fix the connection and run the command again. |
| "Cannot connect to Gateway SRS: … The registry may still have processed the request: check the domain before retrying." | The request was sent but no answer came back. Click **Sync** on the domain, or look it up in the Gateway SRS portal, before you try again. |
| "Gateway SRS answered the renewal without the registry's confirmation (HTTP 200), so it is not recorded as done. …" | The reply wasn't the registry's confirmation, for example an empty page from a proxy between WHMCS and the API. The same message exists for transfers and registrations. Check the domain in the portal before you try again. |
| "Gateway SRS refused the portal login: too many logins from this server or for this username in the last minute (HTTP 429). …" | Gateway SRS allows only a few portal logins a minute for each server and each username. Nothing was sent to the registry. The module waits a minute before it logs in again and then reuses that login in every WHMCS process until the token is close to expiry, so this clears by itself. If it keeps coming back, check whether another system logs in with the same portal username, or switch the registrar settings to a portal-issued JWT, which needs no login. |
| "The registry is busy (session limit reached). Retry in a few minutes." | The registry has no free session for the command right now. Run the command again in a few minutes. |

## Where failures are recorded

- **Activity Log** (**Configuration → System Logs → Activity Log**). Always on. The module writes a line when an outage starts and ends, and one for each paid domain it finds unrenewed. Search for `Gateway SRS`.
- **Module Log** (**Configuration → System Logs → Module Log**). Records each failed request with the cause and the cURL error number, when WHMCS module logging is on. Passwords, tokens and contact details are never logged.
- **Domain synchronisation cron email**. When a sync fails because of the connection, the error starts with `cURL error:`. WHMCS uses that prefix to stop calling a registrar that's down for the rest of the run.

## After an outage

Commands sent while Gateway SRS couldn't be reached were not carried out. WHMCS doesn't repeat them by itself.

1. Open the **Activity Log** and find the outage's start and end lines. They give the period in UTC.
2. Look for failed domain registrations, renewals and transfers in that period, and for paid domain invoices from it.
3. Run each one again from the domain's **Registrar Commands**. If the error said the registry may have processed the request, click **Sync** first.
4. Over the next days, watch for the *paid domains not renewed* email. It catches renewals that were missed.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| No alert emails arrive | Check that at least one administrator role has **System Emails** ticked, and that WHMCS can send email. A failed alert email is sent again at the next opportunity. |
| The *API unreachable* banner stays after the connection is fixed | It clears when the next request is answered. Open **Addons → Gateway SRS Manager** and click **Check now**. |
| The outage email names a different environment than you expect | Alerts are tracked per **Account Mode** (Live, OTE or Development). Check which mode the registrar settings use. |
| A domain in the *not renewed* email was renewed in the portal | The list refreshes with the next daily cron, and the domain then drops out. |
| The Module Log shows "API health tracking unavailable" | The module can't write to its state directory, so it can't keep alert history. See [Private state directory](../README.md#private-state-directory). |
