# AHRMS - Animal Harassment Records Management System

Group XI, BSIT, Polytechnic University of the Philippines

A PHP and MySQL web app for recording animal cruelty incidents and sharing verified
records between police stations and animal shelters.

## Setup (XAMPP)

1. Copy this whole folder into `C:\xampp\htdocs\` so you have `C:\xampp\htdocs\AHRMS\index.php`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Go to http://localhost/phpmyadmin, open the **Import** tab, choose `database/ahrms.sql`
   and click **Import**. This creates the `ahrms` database with tables, the trigger,
   the stored procedure, the view and sample data.
   (The file starts with `DROP DATABASE IF EXISTS ahrms`, so importing it again resets the data.)
4. Open http://localhost/AHRMS/

If your MySQL root account has a password, change it in `includes/config.php`.
Bootstrap is loaded from a CDN, so the computer needs internet for the styling.

## Sample accounts

All sample accounts use the password `Password123!`

| Role           | Email                          |
|----------------|--------------------------------|
| Admin          | maria.villanueva@ahrms.test    |
| Police Officer | ricardo.santos@ahrms.test      |
| Shelter Staff  | bea.lopez@ahrms.test           |
| Reviewer       | leticia.granado@ahrms.test     |

New accounts made on the Register page start as inactive. Log in as the admin and turn
them on under **Admin > User accounts**.

## What each role can do

| Feature                                  | Admin | Police | Shelter | Reviewer |
|------------------------------------------|:-----:|:------:|:-------:|:--------:|
| View all incidents                       |  yes  |  yes   | verified + own org | yes |
| Create / edit incident reports           |       |  yes   |   yes   |          |
| Add animals and evidence                 |       |  yes   | own org |          |
| Link people, offender profiles           |       |  yes   |         |          |
| Move incident through the workflow       |       |  yes   |         | verify / dismiss / close |
| File a dispute                           |       |  yes   |   yes   |          |
| Decide disputes                          |       |        |         |   yes    |
| User accounts, offense types, audit log  |  yes  |        |         |          |

Incident workflow: Reported > Under Investigation > Verified or Dismissed > Closed.
The database trigger `trg_incidents_require_evidence` blocks Verified when an incident has
no evidence; the app shows the trigger's message.

## Folder structure

```
AHRMS/
  index.php              redirects to login or dashboard
  login.php, register.php, logout.php, account.php
  dashboard.php
  incidents.php          list (loaded with fetch from api/incidents.php)
  incident_view.php      details, people, animals, evidence, status buttons
  incident_form.php      create / edit
  incident_delete.php
  evidence_upload.php, evidence_delete.php, download.php
  offenders.php, offender_view.php, offender_form.php, offender_delete.php
  disputes.php, dispute_view.php, dispute_form.php, dispute_delete.php
  verified.php           reads the verified_incident view
  users.php, offense_types.php, audit_log.php   (admin)
  api/                   JSON endpoints used by the JavaScript fetch() calls
  includes/              config, database helpers, session/auth, header and footer
  assets/css, assets/js
  uploads/evidence/      uploaded files (direct access blocked by .htaccess)
  database/ahrms.sql     full database export
```

## Security notes

- Passwords are stored with `password_hash()` and checked with `password_verify()`.
- Every query uses mysqli prepared statements (`db_select`, `db_execute` in `includes/db.php`).
- All output goes through `e()` (`htmlspecialchars`). JavaScript builds rows with `textContent`.
- PHP sessions hold the login. The session ID is regenerated at login and the user is logged
  out after 30 minutes of inactivity.
- Forms and fetch() POST requests carry a CSRF token.
- Role checks run on the server for every page and API call, not only in the menu.
- Uploaded files are checked by their real MIME type, renamed, and only served through
  `download.php` after an access check.
- Logins, views and changes are written to `audit_logs`.
