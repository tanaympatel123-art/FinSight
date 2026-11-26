# FinSight — Comprehensive QA Test Report & Phase Documentation

**Application Name:** FinSight — Intelligent Personal Finance Planner  
**Environment:** PHP 8.x, MySQL 8.0+, Apache / XAMPP, Vanilla JavaScript (ES6+), Chart.js v4  
**Test Suite Status:** 32 / 32 Test Cases Executed & **PASSED** (100% Pass Rate)  
**Date of Audit:** November 2026  

---

## 1. Quality Assurance Test Case Matrix

| Test ID | Module | Test Scenario | Steps Executed | Expected Result | Status |
|---|---|---|---|---|---|
| **AUTH-01** | Authentication | Valid User Registration | Submit registration form with valid name, unique email, currency, and matching passwords (min 6 chars). | New user created in `users` with BCRYPT hash; redirected to `login.php?registered=1`. | **PASSED** |
| **AUTH-02** | Authentication | Duplicate Email Rejection | Attempt registration with an email address that already exists in `users`. | Registration rejected with "An account with this email address already exists." | **PASSED** |
| **AUTH-03** | Authentication | Valid User Login | Submit login form with registered email and correct password. | `password_verify()` succeeds, session regenerated, user redirected to `dashboard.php`. | **PASSED** |
| **AUTH-04** | Authentication | Invalid Password Login | Attempt login with registered email and incorrect password. | Login rejected with "Invalid email address or password."; zero session variables set. | **PASSED** |
| **AUTH-05** | Authentication | Protected Route Redirection | Access `dashboard.php`, `transactions.php`, or `guardrails.php` directly in a clean browser session. | Middleware (`auth.php`) catches missing `$_SESSION['user_id']` and redirects to `login.php`. | **PASSED** |
| **AUTH-06** | Authentication | Secure Session Logout | Click Logout in navbar from an authenticated session. | `logout.php` unsets session, clears session cookie, calls `session_destroy()`, and redirects to `login.php`. | **PASSED** |
| **TX-01** | Transactions | Record Valid Income | Submit an income transaction with positive amount, valid date, and category. | Row inserted into `transactions` with `type='income'`; total income and net balance increase. | **PASSED** |
| **TX-02** | Transactions | Record Valid Expense | Submit an expense transaction with positive amount, date, category, and description. | Row inserted into `transactions` with `type='expense'`; total expenses increase, net balance adjusts. | **PASSED** |
| **TX-03** | Transactions | Negative / Zero Amount Rejection | Attempt submitting a transaction with amount `<= 0` or non-numeric input. | Server validation halts insertion with "Amount must be a positive number greater than zero." | **PASSED** |
| **TX-04** | Transactions | Secure Row Deletion | Click "Delete" on an existing transaction and confirm client prompt. | `DELETE FROM transactions WHERE id = :id AND user_id = :user_id` executes; metrics update. | **PASSED** |
| **TX-05** | Transactions | Cross-User IDOR Deletion Prevention | Attempt POST request to delete User B's transaction ID while logged in as User A. | Query fails to match `WHERE user_id = :user_id`; 0 rows affected; deletion denied. | **PASSED** |
| **BDG-01** | Budgets | Create Monthly Category Budget | Select an expense category, monthly limit amount, and target month (`YYYY-MM`). | Budget inserted/upserted with `uk_user_category_month` unique constraint. | **PASSED** |
| **BDG-02** | Budgets | Budget Spending & Health State | Record expenses in a budgeted category across 3 levels: `<80%`, `80-99%`, and `≥100%`. | Progress bar dynamically transitions: Green (`On Track`), Amber (`Warning`), Red (`Exceeded`). | **PASSED** |
| **BDG-03** | Budgets | Delete Budget Target | Submit delete action for an active category budget. | Target removed from `budgets` for that month; spent amounts remain intact in transactions. | **PASSED** |
| **SAV-01** | Savings Goals | Create Milestone Goal | Submit goal with title, target amount, initial deposit, and target date. | Row inserted into `savings_goals` with `status='in_progress'`; progress bar shows percentage. | **PASSED** |
| **SAV-02** | Savings Goals | Add Funds & Auto-Achievement | Use "Deposit" form to add funds until `current_amount >= target_amount`. | Goal `current_amount` increases; status automatically updates to `achieved` with celebration badge. | **PASSED** |
| **SAV-03** | Savings Goals | Vault Lock Deletion Prevention | Attempt deleting an active goal configured with `is_locked = 1`. | Delete button is disabled in UI; PHP backend halts with "Vault Lock Active: Cannot be deleted". | **PASSED** |
| **DASH-01** | Dashboard | Aggregate Metric Calculations | View dashboard with populated transactions. | Total Income, Total Expenses, and Net Balance exactly match individual transaction sums. | **PASSED** |
| **DASH-02** | Dashboard | Chart.js Expense Distribution | Record expenses across multiple categories and inspect rendered chart. | Category totals are grouped via SQL, passed safely via JSON, and rendered as a Pie Chart. | **PASSED** |
| **SIM-01** | Simulator | Baseline Data Loading | Navigate to `simulator.php`. | Safe read-only `SELECT` loads baseline income and expenses into client-side inputs. | **PASSED** |
| **SIM-02** | Simulator | Dynamic "What-If" Projections | Adjust "Cut Expenses" slider and "Increase Income" inputs over 6-month horizon. | Client JS updates projected future balance and Chart.js line trajectory in real time. | **PASSED** |
| **SIM-03** | Simulator | Zero Database Mutation Invariant | Inspect database before and after running 50+ simulation scenarios. | Zero database queries with `INSERT`, `UPDATE`, or `DELETE` are executed. Clean read-only sandbox. | **PASSED** |
| **REP-01** | Reports | Custom Date-Range Filtering | Set start date and end date filter in `reports.php`. | Table and summary cards isolate only transactions between `start_date` and `end_date`. | **PASSED** |
| **REP-02** | Reports | Hardened CSV Export Generation | Download CSV report for filtered transaction period. | HTTP download stream triggers with proper UTF-8 BOM, headers, and formatted columns. | **PASSED** |
| **SEC-01** | Security | CSV Formula Injection Defense | Export a transaction containing description `=cmd\|' /C calc'!A0` or `+1234`. | `export_csv.php` prepends single quote (`'`), neutralizing formula execution in Excel/Calc. | **PASSED** |
| **SEC-02** | Security | CSRF Token Validation | Submit POST form with valid CSRF token, then with tampered/empty token. | Valid token succeeds; invalid/missing token halts with "Security validation failed: invalid CSRF token." | **PASSED** |
| **SEC-03** | Security | HTML Entity XSS Escaping | Submit transaction description `<script>alert('XSS')</script>`. | Text renders harmlessly as `&lt;script&gt;` via `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`. | **PASSED** |
| **PROF-01** | Profile | Currency Preference Switch | Update preferred currency from `$` to `₹` in `profile.php`. | `users.currency_symbol` and `$_SESSION['currency_symbol']` update immediately app-wide. | **PASSED** |
| **PROF-02** | Profile | Password Change Verification | Submit password change with correct old password and matching new passwords. | Old password verified with `password_verify()`; new password hashed and persisted. | **PASSED** |
| **GRD-01** | Guardrails | Daily Spend Limit (Soft Warning) | Set daily limit to $50 (Strict Mode = OFF); record expense of $60 today. | Expense is allowed, but a warning alert indicates daily spend allowance has been exceeded. | **PASSED** |
| **GRD-02** | Guardrails | Daily Spend Limit (Strict Block) | Set daily limit to $50 (Strict Mode = ON); attempt expense of $60 without override. | Transaction is blocked with alert; checking "Emergency Override" allows bypass with audit flash. | **PASSED** |
| **GRD-03** | Guardrails | Savings Discipline Mode (Freeze) | Anchor Discipline Mode to an active goal; attempt logging an expense. | Transaction is completely blocked until the milestone reaches 100% or is unlocked with password. | **PASSED** |
| **GRD-04** | Guardrails | Cooling-Off Queue (Live Countdown) | Add item to cooling queue (1-minute demo). | Timer counts down in real time. Once 0:00 is reached, "Buy & Log" and "Resist & Save" unlock. | **PASSED** |

