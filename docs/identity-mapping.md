# Identity mapping

Confluence permissions belong to Atlassian accounts. When a rule gives access to individual people (**users mode**),
Moodle needs the Atlassian account of each person. This page describes how accounts are matched. It does not apply to
groups mode.

## The two settings

Both belong to the Confluence site, because each site can use a different method.

**Identify people by** is the Moodle field to read.

| Choice | Typical use |
|---|---|
| E-mail | The default. Works if Moodle and Atlassian use the same address |
| Username | Atlassian logins are the same as Moodle usernames |
| ID number | Student or staff numbers |
| Phone 1/2, institution, department | Rarely used |
| Custom profile field | Anything you created under *Users, Accounts, User profile fields*. Shown by its name |

**The field contains** says what the value is.

| Choice | What happens |
|---|---|
| E-mail address | Moodle searches Confluence for the account with that address |
| Atlassian account id | Moodle uses the value as is. No lookup |

## Which combination to pick

| Situation | Setting |
|---|---|
| Same e-mail in both systems and Atlassian shows it | E-mail, contains e-mail |
| Staff log in with SSO and the account id arrives as a claim | Custom field "Atlassian ID", contains account id |
| Atlassian hides e-mail addresses (the default for many orgs) | Account id field, or personal connection |
| Moodle e-mail differs from Atlassian e-mail (aliases, students with private addresses) | Custom field holding the Atlassian e-mail, contains e-mail |

The e-mail lookup is the less reliable method. It searches Confluence for the full name of the person and compares the
e-mail addresses of the results. Atlassian lets each person decide who sees their address, so the lookup succeeds only
when the address is visible to the connected account and matches exactly. Otherwise the person gets no access, and the
log shows how many people could not be matched. At most 200 lookups are made per run; the next run follows a minute
later and goes on with the others. Fields with account ids do not have these limits.

## How to get account ids into Moodle

An account id looks like `5b10a2844c20165700ede21g` or `712020:1c0a…`. You can find one in a profile URL
(`/people/<id>`). To fill a custom field for many users:

- Pass it as a claim from your SSO and map it in the authentication plugin.
- Import it with *Upload users* (CSV) and a column `profile_field_atlassianid`.
- Fill it with the web services, or from an Atlassian directory export.

## Personal connection

With an OAuth site, people can press **Connect my Atlassian account** in their Moodle preferences. Moodle reads their
account id from Atlassian's `/me` endpoint and stores it as a *connected* match. This wins over everything else and it
is never replaced by the automatic matching. Each person has to do this once, so it suits teachers better than large
numbers of students. The sign-in at Atlassian is only used to read the account id and is not kept.

**Disconnect** on the same page removes the match and queues a sync of the person's courses, so the access given to that
account is taken back within minutes. After that the profile field decides again. If it leads to an account, that account
gets the access, even if it is the one that was just disconnected; the page says so before people disconnect. To keep a
person out for good, clear their field, or do not give their role access in the rule.

## Order of precedence

1. Connected by the person (OAuth) or stored as a manual match in the database: always kept. There is no page for
   entering manual matches.
2. Field value: looked up (or used directly) and stored along with a fingerprint of the value.
3. When the Moodle field changes, the fingerprint no longer matches and the account is resolved again on the next sync.

The global setting *Look up accounts by e-mail* switches the Atlassian lookup off. Then only account-id fields and
personal connections work.

## What is stored

A row per user and site: the account id, where it came from (connected, manual, field) and a hash of the source value.
The hash lets the plugin notice a change without keeping the e-mail. Everything is covered by the privacy API, so an
export request lists it and a deletion request removes it.
