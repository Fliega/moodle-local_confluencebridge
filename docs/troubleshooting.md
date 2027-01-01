# Troubleshooting

Start with *Activity log*. Each message says what Moodle tried and which call failed.

| Symptom or message | Likely cause | Solution |
|---|---|---|
| Test connection: 401 | Wrong e-mail or token, or the token expired | Create a new token, paste it again |
| Test connection: 403 | The account has no Confluence licence or no access | Invite it to Confluence |
| Test connection: 404 | Address is wrong, or has `/wiki` in it | Use `https://name.atlassian.net` |
| OAuth: 401 with a cloud id | The service account has not been connected, or a scope is missing | Press the connect icon in OAuth 2 services again, check the scopes |
| Creating the space fails with 403 | The account may not create spaces | Give it the *Create space* global permission |
| "The space ... does not exist" | Shared or existing space mode and the key is wrong | Check the key, or switch to own space |
| "A space with the key ... already exists" | Own space per course, but the key belongs to a space Moodle did not create for this course | Change the space key template, for example to `M{id}`. To use that space on purpose, add a rule for the course with *Existing space* |
| "The Confluence group ... does not exist yet" | The group has not been created | Create or provision it. The next sync picks it up |
| "... user(s) could not be matched to an Atlassian account" | Hidden e-mail, different address, field empty | See [identity mapping](identity-mapping.md) |
| "A page titled ... already exists in the space" | The title is taken and Moodle did not create it | Change the title template. Moodle will not overwrite it |
| "The space ... is outside what this course may link to" | Link refused by scope guard | Add the space to the rule's extra spaces, or link a page in the course space |
| "This page is no longer in a space that this course may use" | The page was moved, or its space was taken off the rule's extra spaces | Add the space to the list again, or link another page |
| "The course is hidden, so its page is not written" | Hidden courses are not published | Show the course and sync again |
| The site form asks for the token again | The site address changed. A stored token is used only for its own address | Paste the token again |
| "Could not remove permissions from the space" | Confluence could not be reached, or the account is no longer administrator there | Fix the cause. Moodle tries again every night |
| "Confluence could not be asked for all accounts" | An outage or a request limit during the search for accounts | Nothing to do. People with access keep it and are looked up again. People who have left lose it all the same |
| "Confluence limits the number of requests (429)" | Many courses were synchronised at once | Nothing to do. The sync goes on after the time Confluence asks for |
| "The address does not answer like Confluence" | A proxy, a sign-in page or maintenance answered instead | Open the site address from the Moodle server and check the proxy settings of Moodle |
| "The connected account may not see the permissions of the space ..." | The account is not administrator of the space | Make it administrator of the space. Moodle changes no permission until then |
| "... are looked up in the next run" | More than 200 people had to be looked up | Nothing to do. The next run follows in a minute |
| "The page was deleted in Confluence and is written again" | Somebody deleted the page or put it in the trash | Nothing to do. Moodle wrote it again. To stop this, change the rule |
| "Network error: SSL certificate problem" | The server does not trust the certificate. Often a proxy opens encrypted connections and shows its own | Set `curl.cainfo` in `php.ini` to a file that also holds the certificate of the proxy, for the web server and the command line |
| "Network error: The URL is blocked" | *HTTP security* of Moodle blocks the address or the port | Check *Site administration > General > Security > HTTP security* |
| "This page is in the trash of Confluence or has not been published yet" | Somebody deleted the linked page or took it back to a draft | Restore or publish it in Confluence, or remove the link in the course |
| Students read "This page cannot be shown right now" | Confluence did not give the page | Open it as a teacher, who sees the reason |
| "The course uses another space now" | The rule leads to another space | Nothing to do. Delete the page in the old space if nobody needs it |
| Nothing happens after a change | Cron is not running, or dry run is on | Run `php admin/cli/cron.php`, check Settings |
| Students still have access after unenrolment | Groups mode: the Confluence group still has them | Fix membership in your identity provider |
| Embedded page shows no images | Attachments are not proxied | Known limitation. Open the page in Confluence |

## Running one sync by hand

```
php admin/cli/scheduled_task.php --execute='\local_confluencebridge\task\sync_all'
php admin/cli/adhoc_task.php --execute
```

## Getting help

See [SUPPORT.md](../SUPPORT.md). In an issue, include the Moodle version, the message from the log and the rule
settings. Do not include tokens, cloud ids or account ids.
