# Backup and restore

Written 1 Jan 2027, Phase 10 Part F. Every step below was tried on this computer, from one throwaway database server to another. **Nothing here was tried on Hostinger yet.** What Phase 11 still has to check is [at the end](#for-phase-11).

## The rules

- **Every day, kept for 14 days, and one before each upgrade.** This is the approved demo setting. Older ones are deleted.
- **A backup holds personal details and passwords.** Keep it private, outside the website and outside the project folder. The script refuses a folder inside either.
- **A restore never replaces anything.** It goes into a new, empty database. The old one stays as it is until the Owner says that it can go.

## What is in a backup

| File | What | Why |
|---|---|---|
| `database.sql` | The whole database, as it was at one moment | Orders, payments, points, accounts, menu, records |
| `photos/` | The menu photos that the owner uploaded | They aren't in the database |
| `settings.php` or `settings.env` | The site's settings, with the database password and `REFERRAL_KEY` | Without the same `REFERRAL_KEY`, a friend who was rewarded and left can be rewarded again |
| `contents.json` | A list of these files, with their size and a check number | So that damage is noticed |

The site's own files aren't in it. They are in Git.

## Make a backup

The café can stay open. Nobody has to wait for it.

```powershell
php scripts/backup.php make "D:\Backups\tto"
```

- **Good result:** "Made and checked", with the place of the new backup.
- **Anything else** is a message with the reason, and no backup is left. Half a backup is never kept.
- **Not during an upgrade.**

Look at an older one again, for example after copying it to another disk:

```powershell
php scripts/backup.php check "D:\Backups\tto\tto-20270101-090000"
```

## Upgrade the database

1. Make a backup, as above.
2. Close the site: give its settings file another name. Every page then says that something went wrong, and nobody can order.
3. Put the new site files in place, if there are any.
4. Run the upgrade.

   ```powershell
   php scripts/migrate.php
   ```

5. **"Applied"** or "Nothing to apply": give the settings file its name back and look at the site.
6. **"The upgrade stopped halfway":** don't try it again and don't repair it by hand. Put the earlier site files back, then restore the backup from step 1.

## Restore a backup

You need the backup, the settings file of the site, and a **new, empty database** (`utf8mb4`, `utf8mb4_unicode_ci`).

1. **Close the site.** Give its settings file another name, like `config.old.php`. Keep it.
2. **Make the new settings file** next to it, like `config.new.php`: a copy of the old one with only the name, user and password of the new database changed. `REFERRAL_KEY` stays the same.
3. **Restore.**

   ```powershell
   php scripts/backup.php restore BACKUP --settings=config.new.php --old=config.old.php
   ```

   The script first checks the backup. A damaged one is refused before anything changes. Then it loads the database, writes it out again to compare every table, puts missing photos back, and does [the last steps](#what-a-restore-brings-back-by-mistake).
4. **Read what it says.** It must end without an error. "NOT READY YET" means that the backup is from before an upgrade: follow what it says, then run

   ```powershell
   php scripts/backup.php after --settings=config.new.php --old=config.old.php
   ```

5. **Open the site:** give the new settings file the name that the site uses.
6. **Check:** sign in, look at the sales report of the last days, and place, pay and hand over one order.
7. **Tidy up by hand:**
   - Orders that were open at the time of the backup are open again. Close the ones that were already collected.
   - The script says how many orders are only in the old database. Decide with the café what to do with them.
   - Team members who changed their password after the backup have the earlier one again. Give them a new one.
   - If a menu change after the backup is missing, make it again.
8. **Emails stay off.** Switch them on at `/admin/news` only when the café is sure that everything is right.
9. **Delete the old database** only after the Owner agrees.

## What a restore brings back by mistake

The script does these last steps itself. They must be done **before** the site opens. Once the restored site has taken an order, the script refuses them.

| What comes back | What the script does |
|---|---|
| Accounts that customers deleted after the backup | Finds them in the old database's records and deletes them again |
| Emails that were still waiting in the backup, but were sent since | Switches emails off and takes all waiting ones off the list |
| Order numbers that were already given out | Starts after the last number of the old database. The same for customers, team members and tablets |
| Emails and messages that customers stopped after the backup | Stops them again |
| Team members and tablets that lost their access after the backup | Takes it away again |

**What is lost:** everything else that happened after the backup. So a reward, card or code that was used after it can be used again, and points from after it are gone.

## When the old database can't be read any more

Use `--without-old` instead of `--old=…`. Then:

- **Emails** are off, as above.
- **Order numbers** jump ahead by 1,000, so none is given out twice as long as fewer than 1,000 orders are missing.
- **Nobody knows who deleted their account or stopped emails after the backup.** With a daily backup that is at most one day. Before emails go on again, tell the Owner. If a customer asks, delete the account again on their request.
- **By hand:** switch off team members and tablets that lost their access since, at `/admin/team` and `/admin/devices`.

## Your own local database

`tto_local` waits for 8 upgrades (0025 to 0032). A copy was upgraded on a throwaway server without a problem: every old row stayed the same, and all pages opened. To do it on the real one, in the project folder:

1. Make a folder for backups outside the project.

   ```powershell
   New-Item -ItemType Directory -Force "D:\Backups\tto"
   ```

2. Make the backup. Go on only if it says "Made and checked".

   ```powershell
   php scripts/backup.php make "D:\Backups\tto"
   ```

3. Upgrade.

   ```powershell
   php scripts/migrate.php
   ```

4. **Good result:** "Applied", with the names of 8 upgrades. If it stops halfway, change nothing and tell Claude. The backup has everything.

## For Phase 11

Not possible on this computer, so still open:

| What | Why it matters |
|---|---|
| **Is SSH on (D5)?** | The scripts need a command line. Without it: export the database in phpMyAdmin with "Custom" and "Enclose export in a transaction", and copy `uploads/menu` and the settings file by hand. The deleted accounts then can't be deleted again by the script, so SSH is strongly preferred |
| **May PHP start other programs there?** | The website itself may not (`proc_open` is off). The script needs it on the command line. If it's off there too, use `mariadb-dump --single-transaction` directly, load with `mariadb`, then run only `after` |
| **Where the scripts go** | They expect the site in a folder `public` next to `scripts`, and must never be inside `public_html` |
| **Hostinger's own backups** | How often, how long, and whether one can be restored into a new database. Earlier notes say that they leave out the folder with the settings, so also keep `REFERRAL_KEY` in the Owner's password manager |
| **A daily backup, and deleting those older than 14 days** | Nothing does this by itself yet. A scheduled task on the hosting could |
| **One full rehearsal** on the test address, with these steps | Speed, rights and versions can differ |
| **The privacy page** | It must say that a deleted account stays in backups for up to 14 days. The wording is the Owner's |
