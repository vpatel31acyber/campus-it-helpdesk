# Campus IT Help Desk

CIT 384 final project (CSUN). A ticket tracker where students submit IT problems and IT staff reply, claim, transfer, and resolve them.

**Live site (SSL / HTTPS):** https://vendy.free.nf

**Stack:** plain PHP 8 (PDO), MySQL, HTML/CSS, vanilla JavaScript (fetch + JSON), Apache. Hosted on InfinityFree with an SSL certificate, so every page is served over HTTPS.

## Features
- Sign up with email verification (6 digit code sent by Brevo), login with hashed passwords and sessions
- Three roles: student, IT staff, manager
- Students: open tickets with a category and screenshot attachments, see only their own tickets, get a queue number, chat with IT, rate the help (1 to 5)
- Staff: shared queue, claim or transfer tickets, change status, start a remote support session from the ticket (Zoom, Meet, Teams, Quick Assist, video)
- Managers: assign any ticket, review the full activity log, track team hours with a 40 hour weekly cap, time clock and hours calendar
- Live updates: ticket page refreshes replies and status every 5 seconds (AJAX)
- Ticket priority (low / normal / urgent), search and filters on the queue
- Help articles (knowledge base) with live search
- Dark and light themes, mobile friendly layout, notification bell for new replies
- Security: HTTPS/SSL, password hashing, prepared statements, output escaping, CSRF tokens on every form, login rate limiting (5 failed attempts in 15 minutes), server-side role checks

## Run locally (XAMPP)
1. Copy this folder to `C:\xampp\htdocs\helpdesk`
2. Start Apache and MySQL in XAMPP
3. In phpMyAdmin create database `helpdesk_db` and import `schema.sql`
4. Copy `db.example.php` to `db.php` and set your credentials
5. Open http://localhost/helpdesk/
6. To make a staff account: register, then run `UPDATE users SET role='staff' WHERE email='you@example.com';`

## Files
- `security.php` session, escaping, CSRF, role helpers
- `api_*.php` JSON endpoints used by `js/`
- `css/style.css`, `favicon.svg`
