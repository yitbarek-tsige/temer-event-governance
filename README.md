# Temer Events on Laravel 12 (Blade + vanilla JS)

This is an overlay for a fresh Laravel 12 app (no PHP/Composer was available where it was written, so run `php artisan test`-style smoke checks yourself).

1. `composer create-project laravel/laravel temer && cd temer`
2. Set MySQL 8 in `.env`, and `SESSION_DRIVER=file`.
3. Copy this folder's `app/ bootstrap/ database/ resources/ routes/ public/` over the project (replaces `bootstrap/app.php`, `User.php`, `web.php`, `DatabaseSeeder.php`). Add `routes/console.php` if missing.
4. `php artisan migrate --seed && php artisan serve`

Logins (password `Temer@2026`): emp@, head@, ld@, pc@, csco@, coo@, ceo@, finance@, comms@ `temer.et`. Everyone holds `employee` plus a job role; Event Owner and Budget Holder are per event.

## Policy mapping
- `app/Services/Policy.php`: levels, working days, holidays, protected periods, fasting default, lead times, sequential approval chain (step 1 recommend/endorse/content/add-ons, step 2 main approver, step 3 exception), no self-approval (owner's own role climbs one level), SLA clock starts when a step becomes active.
- Escalation is owner-initiated (button on an overdue step); Level 3 escalations also show to the P&C Director.
- Finance edits thresholds through `PUT /settings` (`s[l1_max]=...`); there is no settings screen yet.

## Not built yet
Pest tests, provider list and ratings, event-splitting check, Program Plan screen, postponement/cancellation screens (cancel route exists), reminder jobs, Odoo export, guest consent screen, quarterly report page.
