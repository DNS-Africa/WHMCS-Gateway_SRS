# Enable the Gateway SRS Manager addon

**Gateway SRS Manager** is the companion admin addon for the registrar module. It gives administrators:

- account balance, credit limit and available credit
- the status and expiry date of the portal JWT
- DNSSEC record management for any client domain
- **Install latest stable release**, **Restore previous version** and **Recover previous module** for signed module updates

The registrar works without the addon, but these pages, and the **Manage DNSSEC records** button for admins, need it.

## 1. Upload the addon files

The full `gateway_srs.zip` from [GitHub Releases](https://github.com/DNS-Africa/WHMCS-Gateway_SRS/releases) contains both directories. Extract it into the WHMCS root folder and check that this folder exists:

```
modules/addons/gateway_srs_manager/
```

> [!NOTE]
> One-click updates from the manager only replace the registrar directory. When the release notes say a release needs a newer manager, upload the full ZIP by hand.

## 2. Activate the addon

1. In the WHMCS admin area, go to **Configuration → System Settings → Addon Modules**.
2. Find **Gateway SRS Manager** and click **Activate**.

![Gateway SRS Manager in the Addon Modules list, activated](images/addon-modules.png)

## 3. Give administrator roles access

1. Still on **Addon Modules**, click **Configure** next to Gateway SRS Manager.
2. Under **Access Control**, tick each administrator role that should use the manager. This is normally **Full Administrator** only.
3. Click **Save Changes**.

![Access Control for Gateway SRS Manager with Full Administrator ticked](images/addon-access-control.png)

Each of those roles also needs the **Configure Domain Registrars** permission:

1. Go to **Configuration → System Settings → Administrator Roles**.
2. Click **Edit** on the role.
3. Under **Permissions**, tick **Configure Domain Registrars** and click **Save Changes**. WHMCS may ask you to confirm your password before it opens this page.

![The Configure Domain Registrars permission ticked on an administrator role](images/role-configure-domain-registrars.png)

> [!IMPORTANT]
> The manager can install module updates and change DNSSEC records, both of which can affect live domains. Only give access to roles you'd trust with the registrar settings.

## 4. Open the manager

Go to **Addons → Gateway SRS Manager**. You should see the installed module version, the token status and your account balance. Click **Check now** to refresh them.

![The Gateway SRS Manager page showing the account balance panel and JWT status (balance figures blurred)](images/manager-overview.png)

To manage a client's DNSSEC records, open the client's **Domains** tab and click **Manage DNSSEC records**. This opens the manager for that domain.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| Gateway SRS Manager isn't listed under **Addon Modules** | The `modules/addons/gateway_srs_manager/` folder is missing. Upload the full ZIP again. |
| **Addons** menu has no Gateway SRS Manager entry | Your role isn't ticked under **Access Control** (step 3). |
| "The Configure Domain Registrars permission is required." | Add that permission to your administrator role (step 3). |
| "A registrar update was interrupted. Recover the previous version before using the module." | Click **Recover previous module**, then reload the page. |
| Balance shows a currency alert | The module works in USD only. Ask Gateway SRS support to confirm your account reports its balance in USD. |

Deactivating the addon doesn't remove registrar settings or monitoring history. You can activate it again at any time.
