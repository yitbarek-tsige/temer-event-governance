# Temer Events on Laravel 12 (Blade + vanilla JS)

This is an overlay for a fresh Laravel app using Blade and vanilla JavaScript.

1. `composer create-project laravel/laravel temer && cd temer`
2. Set MySQL 8 in `.env`, and `SESSION_DRIVER=file`.
3. Copy this folder's `app/ bootstrap/ database/ resources/ routes/ public/` over the project (replaces `bootstrap/app.php`, `User.php`, `web.php`, `DatabaseSeeder.php`). Add `routes/console.php` if missing.
4. `php artisan migrate --seed && php artisan serve`

Logins (password `Temer@2026`): emp@, head@, ld@, pc@, event@, csco@ and coo@ `temer.et`. The seven roles are employee, dept_head, ld_manager, pc_director, event, csco and coo; each account has the employee role and its job role. The Event role can see all event briefs and their requested details. The `csco@temer.et` account is displayed as CCSO. Event Owner and Budget Holder are per event.

## Policy mapping
- Water, tea and coffee only is Level 1: CCSO is informed by in-app and email notifications, and L&D approves. The three food options are Level 2: L&D and the Department Head are consulted, then CCSO approves. There are no CEO approval steps, lead-time exceptions, or approval SLAs.
- Submitted events appear on the Central Calendar. Estimated cost per head is entered manually.

## Not built yet
Provider list and ratings, event-splitting check, postponement/cancellation screens (cancel route exists), Odoo export and quarterly report page.
