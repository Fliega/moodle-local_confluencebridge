# Connecting Confluence

There are two sign-in methods. The API token is quicker to set up. OAuth 2.0 suits installations that need scoped
permissions and revocation per app.

| | API token | OAuth 2.0 (3LO) |
|---|---|---|
| Setup time | 5 minutes | 30 minutes |
| Needs | An Atlassian account | A developer-console app and an OAuth 2 service in Moodle |
| Expires | When you revoke it | Access tokens every hour, refreshed automatically |
| Lets people connect their own account | No | Yes |
| Suitable for | First tests, small installations | Large installations that need scoped permissions and revocation per app |

## Part A: the service account

Required for both methods.

1. Create a new Atlassian account for Moodle, for example `moodle-bot@your-organisation.example`. Do not use a personal
   account, because the connection ends when that person leaves.
2. Invite it to your Confluence site so it has a Confluence licence.
3. Decide what the account may do. It needs:
   - **Create spaces** (global permission), if you use "own space per course".
   - **Administer space** on the spaces it will set permissions for. It becomes the administrator of every space it
     creates, which is enough for spaces created by Moodle. For *existing* spaces (shared space or existing space modes)
     add it as space admin by hand.
   - **View** on any space you want to read pages from.
   - **Add pages** in the shared space, if you use that mode.
4. If you want Moodle to put people into **groups**, that is a Confluence admin right and out of scope for this plugin.
   The plugin gives groups access to spaces, it does not manage group membership. Use the identity provider for that.

## Part B: API token

1. Sign in as the service account at <https://id.atlassian.com/manage-profile/security/api-tokens>.
2. **Create API token**, give it a label like "Moodle", pick an expiry, and copy it. It is shown only once.
3. In Moodle: *Confluence sites, Add Confluence site*. Sign-in method: *E-mail and API token*. Enter the account's
   e-mail and the token.
4. Save and press **Test connection**.

The token is stored encrypted with Moodle's own encryption (`\core\encryption`). If your Moodle has no secret key set
up, set one first: *Site administration, Security, Site security settings, Encryption* describes it.

## Part C: OAuth 2.0 (3LO)

This method needs an app at Atlassian and an OAuth 2 service in Moodle.

**In the Atlassian developer console** (<https://developer.atlassian.com/console/myapps/>):

1. Create an **OAuth 2.0 integration**.
2. *Permissions*: add the **Confluence API** and the **User identity API**. Atlassian recommends classic scopes. The
   plugin needs roughly these:

   | Scope | Purpose |
   |---|---|
   | `read:confluence-content.all` | read pages |
   | `write:confluence-content` | create and update pages |
   | `read:confluence-space.summary` | find spaces |
   | `write:confluence-space` | create spaces and set space permissions |
   | `read:confluence-user` | look up accounts |
   | `read:confluence-groups` | find groups |
   | `read:me` | the "connect my account" button |
   | `offline_access` | refresh tokens |

   Scope names change. Check them against Atlassian's [scope
   reference](https://developer.atlassian.com/cloud/confluence/scopes-for-oauth-2-3LO-and-forge-apps), and add a scope
   if a call comes back as 401 or 403 although the account is allowed to do it.
3. *Authorization*: set the callback URL to `https://YOUR-MOODLE/admin/oauth2callback.php`.
4. *Settings*: copy the **Client ID** and **Secret**.

**In Moodle** (*Site administration, Server, OAuth 2 services, Create new custom service*):

| Field | Value |
|---|---|
| Name | Atlassian |
| Client ID / secret | from the console |
| Authenticate token requests via HTTP headers | off |
| Service base URL | `https://api.atlassian.com` |
| Scopes included in a login request | the scopes above, separated by spaces |
| Login domains | leave empty |
| Show on login page | **Do not display on login page** |

After saving, click *Configure endpoints* and set:

| Endpoint | URL |
|---|---|
| `authorization_endpoint` | `https://auth.atlassian.com/authorize?audience=api.atlassian.com&prompt=consent` |
| `token_endpoint` | `https://auth.atlassian.com/oauth/token` |
| `userinfo_endpoint` | `https://api.atlassian.com/me` |

Then *Configure user field mappings*: `email` to `email`, `name` to `firstname`. Atlassian's `/me` gives `account_id`,
`name`, `email`.

Finally press the **Connect to a system account** icon next to the service and sign in as the service account.

**Find the cloud id.** Open `https://YOUR-SITE.atlassian.net/_edge/tenant_info` in a browser. Copy the `cloudId` value.
OAuth calls go through `https://api.atlassian.com/ex/confluence/{cloudId}/...`, not through your site address, which is
why Moodle needs it.

**In the plugin**: add the site, choose *OAuth 2.0*, pick the OAuth 2 service, paste the cloud id, keep the normal site
address (it is used to build links), save, test.

## Part D: several Confluence sites

Repeat Part B or C once per site. Each site becomes its own row under *Confluence sites*. In every rule you choose which
site it talks to. Nothing is shared between sites: separate credentials, separate account matching, separate permission
records.

Typical layout:

| Site | Rule scope | Reason |
|---|---|---|
| `science-uni` | Category "Faculty of Science" | The faculty has its own Confluence |
| `bschool-uni` | Category "Business School" | The business school has its own Confluence |
| (any) | Whole site rule | Fallback, or none if unlisted courses should stay out of Confluence |

## Part E: groups for permissions

If you use *Give Confluence groups access*, create the groups before the first sync. Suggested names:
`moodle-{shortname}-teachers`, `moodle-{shortname}-assistants`, `moodle-{shortname}-students`. If your identity
provider (Entra ID, Okta, Google) provisions groups into Atlassian through SCIM, have it create groups with the same
pattern and populate them from Moodle cohorts or your student information system.

## Checking the connection

*Test connection* checks the address and the credentials. It does not check that the account may create spaces. A dry
run does not check it either. Run the first real sync on a test course and read the activity log. A 403 means the
service account lacks a permission, and the log says which call it was.
