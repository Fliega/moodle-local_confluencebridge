# Identity mapping

Confluence permissions belong to Atlassian accounts. Moodle has users. Something has to connect the two, and in **users mode** that something is the identity mapping. In groups mode you can skip this page.

## The two settings

Both live on the site, because every Confluence site can have a different answer.

**Identify people by** is the Moodle field to read.

| Choice | Typical use |
|---|---|
| E-mail | The default. Works if Moodle and Atlassian use the same address |
| Username | Your Atlassian logins are the same as Moodle usernames |
| ID number | Student or staff numbers |
| Phone 1/2, institution, department | Rare, but possible |
| Custom profile field | Anything you created under *Users, Accounts, User profile fields*. Shown by its name |

**The field contains** says what the value is.

| Choice | What happens |
|---|---|
| E-mail address | Moodle asks Confluence who owns that address |
| Atlassian account id | Moodle uses the value as is. No lookup |

## Which combination to pick

| Situation | Setting |
|---|---|
| Same e-mail in both systems and Atlassian shows it | E-mail, contains e-mail |
| Staff log in with SSO and the account id arrives as a claim | Custom field "Atlassian ID", contains account id |
| Atlassian hides e-mail addresses (the default for many orgs) | Account id field, or personal connection |
| Moodle e-mail differs from Atlassian e-mail (aliases, students with private addresses) | Custom field holding the Atlassian e-mail, contains e-mail |

The e-mail lookup is the fragile one. Atlassian lets each person decide who sees their address, and the lookup only succeeds when the address is visible to the connected account and matches exactly. If two people match, Moodle takes neither. The log says "no match" and the person simply gets no access. The account-id route has none of these problems.

## How to get account ids into Moodle

An account id looks like `5b10a2844c20165700ede21g` or `712020:1c0a…`. You can find one in a profile URL (`/people/<id>`). To fill a custom field at scale:

- Pass it as a claim from your SSO and map it in the authentication plugin.
- Import it with *Upload users* (CSV) and a column `profile_field_atlassianid`.
- Fill it with the web services, or from an Atlassian directory export.

## Personal connection

With an OAuth site, people can press **Connect my Atlassian account** in their Moodle preferences. Moodle reads their account id from Atlassian's `/me` endpoint and stores it as a *connected* match. This wins over everything else and it is never replaced by the automatic matching. It needs one click per person, which suits teachers and not 20,000 students.

## Order of precedence

1. Connected by the person (OAuth) or set manually: always kept.
2. Field value: looked up (or used directly) and stored along with a fingerprint of the value.
3. When the Moodle field changes, the fingerprint no longer matches and the account is resolved again on the next sync.

The global setting *Look up accounts by e-mail* switches the Atlassian lookup off. Then only account-id fields and personal connections work.

## What is stored

A row per user and site: the account id, where it came from (connected, manual, field) and a hash of the source value. The hash lets the plugin notice a change without keeping the e-mail. Everything is covered by the privacy API, so an export request lists it and a deletion request removes it.