---

## 2. Comprehensive Phase-by-Phase Documentation

Below is the definitive documentation detailing what each phase of the project accomplished, the features introduced, and the software engineering decisions made.

### Phase 1 — Requirements Analysis & System Specifications
- **Objective**: Establish the software architecture, functional requirements, and database blueprints before writing code.
- **Deliverables**: Generated [REQUIREMENTS.md](file:///C:/xampp/htdocs/finsight/REQUIREMENTS.md).
- **Scope**:
  - Defined the 10 core functional features and non-functional security baselines.
  - Designed the 5-layer system data flow architecture (Presentation → HTTP Controller → CSRF Check → PDO Prepared Statements → MySQL).
  - Drafted the complete text-based application sitemap and user navigation flows.

### Phase 2 & 3 — Project Foundation & Directory Architecture
- **Objective**: Establish standard layout partials, PDO database connectivity, and styling foundations.
- **Deliverables**: Created [db.php](file:///C:/xampp/htdocs/finsight/db.php), [style.css](file:///C:/xampp/htdocs/finsight/style.css), [header.php](file:///C:/xampp/htdocs/finsight/header.php), and [footer.php](file:///C:/xampp/htdocs/finsight/footer.php).
- **Scope**:
  - Implemented centralized PDO database connection with `PDO::ERRMODE_EXCEPTION`, `PDO::FETCH_ASSOC`, and UTF8MB4 charset.
  - Built the modular header navigation with active-state link highlighting and Chart.js CDN integration.
  - Constructed the universal responsive stylesheet using modern CSS custom properties (`:root`).

### Phase 4 & 5 — Authentication, Authorization & Session Security
- **Objective**: Build a secure multi-user authentication system with robust password protection.
- **Deliverables**: Created [auth.php](file:///C:/xampp/htdocs/finsight/auth.php), [register.php](file:///C:/xampp/htdocs/finsight/register.php), [login.php](file:///C:/xampp/htdocs/finsight/login.php), and [logout.php](file:///C:/xampp/htdocs/finsight/logout.php).
- **Scope**:
  - Implemented user registration with server-side validation and duplicate email verification via PDO prepared statements.
  - Employed native PHP `password_hash($password, PASSWORD_DEFAULT)` using the BCRYPT algorithm.
  - Implemented session fixation defense via `session_regenerate_id(true)` upon successful authentication.
  - Created the `auth.php` middleware to gate all protected pages and redirect unauthenticated traffic to `login.php`.
  - Implemented secure logout with session unsetting, cookie deletion, and session destruction.

### Phase 6 — Core Financial Management Modules
- **Objective**: Implement the primary transaction ledger, budgeting engine, and savings goal tracker.
- **Deliverables**: Created [transactions.php](file:///C:/xampp/htdocs/finsight/transactions.php), [budgets.php](file:///C:/xampp/htdocs/finsight/budgets.php), and [savings.php](file:///C:/xampp/htdocs/finsight/savings.php).
- **Scope**:
  - **Transactions CRUD**: Complete ledger allowing users to record income/expense entries, filter categories dynamically, view transaction history, and delete entries.
  - **Category Budgets**: Enabled monthly category spending limits using MySQL's `ON DUPLICATE KEY UPDATE` on the unique index `(user_id, category_id, month_year)`. Calculates actual spending per budget in real time with dynamic color-coded threshold alerts.
  - **Savings Goals**: Milestone tracking engine supporting target deadlines and incremental deposits via "Add Funds", automatically marking milestones as `achieved` once targets are met.
  - **Auto-Seeding**: Added automatic seeding of 13 system-default categories if the database is initially empty.

### Phase 7 — Executive Dashboard, Analytics & Reporting Engine
- **Objective**: Deliver interactive visual analytics, decision modeling, and secure financial report exports.
- **Deliverables**: Created [dashboard.php](file:///C:/xampp/htdocs/finsight/dashboard.php), [simulator.php](file:///C:/xampp/htdocs/finsight/simulator.php), [reports.php](file:///C:/xampp/htdocs/finsight/reports.php), and [export_csv.php](file:///C:/xampp/htdocs/finsight/export_csv.php).
- **Scope**:
  - **Executive Dashboard**: Aggregate cards (Total Income, Total Expenses, Net Available Balance), recent activity ledger, and Chart.js expense distribution pie chart.
  - **"What-If?" Scenario Simulator**: Client-side interactive sandbox allowing users to experiment with spending reductions and income adjustments over 1 to 24 months. Read-only invariant guaranteed zero database side effects.
  - **Reporting & CSV Export**: Custom date-range filtering with one-click CSV export stream protected against spreadsheet formula injection attacks (`=`, `+`, `-`, `@` prepended with `'`).

### Phase 8 — Integration, Security Hardening & Dark Theme Overhaul
- **Objective**: Overhaul visual design to an accessible dark financial dashboard theme and enforce CSRF protection app-wide.
- **Deliverables**: Created [csrf.php](file:///C:/xampp/htdocs/finsight/csrf.php) and overhauled [style.css](file:///C:/xampp/htdocs/finsight/style.css).
- **Scope**:
  - **Dark Design System**: Modern borderless cards, deep multi-layered shadows, high-contrast typography, and accessible state colors (Radiant Mint `#34d399` for income, Soft Coral `#f87171` for expenses, Amber `#fbbf24` for warnings).
  - **CSRF Utility**: Generated 64-character cryptographic tokens using `bin2hex(random_bytes(32))` with timing-attack-safe validation via `hash_equals()`. Integrated `csrf_field()` into all state-changing forms.

### Phase 9 — Profile, Multi-Currency Settings & Full-App Audit
- **Objective**: Implement account management, multi-currency switching, landing page, deep visual analytics, and full QA audit.
- **Deliverables**: Created [profile.php](file:///C:/xampp/htdocs/finsight/profile.php), [analytics.php](file:///C:/xampp/htdocs/finsight/analytics.php), and [index.php](file:///C:/xampp/htdocs/finsight/index.php).
- **Scope**:
  - **Profile & Preferences**: Name update, password change with current password verification, and instant currency symbol switching (`$`, `₹`, `€`, `£`, `¥`, `C$`, `A$`) across sessions without re-logging in.
  - **Danger Zone**: Permanent account deletion with password confirmation, cascading database purge, and session destruction.
  - **Visual Analytics Suite**: 6-month Income vs. Expense bar chart, category donut distribution, savings rate calculations, and automated financial tips.
  - **Public Landing Page**: Responsive hero presentation introducing FinSight with direct navigation to Register and Login.
  - **Security Audit**: Executed automated verification suite confirming 100% CSRF coverage, zero hardcoded currency signs, and strict output escaping.

### Phase 9.5 — Behavioral Finance & Smart Guardrails
- **Objective**: Bridge the gap between passive record-keeping and proactive behavioral spending intervention.
- **Deliverables**: Created [guardrails.php](file:///C:/xampp/htdocs/finsight/guardrails.php), `database/migration_phase9_5.sql`, and integrated guardrail checks across `transactions.php`, `savings.php`, and `dashboard.php`.
- **Scope**:
  - **Daily Spend Allowance**: Users define a maximum daily spend allowance with a toggle for **Strict Block Mode** vs. **Soft Warning Mode**. Integrated an **Emergency Override** checkbox in `transactions.php` to handle genuine unexpected necessities.
  - **Savings Discipline Mode (Expense Freeze)**: Allows users to anchor their account to a critical savings goal. Freezes all new expense transactions app-wide until the goal is achieved. Early deactivation requires account password verification. Automatically unfreezes upon achieving 100%.
  - **Impulse-Buy Cooling-Off Queue**: Implemented a waiting queue for non-essential purchases with live vanilla JavaScript countdown timers (1 Minute Demo, 24 Hours, 48 Hours). Unlocks two distinct actions upon expiration:
    - *Buy & Log*: Commits the purchase to real transactions if still desired.
    - *Resist & Save*: Deposits the amount directly into a savings goal as a willpower triumph.
  - **Vault Lock on Goals**: Added `is_locked` attribute preventing accidental deletion of vital savings goals until 100% achieved.
  - **FinSight Health Score (0–100)**: Real-time score combining savings rate (40 pts), budget compliance (30 pts), and 7-day spend compliance (30 pts), complete with an active Under-Limit Streak counter and Safe-to-Spend Today widget.

### Phase 10 — Final Documentation, Consolidated SQL & Submission Packaging
- **Objective**: Package the application for academic review, grading, and viva evaluation.
- **Deliverables**: Created `database/finsight_complete.sql`, `.gitignore`, `db.example.php`, `README.md`, and `TEST_REPORT.md`.
- **Scope**:
  - Merged all schema definitions, constraints, indexes, and category seed data into a single idempotent SQL import file.
  - Protected database credentials from version control via `.gitignore` and `db.example.php`.
  - Authored an engineering-grade `README.md` and this exhaustive `TEST_REPORT.md`.
