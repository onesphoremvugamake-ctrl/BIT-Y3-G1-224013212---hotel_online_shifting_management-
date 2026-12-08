# Hotel Online Shift Scheduling Management

Project database name: hotel_online_shifting_management

## Overview
This project manages hotel staff schedules, assignments, and shift swap requests for managers and staff.

## Main folders
- app/ - application logic
- config/ - configuration files
- database/ - SQL schema and seed data
- public/ - web entry point and frontend assets
- routes/ - route definitions
- docs/ - project documentation

## Recommended stack
- Backend: PHP + MySQL
- Frontend: HTML + CSS + JavaScript
- Architecture: MVC or lightweight layered structure

## Application structure
- Registration and sign-in entry points handle HTTP requests, sessions, CSRF, and redirects.
- `AuthController` validates registration input and coordinates authentication; the `User` model owns account queries and transactional staff-account creation.
- Authentication pages render from `app/views/auth/` and use the shared layout.
- Staff live search is handled by `StaffController` and `Staff`, with the public API returning JSON.

## Database setup
1. Start Apache and MySQL from the XAMPP Control Panel.
2. Open `http://localhost/phpmyadmin`.
3. Import `database/schema.sql`. It creates the database and the users, password_reset_tokens, staff, staff_positions, shifts, and swap_requests tables.
4. Confirm the MySQL host, port, username, and password in `config/database.php`.
5. Open `http://localhost/hotel_online_shifting_management/public/`. On first use, select the setup link to create the first manager account.
6. Sign in, add staff accounts, and start assigning shifts.

The project connects using PDO in `config/connection.php`. The XAMPP defaults in `config/database.php` are for local development; set a password for the MySQL account in non-local environments.

## Password recovery setup
Password recovery sends one-time reset links using PHP `mail()`. Configure a mail relay for PHP on the host and set the `HOTEL_SHIFT_MAIL_FROM` environment variable to a valid sender address. Also make sure `app.url` in `config/database.php` points to the public application URL so reset links go to the right site. On Windows/XAMPP, PHP's mail transport must be configured in `php.ini` or through a sendmail-compatible relay.

For an existing database, import `database/migrations/20261127_add_password_reset_tokens.sql` before using password recovery. New databases created from `database/schema.sql` already include the reset-token table. Reset links expire after one hour and can only be used once.

## MVP features
- One-time first-manager setup and username/email login
- Email-based forgotten-password recovery using expiring, single-use reset links
- Public staff self-registration; registrations receive staff-only access
- Password hashing and change, session renewal, role-based page access, and CSRF-protected forms
- Manager dashboard and staff account creation, editing, and deletion
- Department schedules show each assigned staff member's shift position and working hours
- Full shift CRUD: creation, listing, editing, and deletion; shift positions are saved with the assigned staff member, and overlapping shifts are blocked
- Manager-only JSON API and Fetch-based live staff search
- Morning, afternoon, and night shift types with manager-entered hours
- Staff schedule view and shift-change requests with a preferred shift type
- Manager approval/rejection of pending requests
- Staff profile-photo upload and removal (JPEG, PNG, or WebP; maximum 5 MB)

The initial manager setup page is automatically locked after the first manager account is created. Public registrations have staff-only access. Shift requests record manager decisions; an approved request does not automatically reassign a shift.
Deleting a member also permanently deletes their linked login, shifts, and shift requests.

For an existing database, import `database/migrations/20261116_add_shift_type.sql` once. Existing shifts are categorized by start time.
For an existing database, also import `database/migrations/20261116_add_profile_image.sql` once before using profile photos. Ensure `public/uploads/profiles/` is writable by the web server; uploaded images are excluded from source control.
For an existing database, import `database/migrations/20261123_add_preferred_shift_type_to_swap_requests.sql` once to let staff include a preferred shift type with change requests. Import `database/migrations/20261123_allow_general_shift_change_requests.sql` once to let staff submit a request even when they have no upcoming assigned shift.
For an existing database, import `database/migrations/20261124_add_department_positions.sql` once to enable department rosters. Then import `database/migrations/20261124_add_shift_position.sql` once to add position details to existing and future shifts.

## Project Demonstration

Watch the demonstration video:

[Hotel Online Shift Scheduling Demo](demonstration/Demo%20Project.%20MP4.mp4)