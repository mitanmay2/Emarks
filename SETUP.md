# EMarks PHP + MySQL Setup

This version keeps the existing HTML/CSS layout and connects the current JavaScript app to a PHP/MySQL backend.

## 1. Install local server tools

Use any local PHP + MySQL stack:

- `XAMPP`
- `WAMP`
- `Laragon`

Make sure `Apache` and `MySQL` are running.

## 2. Put the project in your web root

Examples:

- XAMPP: `C:\xampp\htdocs\EMarks`
- WAMP: `C:\wamp64\www\EMarks`
- Laragon: `C:\laragon\www\EMarks`

Copy this whole `EMarks` folder there.

## 3. Check database settings

Open [api/config.php](/c:/Users/Hitan/OneDrive/MUSICX/Attachments/EMarks/api/config.php:1).

Default local settings are:

```php
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'emarks_db';
const DB_USER = 'root';
const DB_PASSWORD = '';
```

If your MySQL username/password is different, change them there.

## 4. Start the app from the browser

Open:

- `http://localhost/EMarks/index.html`

Do not open the file directly with `file:///...`.

## 5. What happens on first load

When `app.js` starts:

1. it calls `api/index.php`
2. the API creates the `emarks_db` database automatically if it does not exist
3. the API applies [database/schema.sql](/c:/Users/Hitan/OneDrive/MUSICX/Attachments/EMarks/database/schema.sql:1) automatically if tables do not exist
4. if the database is empty, the current demo data from the existing JavaScript is inserted into MySQL

So you do not need to manually import SQL just to get started.

## 6. Demo login

Use the same demo accounts already shown on the login page:

- `ashwini.mam@lspgcoer.in / ashwini@mam`
- `hod@lspgcoer.in / hod@lspgcoer.in`
- `Tanmay@lspgcoer.in / Tanmay@56`
- `Amruta@lspgcoer.in / Amruta@16`

## 7. Data that is now stored in MySQL

- users
- academic years and semesters
- assessment types
- grading scheme
- subjects
- students
- faculty
- marks
- audit logs
- face registration profiles

## 8. Important note

This keeps the existing demo login behavior, so passwords are stored exactly like the current frontend demo data. For real production use, change that to password hashing in PHP before deploying publicly.
