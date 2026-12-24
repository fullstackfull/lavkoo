# Paid files, uploads, rollback and backups, read for each of the six markets

It answers M2-V5: the four are examined for Saudi Arabia, the Emirates, Qatar, Kuwait, Bahrain and Oman, and not for one market whose answer is assumed of the others.

Citations of this document are read at: `lavkoo@a9f32b23d7864b022220b60550cc75e1b90b2ef9`.

- **VERIFIED**: the file and the line were opened at that commit and say it.
- **UNKNOWN**: no file of the repositories can say it.
- This document says where things are kept and what happens to them. It does not say what any law asks for. Whether the data of a country may stand where it stands is an open question for a lawyer of that country.

## 1. Paid files

| What | Where | Evidence |
|---|---|---|
| Every market keeps its paid files in the one folder of the one server. No part of a path or of a name says which market a file is of. | `lavkoo:app/Services/DigitalProductFileService.php:34`, `lavkoo:config/filesystems.php:64` | VERIFIED |
| The private folder ships switched off. Until `DIGITAL_FILES_PRIVATE` is on, a paid file of any market has a public address, and whoever has the address has the file. | `lavkoo:config/filesystems.php:95` | VERIFIED |
| A web server that serves the whole application is told not to serve the private folder. | `lavkoo:.htaccess:7` | VERIFIED |
| The app of a buyer: the order line is read first, and only a paid order gives its file. | `lavkoo:app/Http/Controllers/RestAPI/v1/OrderController.php:810` | VERIFIED |
| The website: a paid order gives its buyer an address that is signed and lasts ten minutes. Whoever is given that address inside the ten minutes has the file. | `lavkoo:app/Services/DigitalFileAddressService.php:22`, `lavkoo:routes/web/routes.php:205` | VERIFIED |
| A shop that was given some markets: the third version of its API finds the files of those only, and the second version refuses it. | `lavkoo:routes/rest_api/v3/seller.php:195`, `lavkoo:app/Http/Middleware/EnsureLegacySellerIsLimitedToNoMarket.php:37` | VERIFIED |
| An employee kept to some countries: a file of another country answers as one that does not exist. | `lavkoo:app/Services/Staff/StaffOrderRoutes.php:160`, `lavkoo:app/Services/Staff/StaffProductRoutes.php:41` | VERIFIED |
| Whether the setting is on, and which files are in which folder, on the live server. | nobody has read it | UNKNOWN |

A customer has one account in all six markets, so a buyer who stands in the Kuwaiti shop may fetch what they paid for in the Emirates. That is meant.

## 2. Uploads

| What | Where | Evidence |
|---|---|---|
| What may be stored is one list of the installation. No market has a list of its own, so none is wider. | `lavkoo:app/Utils/file_path.php:422` | VERIFIED |
| The name a file is stored under is made by the server, and a kind that a server would run or a browser would render is never kept. | `lavkoo:app/Utils/StoredFileExtension.php:63` | VERIFIED |
| The upload of a shop is refused for a kind the installation will not take. | `lavkoo:app/Services/Catalog/UploadsAnInstallationWillTake.php:56` | VERIFIED |

## 3. Rollback

| What | Where | Evidence |
|---|---|---|
| A deployment is taken back for the whole installation. The code of one market cannot be taken back alone: all six run the same files. | `lavkoo:scripts/deploy/deploy.php:79` | VERIFIED |
| A migration that let a row name its market refuses to be rolled back while a row names one. | `lavkoo:database/migrations/2027_03_19_100000_let_a_points_row_name_its_currency.php:36` | VERIFIED |
| What the live database holds of rows that name a market, and so which of those refusals would be met there. | nobody has read it | UNKNOWN |

## 4. Backups

| What | Where | Evidence |
|---|---|---|
| A backup is one dump of the one database: orders, wallets, ledgers and customers of all six companies. | `lavkoo:scripts/deploy/backup.sh:143` | VERIFIED |
| Beside it is one archive of the application, with every paid file and every upload of all six. `--no-uploads` leaves out the public files and keeps the private folder. | `lavkoo:scripts/deploy/backup.sh:166`, `lavkoo:scripts/deploy/backup.sh:165` | VERIFIED |
| A restore replaces the whole database, and what was written since the backup is lost. | `lavkoo:scripts/deploy/restore-backup.sh:3` | VERIFIED |
| A backup can be restored into another database beside the live one and read there. | `lavkoo:scripts/deploy/restore-backup.sh:14` | VERIFIED |
| Where the backups of the live server are kept, for how long, and who can read them. | nobody has read it | UNKNOWN |

**What this means for one company.** Nothing puts back one market alone. If the books of the Emirates have to go back to yesterday, the orders and the ledgers of the other five go back with them. The files of a backup are one archive too, so whoever may read a backup reads all six companies.

**What an operator can do.** Stop the shop, keep the database as it is now (the backup writes that command into its RESTORE.txt), and restore the old backup into another database with `--other-database`. The rows of one company can be read there and compared. Writing them back into the live database is a correction of books, and no script here does it: it needs the accountant of that company and a person who signs for it.

## 5. Each market

"Proved" names the test that walks that market by name.

| Market | A paid file goes to its buyer, its shop and its staff, and to nobody else | A file a server would run is refused | A column is not rolled back while this market has a row in it | A backup of its own |
|---|---|---|---|---|
| Saudi Arabia (SA) | proved | proved | does not apply: the default market is the empty value, so its rows lose nothing | none |
| Emirates (AE) | proved | proved | proved | none |
| Qatar (QA) | proved | proved | proved | none |
| Kuwait (KW) | proved | proved | proved | none |
| Bahrain (BH) | proved | proved | proved | none |
| Oman (OM) | proved | proved | proved | none |

- The files: `tests/Feature/Security/TheFilesOfEveryMarketTest.php` (buyer, shop, uploads) and `tests/Feature/StaffScope/ThePanelStreamsAPaidFileOnlyToStaffOfItsMarketTest.php` (staff).
- The columns: `tests/Feature/Migrations/EveryColumnAddedToTheInstallationsTablesRollsBackTest.php`.
- The deployment and the backup are the same for all six, and are proved once: `tests/Unit/Deploy/OverlayDeploymentTest.php`, `tests/Unit/Deploy/BackupScriptsTest.php` and `tests/Feature/Migrations/ABackupPutsTheDatabaseBackTest.php`.

## 6. What stays open

1. Whether the data of each company may stand in one database, one folder and one backup with that of the others, and on this server. The questions for the lawyer of each country are 14 to 16 of [the review pack](../../reviews/R6-legal-finance-gcc-money.md#questions-for-the-lawyer-of-one-country).
2. A folder for each company was considered and not built. It would keep neither the database nor the backup apart, so it would look like an answer to question 14 without being one. [The decision](../../DECISIONS.md) says why, and what follows from each answer.
3. The three lines marked UNKNOWN are read by the operator on the live server.
