# Finance Manager manual

[Português](MANUAL.md) · [Español](MANUAL.es.md)

The manual is also available inside the system, under "Manual", in your account menu.

1. [Everyday use](#1-everyday-use)
2. [Use it on your phone](#2-use-it-on-your-phone)
3. [Access and security](#3-access-and-security)
4. [Backup](#4-backup)
5. [Install](#5-install)
6. [Update](#6-update)
7. [When something goes wrong](#7-when-something-goes-wrong)

## 1. Everyday use

### Organizations

An organization sits above the spaces and works like a separate system, with its own people, spaces, backups and audit log. Only the system administrator creates organizations, in Administration, and chooses who administers each one. If you updated from an earlier version, everything is in the organization "Principal", which can be renamed.

- **Organization administrator:** enters all the spaces, creates, changes and deletes spaces, and takes care of people and backups. There can be more than one, and there must be at least one. They can't delete the organization.
- **Member:** only enters the spaces they were given access to.

The same person can be in several organizations with a single login. In that case, choose the organization and then the space. The organization's page is in the account menu. Inviting other people is optional.

### Spaces

Each space has its own accounts, cards and people. Use one for your home and another for your business, for example. Only the organization's administrators create spaces, in Spaces > "Create space".

### First steps

Under Accounts, add each account with today's balance. Under Cards, enter the closing day and the due day (a nickname is enough, don't type the card number). Then add under Recurring what repeats every month, and add the rest as it happens.

### Accounts

Enter the name, the type, the opening balance and its date. Only entries from that date on count toward the balance. If the account is overdrawn, use a minus sign.

### Month

Shows the opening balance, money in, money out and the closing balance (or the expected one, for the current and future months). A card purchase counts as money out in the month the statement is due. Paying a statement and transferring between accounts are neither money in nor money out. To see just a part, filter by account, category or person. Pending items have a "Mark paid" (or "Mark received") button, and the current month warns you about anything left unpaid in earlier months.

### Add

Choose expense, income or transfer. The amount accepts sums, like `70+138.50`. Card purchases can be split into installments and go to the right statement based on the closing day. Future dates stay pending until someone marks them as paid. "Save and add another" opens the next one right away.

### Correct or delete

Click the entry, on the month page or in the statement, change what you need and save. For a purchase in installments, choose whether the change applies only to that installment or also to the next ones. Date, card and statement month change only in the open installment. A later installment in a statement that already has a payment stays as it is, and the system tells you how many did. Changing or deleting a purchase in a statement that already has a payment asks you to confirm, naming the statement. A new purchase in it, or an undone deletion, is saved right away, and the system tells you how much is left to pay or became credit.

To remove it, use "Delete entry". If that was a mistake, click "Undo", which appears right after. It doesn't appear when you also delete the next installments. If the account was archived or now starts after the entry, the system asks you to fix the account before undoing.

If someone else saves the same entry while you are editing, the system warns you, shows what is saved and only replaces it with your values if you save again.

### Recurring

These repeat every month. When you change the amount or the due day, the change applies from the date you enter and doesn't touch what was already paid or edited by hand. The ones in a bank account stay pending until someone marks them as paid, and the ones on a card go straight to the statement. "End" stops the repetition.

### Cards and statements

Under Cards, click the card's name to open the statement and use the bar of months to see the others. Purchases made from the closing day on go to the next statement. When you change the card's days, existing purchases stay in the statement they are in.

To pay, open the statement, choose the account, the date and the amount and click "Pay". The account must be in the card's currency. You can pay just a part, and the rest stays open. If the payment or the refunds exceed the purchases, the surplus becomes a credit and reduces the same card's next statements until it runs out. If you made a mistake, delete the payment in the statement itself and record it again.

### Meal allowance

Under Cards, choose "Meal allowance", enter the monthly amount and the deposit day and, if the card already has money on it, the opening balance. The deposit is added to the balance by itself every month (on the last day, in shorter months), with no need for Cron. To take off a purchase, add an expense and choose the allowance: it leaves the balance on the day of the purchase, with no statement. Whatever is left carries over to the next month. When you change the amount or the day, deposits already received stay as they are. If one deposit comes in different, correct just that one on the month page. The allowance can't make transfers or pay statements, and on the month page it has its own table, outside the totals. Reports include it, with a note saying how much. In the Brazilian income tax summary, the deposits do not count as income. To archive it, the balance must be zero, and the deposits stop.

### Categories

Each space has its own, split into expenses and income. Under Categories you can create, rename and archive them.

Standard categories (the ones that come with the system and the ones the spreadsheet import creates by itself) show up in each person's language, on every screen and in exported files. Custom ones stay as they were typed. Renaming a standard category makes it custom, and going back to the standard name undoes that.

### Archive

An account, wallet, card, category, loan or investment you no longer use can be archived. It disappears from the lists you choose from, and its old entries stay. Accounts and wallets need a zero balance, and active recurring entries that use the item must be ended or changed first. "Reactivate" undoes it.

### Loans and investments

The principal doesn't count as money in or out, only interest does. For investments, enter the current value from time to time to see the result. In the IRPF summary, an investment is shown at cost: each withdrawal takes its proportional share of it, based on the last value entered, so enter the value before withdrawing.

For a loan, click its name and use "Record transaction" at each payment, entering how much of it is interest. For something old, choose "Don't change account balances". The amount lent can only be deleted after the payments that depend on it, and a payment can't be dated before the money it pays back.

### Vehicles

In Vehicles, add each car or motorcycle with its name, make, model, plate and tank capacity. If you have more than one, choose which to see at the top of the page.

- **Refueling:** enter the date, the odometer, the fuel and two of these values: liters, price per liter and total amount. The third is calculated right away. If you change the calculated one, the price per liter adjusts; if you change the price itself, the liters adjust. The price is already filled in from the last refueling in the space with the same fuel, so you only need to type the total or the liters. If you used more than one fuel, open "Another fuel in the same refueling" (up to three). Check "I filled the tank" when you fill it up.
- **Maintenance:** check one or more services from the same invoice. The invoice total is the sum of the amounts and fills in as you type. The amount of each service is optional: if any has no amount, type the total. For a service that is not on the list, type its name in "Other service": it applies to that invoice only. The types on the list are the same across the whole system, and the [system administrator](#system-administration) creates, renames and archives them.
- **Other expense:** IPVA (vehicle tax), registration renewal, insurance, traffic fine, toll, parking or another name you type.
- **Odometer:** use "Record odometer" to save the mileage without an expense. The number has to fit between the earlier and later records.

**Accounts:** every vehicle expense appears in the accounts with the name Vehicles, in the Vehicle category, and the details stay only here. It goes to the account or card you choose, in installments if it is on a card, and counts only once in the month and in the reports. To correct or delete it, open the vehicle record (clicking the entry on the month page takes you there). If the change affects an installment in a statement that already has a payment, the system shows which ones and asks you to confirm before saving or deleting. A new record, or an undone deletion, is saved right away, with a note of what is left to pay on the statement. Check "Do not add to the accounts" for an old expense or one already added in another way.

**Average:** it is calculated between two full tanks, dividing the kilometers by the liters added after the first one. Partial refuelings add to the stretch. If you forgot to record a refueling, check that on the next one: only that stretch has no average. The average of each fuel uses only the stretches in which at least 95% of what was burned was that fuel, based on what was in the tank. That is why the first stretch after switching fuels is usually left out.

**Cost per km:** in the year summary, it is the sum of all expenses divided by the kilometers driven. "Fuel per km", at the top, counts only fuel.

**Ethanol or gasoline:** when the vehicle has an average for both, the page shows how far ethanol goes compared with gasoline in it and says which one pays off at the latest prices you paid.

**Charts:** in "Over time", see fuel spending, all expenses, fuel economy and the price per liter of each fuel by month, for the last 12 or 24 months or since the beginning (by year when it is more than three years). Hover over or tap the chart to read the values.

**PDF:** "Download PDF" includes the averages, the charts, the reminders and the records of the chosen year. With "All", it has the whole history.

**Reminders:** in "Create reminder", choose the service and enter the date, the odometer or both (whichever comes first counts). It can repeat every so many months or kilometers. The notice appears 15 days or 500 km before, whenever someone in the space enters the system, and becomes "Maintenance overdue" after the day or the mileage. "Record maintenance", in the notice itself, opens the form for that vehicle with the service checked. When you save, the reminder ends or moves to the next time. Those who can add entries in the space also get an email when the maintenance is coming up and another if it becomes overdue, if [email](#email-optional) is set up. The mileage notice depends on the odometer readings you record.

### Reports

Filter by period, type, category, account, person or text, and download as CSV or PDF. The summary for the Brazilian income tax (IRPF) uses only income and expenses in reais, counts card purchases once the statement has been paid in full, shows assets in other currencies unconverted, and lists cryptocurrencies at their cost in reais, with the group 08 code. It is only an aid: the official income statements and receipts prevail.

These also have "Download PDF": the month (with the chosen filters), the card bill, loans and investments (the list and each one), the cost and sales of cryptocurrencies, vehicles, the space's change log and the organization's audit log.

### Currencies

The currency chosen in Language, currency and appearance applies to the accounts, wallets, cards, loans and investments you create from then on. What already exists stays in the currency it was created in, which can't be changed. Each entry follows the currency of its account or card. The system does not convert amounts or add up different currencies: the month highlights your currency and lists the others in a table, and the report covers one currency at a time.

### Transferring between currencies

Enter the amount going out and the amount coming in, converted by you. For example, R$ 1,000.00 goes out and BTC 0.002 comes in.

### Wallets

They hold cash or cryptocurrencies and take entries and transfers just like accounts. With "It is a cryptocurrency wallet" checked, choose one of the ten in the list. Unchecked, the wallet uses your currency. The type and currency can't be changed later: if you make a mistake, create another wallet and archive the wrong one (with a zero balance). Crypto amounts accept up to 8 decimal places.

### Cost of cryptocurrencies

For the Brazilian income tax, enter in reais the cost of what comes into the crypto wallets, including purchase fees. A purchase paid from an account in reais already uses the amount that went out, and you can change it. For purchases in another currency, swaps from another crypto or amounts received, type what it was worth in reais on that day. The field can be left empty and filled in later: in Wallets, click the cost to see each movement and what is missing. The system uses the average cost of each cryptocurrency across the wallets of the space. Sales, spending and fees in crypto take their proportional share; moving between wallets of the same crypto changes nothing. It does not calculate tax on gains from selling or swapping.

### Cryptocurrency prices

In Wallets, each crypto wallet shows its current value in your currency. The system fetches prices when someone opens the page and the stored ones are more than an hour old, and shows their date and time. If the service doesn't answer, the last prices are kept. Prices come from Kraken and exchange rates from Coinbase. The server only asks for the price list: none of your data is sent. Six currencies have no rate in that service (KPW, SLE, STN, VED, XCG and ZWG), and for them the value appears in US dollars. Prices don't change costs or entries.

### Crypto sales in the month

In Wallets > See sales by month, the system adds up in reais what went out in sales, swaps or payments and compares it with the Brazilian exemption limit of R$ 35,000.00 per month. A sale into an account in reais uses the amount that came in, and a swap uses the cost of the crypto that came in. For anything else, type the value in reais on that day (zero for a network fee). The limit is per person and does not apply to exchanges abroad.

### People

Viewers can only look. Editors can also add and change entries. Space administrators can also invite people, import spreadsheets and make backups. Inviting or promoting an administrator asks for your password. To leave a space, open People and click "Leave space".

The organization's administrators enter all of its spaces, and their role only changes on the organization's page. For everyone else, under People, pick someone from the organization in "Give access" or invite them by email.

### Invitations

The link goes only to the invited email and is valid for 7 days, as long as whoever sent it administers the space or the organization. People who already have an account also find the invitation in Spaces, without the link. An invitation to a space also puts the person in its organization. If the email isn't sent, the system administrator generates the link in Administration > Invitations without email.

### Change log

Under People > Change log, the space's administrator sees what each person did in it and when. The details stay in the language of whoever made the change.

### The organization's audit log

On the organization's page, click "Audit log". It brings together the records of all spaces, people and backups. The organization's administrators see everything. The system administrator sees the audit log of every organization, but "financial data" appears in place of amounts and entry descriptions. Sign-ins, passwords and general settings are in the system audit log, in Administration.

Each record carries a code calculated from its content, the code of the previous record and a key that exists only in `app/config/config.php`. The page redoes the math every time it opens. If someone changes, deletes, inserts or reorders a record in the database, it shows where that happened. The system keeps a copy of the last code in `app/storage/auditoria`, so it also notices if the newest records are deleted.

- **What the chain doesn't prevent:** someone with access to both the database and the server's files can rebuild the whole chain. To notice that, keep the seal outside the server.
- **Seal:** it is the code of the last record. Copy it from the audit page or get it by email every week (only the organization's administrators receive it, and you can turn it off on its page). The "Send now" button, on the same page, emails it right away only to you, as a test. If there is a timestamp, the file of the newest one is attached, with the code it signed. To check one, paste it under "Check a seal". If anything before it changed, it doesn't match.
- **Timestamp:** once a day, the system sends DigiCert, an external service, a summary of the seal of each audit log that changed, and gets it back signed with the date. No name, amount or description is sent. So whoever rebuilds the chain can't get a timestamp with an old date. The page shows the newest and the oldest, and in "See the timestamps" you check and download each one. Whoever controls the server can delete the timestamps, so keep the ones that arrive in the weekly seal email somewhere else, or download some. The system administrator turns this on and off in Administration > Audit log timestamp.
- **Checking a saved timestamp:** first paste the code that came with it under "Check a seal". To check the signature without relying on the system, use the OpenSSL program. Save the code in `selo.txt`, with no extra space or line, copy the file `app/certs/digicert-trusted-root-g4.pem` to the same folder and run `openssl ts -verify -data selo.txt -in carimbo-2-45.tst -token_in -CAfile digicert-trusted-root-g4.pem`, with your file's name. The right answer is "Verification: OK".
- **Filters and CSV:** filter by person, space and period, and download the result as CSV. The file has each record's code and follows the same rule as the screen: people who don't see the financial data don't get it in the file either.
- **Older records:** those that already existed when version 0.12.0 was installed joined the chain as they were. The page shows how many there are and since when the guarantee applies.

### Import a spreadsheet

In the space, open People > Import spreadsheet (administrators only). The file goes to a preview and nothing is saved until you click Import. The same page has "Undo import", which deletes everything that came from the spreadsheet, including what you corrected later. A recurring entry that you moved to another account stays, as a normal entry.

### Deleting a space

The organization's administrators can delete one, on the space's People page, under "Delete this space". The screen shows who loses access and asks for your password and the phrase "I confirm that I want to delete the space" followed by its name. The entries and the automatic backups of that space are gone. The organization's audit log stays, without the space's financial details, which don't come back even if it is restored.

Before that, the system stores one last backup in `app/storage/backups` and tests restoring it. If anything fails, nothing is deleted. In a space with many entries, this can take about a minute. That backup appears in Spaces > "Restore a backup", for the organization's administrators and for the system administrator. Only the system administrator can delete it, with the password and a phrase, and that cannot be undone. If the space is restored, it goes back to the people who were in it and are still in the organization, with the same roles.

### Suspending or deleting an organization

Only the system administrator does this, on the organization's page. Both ask for the password.

- **Suspend:** no one opens the spaces, automatic backups stop and invitations don't work. The data is kept, and "Reactivate organization" brings everything back as it was.
- **Delete:** also asks for a phrase and deletes all the spaces. Before that, the system stores a backup of the whole organization in `app/storage/backups`, and if it fails, nothing is deleted.

In Administration > Deleted organizations you restore the organization, with the same spaces, people and roles, or delete its backup for good. Restoring doesn't give access to anyone who didn't have it. If a space has a password on its backups, it comes back as a deleted space, and the organization's administrators restore it with the password. The audit log of a deleted organization stays in Administration. The organization's backup can only be restored on this installation.

### Language, currency and appearance

Each person chooses the language (Portuguese, English or Spanish), the currency, the color and a light or dark background. Changing the language changes the currency too: Brazilian real for Portuguese, US dollar for English and, for Spanish, you choose from the list. After that, any currency works with any language. In every theme, income is blue, expenses are red and investments are turquoise.

- What you typed is not translated, and the amounts of each account stay in its currency.
- In English, amounts use a decimal point (`1,234.56`) and the CSV is separated by commas.

### Manual and About

The "Help" link, at the top of the screens, opens the manual in another tab, at the topic of that screen. Your account menu has this manual and the About screen, with the installed version, the author, the license and the libraries used.

## 2. Use it on your phone

The system works in the phone's browser and can be installed on the home screen, without an app store.

- **Android (Chrome):** open the system, tap the browser menu (three dots) and "Add to Home screen" or "Install app".
- **iPhone (Safari):** open the system, tap Share and "Add to Home Screen".
- **Computer (Chrome or Edge):** use the install icon in the address bar.

On a phone, the Month, Add, Cards and Reports shortcuts are at the bottom, and everything else is under "Menu". Next to the amount, the "+" button helps you add up, because the numeric keypad doesn't have that sign.

The system needs an internet connection. No screen and no financial data is stored on the device. Without a connection, you only see a notice.

## 3. Access and security

### Sign in

Signing in asks for your password and the six-digit code from the authenticator app. Without your phone, type a recovery code instead. Each one works once.

If you forget your password, click "I forgot my password" on the sign-in screen. The link arrives by email and is valid for 1 hour. This only works if email sending is set up.

### Password and recovery codes

Under Security you change your password (at least 12 characters) and generate new recovery codes. Both ask for your current password and a code from the app. Changing the password ends your other sessions, and generating new codes cancels the previous ones. With [email](#email-optional) set up, the system tells you when the password changes or when two-step verification is turned off from the hosting. The same screen shows your open sessions and your account's recent activity.

On the same screen you change your account email, with your current password and a code from the app. The system sends a link to the new address, which is valid for 1 hour and must be opened while you are signed in. The change only happens after that confirmation, ends your other sessions and notifies the old address. It needs [email](#email-optional) to be set up.

### Sessions

There are two kinds of session. The **system administrator** is whoever installed it. **Users** are everyone else, including people who administer an organization or a space.

- **Users:** the session lasts the time set in Administration > Users' session (8 hours by default, at most 42 days) and continues after closing the system or the phone app. On a computer that other people use, click "Sign out" when you finish.
- **System administrator:** the session lasts 8 hours, whether in use or not, and closing the last tab signs you out. With two tabs open, closing one keeps the other. Going to another site in the same tab also signs you out, after about 30 seconds. On a phone, switching apps doesn't sign you out, but closing the app from the recent apps list does. The iPhone may also close an app left in the background.
- With 10 minutes left in any session, a notice appears with the button "Renew for 2 hours". It comes back 10 minutes before the end of each renewal. Renewals add at most 24 hours beyond the session's time, and after that you need to sign in again. Renewing doesn't erase what you are typing.
- If someone loses their phone, the system administrator opens Administration > System users and clicks "End sessions".
- If the browser crashes or the device suddenly turns off, use Security > "End the other sessions".
- The browser needs JavaScript turned on.
- `app/config/config.php` holds the database password and the key that protects the authenticator. Don't publish or send that file. Without it, a copy of the database can't restore the sign-ins.

### System administration

The Administration screen only appears for whoever installed the system. It has the [organizations](#organizations) and the system audit log, the [length of the users' session](#sessions), how many [automatic backups](#automatic) to keep and their schedule, the [invitations](#invitations) without email, the service types for [vehicles](#vehicles) and the system users.

Administering the system doesn't give access to financial data. To enter an organization, the system administrator must be added to it. They can add themselves, with their password, and that stays in the organization's audit log, visible to its administrators.

Under "System users", the system administrator deletes a person's account, with their password and a phrase. The person leaves all organizations and spaces right away, and this cannot be undone. Entries stay, with no one assigned. The name in the audit log and the email in existing backups also stay: the audit log is chained and cannot be changed, and backups go away as they are replaced or deleted. The only administrator of an organization can only be deleted after someone else takes over.

## 4. Backup

### Automatic

The organization's administrators choose the frequency for each space on its page: off, every day, every week (default) or every month. The system keeps the 10 most recent ones for each space, and the system administrator can change that number (1 to 60) in Administration > Automatic backup. Lowering the number immediately deletes the backups above it, in all organizations. That is why it asks for the password and is recorded in the system audit log.

The backup is made on the first visit after it is due. If no one signs in, nothing happens. To make it even without visits, schedule it in cPanel:

1. In Administration > Scheduling in cPanel, click "Copy command".
2. In cPanel, open "Cron Jobs" and choose "Once Per Day".
3. Paste the command and save. The next day, the panel shows when the schedule ran.

The command carries a key, which is only good for starting these tasks. Up to version 0.14.2 it was part of the address, which the hosting keeps in its access logs. An old schedule keeps working, but it is better to replace it: click "Generate a new key", copy the command again and replace it in cPanel. The previous key stops working immediately.

The files are in `app/storage/backups`, closed to the web. The space's administrator downloads them in People > Back up. Downloading asks for your login password. They are on the same hosting as the system, so they don't protect you from losing the hosting account: download one from time to time and keep it somewhere else.

### Password for the automatic ones (optional)

In People > Back up, the space's administrator sets a password for its automatic backups. It also applies to the last backup, made if the space is deleted. The system doesn't store this password: **if you forget it, no one can open the backups made with it**. Write it down somewhere safe. When you set it, you choose whether the backups already stored without a password get it too. Changing the password applies to the next backups, and each older file still opens with the password it was made with.

### Manual

In the space, open People > Back up (administrators only), enter your login password, choose a password for the file (optional, but recommended) and keep the file outside the hosting. Each file covers one space: if you use several, download one for each. The system reminds you after 30 days without any backup, automatic ones included.

### Restore

Open Spaces > "Restore a backup" (the organization's administrators only). The screen lists the backups stored on the server for the organization's spaces, and also accepts a file from your computer. Pick one, enter your login password and type "restore backup" to confirm. If the backup has a password, the screen asks for it too. The backup becomes a new space, with "_restored" at the end of its name, and nothing that exists changes. Give the other people access again. The file also works on another installation. A backup with a password gives the new space the same password for its automatic backups. An open backup stored on the server follows the current password of the space it came from. The automatic backup frequency is also kept.

### Copy the whole system

To save everything at once, with sign-ins and the audit log, copy the database in cPanel ("Backup") together with the file `app/config/config.php`. Without that file, the sign-ins don't come back and the audit log doesn't match. If you ever restore that copy of the database, see [The audit log doesn't match](#the-audit-log-doesnt-match).

## 5. Install

You need PHP 8.4 or newer, MariaDB 12.3.2 or newer and HTTPS on your domain. Nothing here uses SSH or a command line.

### PHP

In cPanel, open "MultiPHP Manager" or "Select PHP Version" and choose 8.4 or newer. Turn on the `pdo_mysql` and `openssl` extensions. `mbstring` is recommended; without it, the system uses a replacement, which needs `iconv`. To import spreadsheets, also turn on `xmlreader` (some servers list it only as `xml`).

### Database

Open "MySQL Databases" (it has this name even when the server is MariaDB).

1. Create an empty database.
2. Create a user with a password generated by cPanel.
3. Add the user to the database with "All Privileges".
4. Write down all three in full, with your account's prefix (for example, `account_finance`).

### Files

There are two ways. Pick one.

- **ZIP:** in File Manager, open `public_html`, upload the ZIP and use "Extract". This creates the folder `public_html/financeiro`, which you can rename before installing. Delete the ZIP from the server afterwards.
- **cPanel Git:** open "Git Version Control" and click "Create". Leave "Clone a Repository" on, enter `https://github.com/ljbernardi/webfinance.git` as the "Clone URL" and `public_html/financeiro` as the "Repository Path". The folder must be empty or not exist yet. This way needs a public repository, because cPanel only clones a private one with a key set up over SSH.

### Installer

Open `https://yourdomain/financeiro/?idioma=en`, copy the key from `app/storage/chave-instalacao.php` and fill in the form. The installer locks itself when it finishes. The first time you sign in, set up the authenticator app and save the recovery codes.

### Email (optional)

Without it, password reset is off and the system doesn't deliver invitations: the system administrator generates the link in Administration > Invitations without email and delivers it. To set it up after installing, edit `app/config/config.php` and replace the `'smtp'` part with:

```php
'smtp' => ['host' => 'mail.yourdomain.com', 'port' => 465, 'security' => 'ssl',
           'user' => 'account@yourdomain.com', 'pass' => 'password', 'from' => 'account@yourdomain.com'],
```

### Nginx and other servers

On Apache and LiteSpeed, the ones used by cPanel, the `.htaccess` file closes the internal folders to the web. Nginx ignores that file. There, add these lines before the block that passes `.php` files to PHP, with the path of your installation, and reload the server:

```nginx
location ~ ^/financeiro/(app|tests|tools)(/|$) { deny all; }
location ~ ^/financeiro/(.*/)?(\.|error_log$|[^/]*\.(md|json|lock|sql|log|txt|dist)$) { deny all; }
```

The installer and the Administration screen show a warning if the `app` folder is open.

### Behind a proxy or CDN (optional)

If the site goes through a proxy (Cloudflare, for example), the system sees the proxy's address instead of each person's, and the sign-in attempt limits apply to everyone together. In `app/config/config.php`, enter the proxy's addresses or ranges, and only those:

```php
'proxy' => ['10.0.0.5', '173.245.48.0/20'],
```

With this key set, the secure connection notice (`X-Forwarded-Proto`) also only counts if it comes from one of these addresses. If one is missing, the browser gets stuck in an endless redirect: complete the list or remove the key.

## 6. Update

Before any update, copy the database (cPanel > "Backup") and the `app/config` folder. Your settings, logs and automatic backups stay where they are, because neither the ZIP nor Git touches them.

### With cPanel Git

1. In "Git Version Control", click "Manage" on the repository.
2. On the "Pull or Deploy" tab, click "Update from Remote". You don't need "Deploy HEAD Commit".
3. Open the system. The database updates itself on the first visit.

Don't edit the system's files on the server, or Git may refuse the update. You can edit `app/config/config.php`.

### With the ZIP

1. Upload the new ZIP to the folder above `financeiro` (usually `public_html`) and extract it over the old files, accepting the replacement. If you renamed the folder, extract it somewhere else and copy the contents.
2. Open the system. The database updates itself on the first visit.
3. Delete the ZIP from the server.

### Moving from the ZIP to Git without losing data

1. Copy the database and `app/config`, as above.
2. In File Manager, move the `financeiro` folder out of `public_html` and rename it to `financeiro-antigo`.
3. Clone the repository into `public_html/financeiro`, the same address as before, as in [Install](#5-install). Don't fill in the installer.
4. Copy `app/config/config.php` from `financeiro-antigo` to the new folder and, if they exist, the folders `app/storage/backups`, `app/storage/auditoria` and `app/storage/logs`.
5. Open the system and sign in with the same login. Once everything looks right, delete `financeiro-antigo`.

## 7. When something goes wrong

### I lost my phone and the recovery codes

In File Manager, create the file `app/storage/redefinir-2fa.txt` containing only the account's email. Sign in with your password: the system deletes the file and asks you to set up the authenticator again.

### "Arquivos incompletos" (incomplete files)

The `app/vendor` folder is missing. With cPanel Git, click "Update from Remote" (from version 0.7.1 on, it comes in the repository). With the ZIP, upload and extract the whole file again.

### The system stopped after changing the PHP version, or shows "Faltam extensões do PHP" (missing PHP extensions)

Each version has its own list of extensions. In cPanel, under "Select PHP Version", turn on `pdo_mysql` and `openssl` for the new version (and `xmlreader`, to import spreadsheets). If that screen isn't there, or the extension already shows as on, ask your hosting support.

### The installer shows up on a system that was already working

The file `app/config/config.php` is missing. Copy it from the old folder or from your copy, and don't install again.

### The audit log doesn't match

The page shows the number of the record where the chain stops matching. Compare it with the seals you kept: one that matches vouches for the records up to its number.

- **If the database was restored from an old copy:** the warning is expected, because the records made after the copy are gone. In File Manager, delete the folder `app/storage/auditoria`. The system creates it again on the next record.
- **If the configuration file (config.php) was replaced:** the key changed, and nothing matches any more. Put the original file back.
- **If neither happened:** someone changed the database. Change its password and the hosting password, and check who has access.

### An error code appeared

Look for the code in the files under `app/storage/logs`.

### The authenticator code doesn't work

Check that your phone's clock is set automatically.
