# Gateway SRS for WHMCS: help and how-tos

Step-by-step guides for setting up and running the Gateway SRS registrar module in WHMCS. For installation, authentication and a reference of every feature, see the [module guide](../README.md).

## How-tos

| Guide | Use it when |
| --- | --- |
| [Enable the Gateway SRS Manager addon](manager-addon.md) | You want the balance, DNSSEC, token status and one-click update pages, or an administrator can't open the manager. |
| [Sell premium domains](premium-domains.md) | You want to sell premium names, or a premium registration fails with a charge or premium-price error. |
| [Set low-balance alerts](low-funds-alerts.md) | You want an email before your Gateway SRS credit runs out. |
| [Sync your price list](price-sync.md) | You want WHMCS to import Gateway SRS costs and set your selling prices. |
| [Respond to connection and renewal alerts](connection-alerts.md) | You got an email or a red banner saying the API can't be reached, the login was rejected, or a paid domain isn't renewed. |
| [Show clients their domain lifecycle](domain-lifecycle.md) | You want clients to see when their domain stops resolving and what renewing costs, or they see **Not renewable online** after the expiry date. |

## What the module reports to Gateway SRS

Module versions after 5.0.0 send Gateway SRS a short installation report once a day and after you save the registrar settings. It helps Gateway SRS decide which WHMCS and PHP versions to support. The report contains:

- a random installation ID, created once and stored in your WHMCS configuration
- your WHMCS, PHP and module versions
- the account mode (Live, OTE or DEV) and the authentication method (password or JWT)

It never contains domains, clients, contacts, credentials, hostnames or URLs. It goes to the Gateway SRS portal you already use for your selected account mode, over the same connection as other API requests. Sending it never slows down or blocks registrar operations, and failures are only logged when **Debug** is on. There is no setting to turn it off.

## Before you ask for help

1. Check which module version you run. It's shown in **Addons → Gateway SRS Manager**, and in the registrar settings under **Configuration → System Settings → Domain Registrars → Gateway SRS**.
2. Turn on **Debug** in the registrar settings, repeat the action, and look in **Configuration → System Logs → Module Log**. Passwords, tokens and contact details are never logged.
3. For a connection problem, look in **Configuration → System Logs → Activity Log** and search for `Gateway SRS`. The module records there when the API stopped answering and when it came back. See [where failures are recorded](connection-alerts.md#where-failures-are-recorded).
4. Try the same action on a WHMCS connected to your Gateway SRS **OTE** account before you change anything on live.

Still stuck? Email [support@gatewaysrs.com](mailto:support@gatewaysrs.com) with the module version, the domain name, and the exact error text.
