# Temer Events on Laravel 12 (Blade + vanilla JS)

This is an overlay for a fresh Laravel app using Blade and vanilla JavaScript.

1. `composer create-project laravel/laravel temer && cd temer`
2. Set MySQL 8 in `.env`, and `SESSION_DRIVER=file`.
3. Copy this folder's `app/ bootstrap/ database/ resources/ routes/ public/` over the project (replaces `bootstrap/app.php`, `User.php`, `web.php`, `DatabaseSeeder.php`). Add `routes/console.php` if missing.
4. `php artisan migrate --seed && php artisan serve`

Logins (password `Temer@2026`): emp@, head@, ld@, pc@, event@, csco@, coo@ and ceo@ `temer.et`. The eight roles are employee, dept_head, ld_manager, pc_director, event, csco, coo and ceo; each account has the employee role and its job role. The Event role can see all event briefs and their requested details. The `csco@temer.et` account is displayed as CCSO. Event Owner and Budget Holder are per event.

## Policy mapping
- Level 1 requires an internal provider and venue, basic drinks, one department, and cost within the Level 1 limit. Level 2 applies to external bookings, meals, multiple departments, or cost above the Level 1 limit. Company-wide events, external guests or speakers, media or government guests, overnight travel, or cost above the Level 2 limit require Level 3.
- Level 1 approval requires L&D and the Department Head; Level 2 requires CCSO; Level 3 requires the CEO. Level 2 consultations include the Department Head and, for learning events, the P&C Director. Level 3 consultations include COO and CCSO. Consultations start with a 2 working day SLA at submission; approval steps receive a 2 working day SLA when activated. The event owner can use Notify when an active step is overdue. Submitted events appear on the Central Calendar.
- Thresholds stay as seeded until a system admin screen exists.

## Not built yet
Provider list and ratings, event-splitting check, postponement/cancellation screens (cancel route exists), automated reminder jobs, Odoo export and quarterly report page.
