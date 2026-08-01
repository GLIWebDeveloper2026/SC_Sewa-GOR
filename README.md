<<<<<<< HEAD
# Sports Court Reservation Management System
kelas: ti cn 23
nama anggota
1.ahmad faiz aryoseno
2.ahmad humaezi firmansyah
3.muhammad ibra aidil akbar
4.Rafi mahesa adyaksa
PHP Native + MySQL (PDO) + Vanilla JS/CSS admin dashboard for managing court reservations.

## Setup (XAMPP)

1. Copy the `SC_Sewa-GOR` folder into `C:\xampp\htdocs\` (Windows) or `/Applications/XAMPP/htdocs/` (Mac).
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, create nothing manually — just import the SQL file:
   - Go to the **Import** tab → choose `database/schema.sql` → Go.
   - This will create the `court_reservation_db` database, all tables, and seed data automatically.
4. Open `http://localhost/SC_Sewa-GOR/auth/login.php` in your browser.
5. Login with:
   - Email: `admin@court.com`
   - Password: `admin123`

## Configuration

If your MySQL uses a different username/password, edit `config/database.php`:

```php
private $host = 'localhost';
private $db_name = 'court_reservation_db';
private $username = 'root';
private $password = '';
```

If you place the project in a different folder name, the app will detect it automatically from the current folder path. You can still override it in `config/config.php` if needed:

```php
define('BASE_URL', '/your-folder-name/');
```

## Folder Structure

```
SC_Sewa-GOR/
├── assets/            CSS, JS, images
├── auth/              login.php, logout.php
├── config/            database.php (PDO), config.php (globals/helpers)
├── database/          schema.sql (full ERD + seed data)
├── includes/          header.php, sidebar.php, footer.php
├── uploads/           payment-proof/ (uploaded payment receipts)
├── customers/         Customer CRUD
├── court_types/       Court Type CRUD
├── courts/            Court CRUD
├── pricing_rules/     Dynamic pricing CRUD
├── bookings/          Booking CRUD (overlap prevention + auto pricing)
├── payments/          Payment CRUD (DP/settlement/refund + file upload)
├── events/             Event CRUD (tournament/maintenance/holiday + auto-reschedule)
├── recurring/         Recurring booking CRUD + exceptions
├── cancellation/      Cancellation request + admin approval
├── approval_logs/     Read-only audit trail
└── dashboard.php      Main dashboard with stats
```

## Key Business Logic

- **Double-booking prevention**: `bookings/index.php` → `hasOverlap()` checks datetime overlap per court before insert/update.
- **Dynamic pricing**: `bookings/index.php` → `findPricingRule()` picks the highest-priority rule matching court type, day type (weekday/weekend), and time range.
- **Fixed price after booking**: price/duration are stored at booking time in `bookings.price_per_hour` / `total_price` and are never recalculated on edit.
- **Event priority / auto-reschedule**: `events/index.php` — creating an event marks conflicting bookings as `rescheduled` (never deleted) and writes an `approval_logs` entry.
- **Cancellation workflow**: customer/staff files a request in `cancellation_requests`; an admin approves/rejects via `cancellation/index.php`, which updates the booking status and always logs to `approval_logs`.
- **Multiple payments per booking**: `payments` table has no unique constraint on `id_booking`, supporting DP + settlement + refund entries.

## Default Login

| Email | Password | Role |
|---|---|---|
| admin@court.com | admin123 | admin |
=======
testing upload
>>>>>>> 9519abad87d735cfef17809d902cde6c6ca9cb55
