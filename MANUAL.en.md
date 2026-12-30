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

### Spaces

Each space has its own accounts, cards and people. Use one for your home and another for your business, for example.

### First steps

Under Accounts, add each account with today's balance. Under Cards, enter the closing day and the due day (a nickname is enough, don't type the card number). Then add under Recurring what repeats every month, and add the rest as it happens.

### Accounts

Enter the name, the type, the opening balance and its date. Only entries from that date on count toward the balance. If the account is overdrawn, use a minus sign.

### Month

Shows the opening balance, money in, money out and the closing balance (or the expected one, for the current and future months). A card purchase counts as money out in the month the statement is due. Paying a statement and transferring between accounts are neither money in nor money out. To see just a part, filter by account, category or person. Pending items have a "Mark paid" (or "Mark received") button, and the current month warns you about anything left unpaid in earlier months.

### Add

Choose expense, income or transfer. The amount accepts sums, like `70+138.50`. Card purchases can be split into installments and go to the right statement based on the closing day. Future dates stay pending until someone marks them as paid. "Save and add another" opens the next one right away.

### Correct or delete

Click the entry, on the month page or in the statement, change what you need and save. For a purchase in installments, choose whether the change applies only to that installment or also to the next ones. Date, card and statement month change only in the open installment.

To remove it, use "Delete entry". If that was a mistake, click "Undo", which appears right after. It doesn't appear when you also delete the next installments.

If someone else saves the same entry while you are editing, the system warns you, shows what is saved and only replaces it with your values if you save again.

### Recurring

These repeat every month. When you change the amount or the due day, the change applies from the date you enter and doesn't touch what was already paid or edited by hand. The ones in a bank account stay pending until someone marks them as paid, and the ones on a card go straight to the statement. "End" stops the repetition.

### Cards and statements

Under Cards, click the card's name to open the statement and use the bar of months to see the others. Purchases made from the closing day on go to the next statement. When you change the card's days, existing purchases stay in the statement they are in.

To pay, open the statement, choose the account, the date and the amount and click "Pay". The account must be in the card's currency. You can pay just a part, and the rest stays open. If you made a mistake, delete the payment in the statement itself and record it again.

### Meal allowance

Under Cards, choose "Meal allowance", enter the monthly amount and the deposit day and, if the card already has money on it, the opening balance. The deposit is added to the balance by itself every month (on the last day, in shorter months), with no need for Cron. To take off a purchase, add an expense and choose the allowance: it leaves the balance on the day of the purchase, with no statement. Whatever is left carries over to the next month. When you change the amount or the day, deposits already received stay as they are. If one deposit comes in different, correct just that one on the month page. The allowance can't make transfers or pay statements, and on the month page it has its own table, outside the totals. Reports include it, with a note saying how much. In the Brazilian income tax summary, the deposits do not count as income. To archive it, the balance must be zero, and the deposits stop.

### Categories

Each space has its own, split into expenses and income. Under Categories you can create, rename and archive them.

Standard categories (the ones that come with the system and the ones the spreadsheet import creates by itself) show up in each person's language, on every screen and in exported files. Custom ones stay as they were typed. Renaming a standard category makes it custom, and going back to the standard name undoes that.

### Archive

An account, wallet, card, category, loan or investment you no longer use can be archived. It disappears from the lists you choose from, and its old entries stay. Accounts and wallets need a zero balance, and active recurring entries that use the item must be ended or changed first. "Reactivate" undoes it.

### Loans and investments

The principal doesn't count as money in or out, only interest does. For investments, enter the current value from time to time to see the result.

For a loan, click its name and use "Record transaction" at each payment, entering how much of it is interest. For something old, choose "Don't change account balances".

### Reports

Filter by period, type, category, account, person or text, and download as CSV or PDF. The summary for the Brazilian income tax (IRPF) uses only income and expenses in reais, shows assets in other currencies unconverted, and lists cryptocurrencies at their cost in reais, with the group 08 code. It is only an aid: the official income statements and receipts prevail.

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

Viewers can only look. Editors can also add and change entries. Administrators can also invite people, import spreadsheets and make backups. Inviting or promoting an administrator asks for your password. To leave a space, open People and click "Leave space". Every space needs at least one administrator.

### Invitations

The link goes only to the invited email and is valid for 7 days, as long as whoever sent it administers the space. People who already have an account also find the invitation in Spaces, without the link. If the email isn't sent, the system administrator generates the link in Administration > Invitations without email.

### Change log

Under People > Change log, the space's administrator sees what each person did and when. The details stay in the language of whoever made the change.

### Import a spreadsheet

