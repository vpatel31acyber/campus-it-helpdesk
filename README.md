# Campus IT Help Desk

CIT 384 final project (CSUN). A ticket tracker where students submit IT problems and IT staff reply, assign, and update status.

**Stack:** plain PHP (PDO), MySQL, HTML/CSS, vanilla JavaScript (fetch + JSON), Apache.

## Features
- Register / login with hashed passwords and sessions
- Students: submit tickets, see only their own, reply
- Staff: see all tickets, assign to themselves, change status
- Live updates: ticket page refreshes replies and status every 5 seconds (AJAX)
- Ticket priority (low / normal / urgent) and search + filters on the staff queue
- Help articles (knowledge base) with live search; staff publish articles
- Login lockout after 5 failed attempts in 15 minutes, plus a staff activity log
- Dark mode toggle, notification bell for new replies, 3D buttons on the main call-to-action buttons
- Security: prepared statements, output escaping, CSRF tokens, server-side role checks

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
