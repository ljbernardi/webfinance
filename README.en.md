# Web Finance Manager

[Português](README.md) · [Español](README.es.md)

Money management for a home or a small business, for two or more people at the same time. Built with PHP and MariaDB for cPanel hosting, installed from the browser, without SSH.

## What it does

- Bank accounts, transfers and recurring entries, with the expected balance at month end.
- Cash and cryptocurrency wallets, and accounts in any official currency, without mixing totals.
- Cards with statements, installments and limits, and meal allowances with a monthly deposit.
- Loans you gave or took, and investments.
- Vehicles: refueling, maintenance, other expenses, average consumption, cost per km and reminders, linked to the accounts.
- Reports with filters, CSV and PDF export and a summary for the Brazilian income tax (IRPF).
- Import from a monthly Excel spreadsheet, with preview and undo.
- Automatic backup for each space (daily, weekly or monthly), manual backup with a password, and restore.
- Administration panel with the length of the users' session, up to 42 days.
- Organizations, each with its own spaces, people and audit log.
- Separate spaces, with administrator, editor and viewer roles.
- Works on phones and can be installed on the home screen (Android and iPhone).
- Portuguese, English and Spanish, and eight color themes in light or dark, chosen by each person.

## Security

Mandatory two-step sign-in, sessions kept on the server, attempt limits, a strict content security policy (CSP) and a chained audit log, which shows if any record was changed or deleted. No financial data is stored on the device.

## Install

Requirements: PHP 8.4+, MariaDB 12.3.2+ and HTTPS. The repository already includes the libraries. Install with cPanel Git or with a ZIP (built with `tools/build.sh`), following the [manual](MANUAL.en.md#5-install).

## Develop

| Folder | Contents |
| --- | --- |
| `app/src` | Rules and controllers |
| `app/views` | Screens |
| `app/textos.php` | Translations (Portuguese, English, Spanish) |
| `app/migrations` | Database changes, applied on the first visit |
| `assets`, `sw.js` | Styles, scripts, icons and offline page |
| `tests` | End-to-end tests |

To test, with Docker, Composer and Python 3:

```sh
tools/build.sh && tests/run.sh
```

The tests install the ZIP in three environments (PHP 8.4 and 8.6 with MariaDB 12.3.2 and PHP 8.5 with MariaDB 10.11) and use only made-up data.

The libraries live in `app/vendor`, inside the repository. To update them, change `composer.lock` with Composer, run `tools/bibliotecas.sh` and commit `app/vendor`.

To translate a new text, write it in Portuguese inside `t()` or `h()` and add the line to `app/textos.php`. `tests/idiomas.php` shows what is missing.

Never commit `app/config/config.php`, spreadsheets or database copies. The `.gitignore` already excludes them.

Third-party libraries and their licenses: [LICENCAS.txt](LICENCAS.txt).

License: [GPL-3.0](LICENSE).

Developed by [Lucas José Bernardi](https://carreira.bernardi.inf.br/).