In the space, open People > Import spreadsheet (administrators only). The file goes to a preview and nothing is saved until you click Import. The same page has "Undo import", which deletes everything that came from the spreadsheet, including what you corrected later.

### Deleting a space

Only the system administrator can delete one, in Administration > Spaces in the system. The screen shows who loses access and asks for your password and the phrase "I confirm that I want to delete the space" followed by its name. The entries, the change log and the automatic backups of that space are gone. Before that, the system stores one last backup in `app/storage/backups`, and if it fails, nothing is deleted. The system administrator finds that backup in Spaces > "Restore a backup", and it stays there until they click "Delete". That also asks for the password and a phrase, and cannot be undone. If the space is restored, it goes back to the people who were in it, with the same roles. Spaces deleted before version 0.7.6 don't have that list and stay with whoever restored them.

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

Under Security you change your password (at least 12 characters) and generate new recovery codes. Both ask for your current password and a code from the app. Changing the password ends your other sessions, and generating new codes cancels the previous ones. The same screen shows your open sessions and your account's recent activity.

### Sessions

There are two kinds of session. The **system administrator** is whoever installed it. **Users** are everyone else, including people who only administer a space.

- **Users:** the session lasts the time set in Administration > Users' session (8 hours by default, at most 42 days) and continues after closing the system or the phone app. On a computer that other people use, click "Sign out" when you finish.
- **System administrator:** the session lasts 8 hours, whether in use or not, and closing the last tab signs you out. With two tabs open, closing one keeps the other. Going to another site in the same tab also signs you out, after about 30 seconds. On a phone, switching apps doesn't sign you out, but closing the app from the recent apps list does. The iPhone may also close an app left in the background.
- With 10 minutes left in any session, a notice appears with the button "Renew for 2 hours". It comes back 10 minutes before the end of each renewal, with no limit. Renewing doesn't erase what you are typing.
- If someone loses their phone, the system administrator opens Administration > System users and clicks "End sessions".
- If the browser crashes or the device suddenly turns off, use Security > "End the other sessions".
- The browser needs JavaScript turned on.
- `app/config/config.php` holds the database password and the key that protects the authenticator. Don't publish or send that file. Without it, a copy of the database can't restore the sign-ins.

### System administration

The Administration screen only appears for whoever installed the system and applies to every space. It has the [length of the users' session](#sessions), the [automatic backup](#automatic) and its schedule, the spaces in the system (where you [delete a space](#deleting-a-space)), the [invitations](#invitations) without email and the system users.

## 4. Backup

### Automatic

The system administrator opens Administration > Automatic backup and chooses the frequency for each space: off, every day, every week (default) or every month. The system keeps the 10 most recent ones for each space, and you can change that number (1 to 60).

The backup is made on the first visit after it is due. If no one signs in, nothing happens. To make it even without visits, schedule it in cPanel:

1. In Administration > Scheduling in cPanel, click "Copy command".
2. In cPanel, open "Cron Jobs" and choose "Once Per Day".
3. Paste the command and save. The next day, the panel shows when the schedule ran.

The files are in `app/storage/backups`, closed to the web. The space's administrator downloads or restores them in People > Back up. Downloading asks for your login password. They are on the same hosting as the system, so they don't protect you from losing the hosting account: download one from time to time and keep it somewhere else.

### Password for the automatic ones (optional)

In People > Back up, the space's administrator sets a password for its automatic backups. It also applies to the last backup, made if the space is deleted. The system doesn't store this password: **if you forget it, no one can open the backups made with it**. Write it down somewhere safe. When you set it, you choose whether the backups already stored without a password get it too. Changing the password applies to the next backups, and each older file still opens with the password it was made with.

### Manual

In the space, open People > Back up (administrators only), enter your login password, choose a password for the file (optional, but recommended) and keep the file outside the hosting. Each file covers one space: if you use several, download one for each. The system reminds you after 30 days without any backup, automatic ones included.

### Restore

Open Spaces > "Restore a backup". The screen lists the backups stored on the server for the spaces you administer, and also accepts a file from your computer. Pick one, enter your login password and type "restore backup" to confirm. If the backup has a password, the screen asks for it too. The backup becomes a new space, with "_restored" at the end of its name, and nothing that exists changes. Invite the other people again. The file also works on another installation.

### Copy the whole system

To save everything at once, with sign-ins and the change log, copy the database in cPanel ("Backup") together with the file `app/config/config.php`.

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
4. Copy `app/config/config.php` from `financeiro-antigo` to the new folder and, if they exist, the folders `app/storage/backups` and `app/storage/logs`.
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

### An error code appeared

Look for the code in the files under `app/storage/logs`.

### The authenticator code doesn't work

Check that your phone's clock is set automatically.
