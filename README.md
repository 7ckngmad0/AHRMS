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
4. Choose the interface you want and tap its link:
   - **PHP interface** (the original pages): [http://localhost/AHRMS/](http://localhost/AHRMS/)
   - **HTML interface** (the new single-page screen): [http://localhost/AHRMS/ahrms-1.html](http://localhost/AHRMS/ahrms-1.html)

   Both use the same database and the same sign-in, so you can switch between them at any time.

**Complete guide:** what every role is allowed to do, plus a step-by-step practice run that shows every function, is in [docs/AHRMS_Walkthrough_Guide.pdf](docs/AHRMS_Walkthrough_Guide.pdf).

If your MySQL root account has a password, change it in `includes/config.php`.
Bootstrap is loaded from a CDN, so the computer needs internet for the styling.

## Main screen (ahrms-1.html)

`ahrms-1.html` is a second interface that sits next to the original PHP pages. It has: dashboard, incident records,
offender directory, disputes and appeals, and the admin area (users, offense types, audit log).
It uses the same PHP rules, database and login session as the original pages, through
`api/web.php` (login, register and write actions) and `api/app_data.php` (the data each role is
allowed to see). The original pages (`login.php`, `dashboard.php`, `incidents.php`, ...) are still the default at `/AHRMS/`. Each interface has a link to the other ("Open the new interface" in the PHP menu, "Classic view" in the new screen).

- Open it through [http://localhost/AHRMS/ahrms-1.html](http://localhost/AHRMS/ahrms-1.html), not by double-clicking the file in the folder. You can stay signed in and switch between the two interfaces.
- The folder name does not have to be `AHRMS`; the page finds the API from its own address.
- Login screen pictures: put JPG, PNG or WEBP files in `assets/login-slides/`. They fade in and out
  every 3 seconds. No code change is needed.
- Step-by-step practice run for every role: [docs/AHRMS_Walkthrough_Guide.pdf](docs/AHRMS_Walkthrough_Guide.pdf)
- Other computers on the same Wi-Fi can use `http://YOUR-PC-IP/AHRMS/`. Before sharing, set a MySQL
  root password and update `includes/config.php`.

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
  ahrms-1.html           main single-page screen (served by index.php)
  api/                   JSON endpoints used by the JavaScript fetch() calls (web.php and app_data.php feed the main screen)
  includes/              config, database helpers, session/auth, header and footer
  assets/css, assets/js
  uploads/evidence/      uploaded files (direct access blocked by .htaccess)
  docs/                  walkthrough guide (PDF)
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
