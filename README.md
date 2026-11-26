# FinSight — Intelligent Personal Finance Planner & Behavioral Guardrails

> **FinSight** is a modern, responsive, full-stack personal finance web application built from scratch with native PHP, MySQL, Chart.js, and Vanilla JavaScript to help students and individuals achieve financial clarity, conquer impulsive spending, and hit ambitious savings goals.

---

## 1. Problem Statement & System Vision

Personal financial management is frequently impeded by fragmented record-keeping, lack of budget visibility, and behavioral psychology traps such as impulsive buying and post-purchase regret. Conventional budgeting tools are often bloated, ad-supported, subscription-gated, or merely passive trackers that record financial damage after it has occurred.

**FinSight** addresses these challenges through a proactive dual architecture:
1. **Core Accounting & Planning**: Real-time cash flow tracking, categorized income/expense management, monthly budget threshold monitoring, milestone savings tracking, and historical reporting.
2. **Behavioral Finance & Smart Guardrails**: Proactive intervention tools including strict daily spend allowances with emergency overrides, a savings discipline mode (expense freeze), an impulse-buy cooling-off queue with real-time countdown timers, and an automated financial health score (0–100).

---

## 2. Complete Feature List

### Core Financial Modules
- **User Authentication & Session Security**: Secure registration, email uniqueness verification, BCRYPT password hashing, session regeneration to mitigate fixation, and clean logout.
- **Dynamic Executive Dashboard**: Live calculated summary cards (Total Income, Total Expenses, Net Available Balance), recent transaction activity feed, and an interactive Chart.js expense distribution pie chart.
- **Transactions Management (Full CRUD)**: Record, view, filter, and delete income/expense transactions with positive amount validation and strict row-level isolation.
- **Category Budgeting with Threshold Alerts**: Category-specific monthly limits with dynamic color-coded visual health states:
  - *On Track* (`< 80%` usage — green)
  - *Warning* (`80% – 99%` usage — amber)
  - *Exceeded* (`≥ 100%` usage — red)
- **Milestone Savings Goals & Deposits**: Create milestone goals with target dates and progress meters. Make incremental deposits via the "Add Funds" feature with automatic transition to `achieved`.
- **Visual Analytics Suite (`analytics.php`)**: 6-month historical cash flow trend bar charts, expense category donut distributions, savings rate metrics, and 50/30/20 behavioral tips.
- **"What-If?" Scenario Simulator (`simulator.php`)**: Purely client-side interactive sandbox that models the multi-month impact of spending cuts and income boosts. **Strict invariant:** 100% read-only with zero database mutations.
- **Financial Reports & Hardened CSV Export (`reports.php` / `export_csv.php`)**: Custom date-range financial filtering with one-click CSV export hardened against spreadsheet formula injection attacks.
- **Profile & Multi-Currency Preferences (`profile.php`)**: Manage account credentials, secure password updates, and switch between 7 major currency symbols (`$`, `₹`, `€`, `£`, `¥`, `C$`, `A$`) with instant session-wide reflection.

### Behavioral Finance Guardrails (Phase 9.5)
- **Daily Spend Allowance Controls**: Define a maximum daily spend limit in your preferred currency. Toggle between **Soft Warning Mode** and **Strict Block Mode**.
- **Emergency Override Gate**: In Strict Mode, attempts to exceed the daily limit are blocked unless the user explicitly checks the emergency override acknowledgment.
- **Savings Discipline Mode (Expense Freeze)**: Anchor your account to an active milestone savings goal. While active, FinSight freezes all new expense entries until the milestone reaches 100%. Early unlock requires entering your account password.
- **Impulse-Buy Cooling-Off Queue**: Place desired non-essential purchases into a holding queue with a live countdown timer (1 Minute Demo, 24 Hours, or 48 Hours). Once the cooldown timer expires:
  - *Buy & Log*: Logs the purchase to real transactions if the desire persists.
  - *Resist & Save*: Redirects the money directly into a savings goal as a celebration of willpower.
- **Vault Lock on Goals**: Lock critical savings goals to prevent deletion or cancellation until 100% achieved.
- **FinSight Health Score (0–100)**: Proprietary financial wellness score derived from monthly savings rate (max 40 pts), budget limit compliance (max 30 pts), and 7-day spending limit compliance (max 30 pts), along with an active Under-Limit Streak counter.

---

## 3. Technology Stack & Architecture

- **Frontend**: Semantic HTML5, Custom Mobile-First CSS3 (CSS Custom Properties `:root`, Flexbox, Grid, flat vector dark theme), Vanilla JavaScript (ES6+), Chart.js (v4 via CDN).
- **Backend**: Native PHP 8.x (Procedural / Modular DAO pattern, session auth, PDO prepared statements).
- **Database**: MySQL 8.0+ / MariaDB (InnoDB, UTF8MB4 charset, fixed-precision `DECIMAL(12,2)` for monetary values).

### End-to-End System Architecture Diagram

```
+---------------------------------------------------------------------------------+
|                                PRESENTATION LAYER                               |
|   HTML5 Semantic Layout  |  Flat Vector Dark CSS3  |  Vanilla JS & Chart.js v4  |
+----------------------------------------+----------------------------------------+
                                         | HTTP / HTTPS Requests (Forms & GET/POST)
                                         v
+---------------------------------------------------------------------------------+
|                                APPLICATION LAYER                                |
|   Routing Controllers (dashboard.php, transactions.php, guardrails.php...)       |
|   Middleware & Utilities:                                                       |
|     - auth.php   : Session verification & protected route redirection           |
|     - csrf.php   : Cryptographic token generation & hash_equals() validation    |
|     - db.php     : Centralized PDO connection with ERRMODE_EXCEPTION            |
+----------------------------------------+----------------------------------------+
                                         | Parameterized Queries (Zero String Concatenation)
                                         v
+---------------------------------------------------------------------------------+
|                                DATA PERSISTENCE                                 |
|   MySQL Database (finsight_db)                                                  |
|     - users          : Credentials, currency, daily limits, discipline lock     |
|     - categories     : System-wide (NULL user_id) & custom user categories      |
|     - transactions   : Income and expenses with (user_id, date) indexing        |
|     - budgets        : Category monthly limits with (user, cat, month) unique   |
|     - savings_goals  : Milestone targets, current progress, Vault Lock         |
|     - cooling_queue  : Impulse buys with unlock_at timestamps and statuses      |
+---------------------------------------------------------------------------------+
```

---

## 4. Directory & File Structure

```
finsight/
├── assets/
│   └── css/
│       └── style.css            # Mirrored copy of core dark theme stylesheet
├── config/
│   └── database.php             # Database configuration wrapper
├── database/
│   ├── finsight_complete.sql    # Consolidated single-step importable schema + seed data
│   ├── migration_phase9_5.sql   # Standalone migration script for Phase 9.5
│   └── schema.sql               # Base relational schema
├── includes/
│   ├── auth.php                 # Mirrored auth middleware
│   ├── csrf.php                 # Mirrored CSRF utility
│   ├── footer.php               # Mirrored footer layout
│   └── header.php               # Mirrored header layout
├── .gitignore                   # Version control excludes for secrets & temp files
├── analytics.php                # Visual analytics, trends, and financial health tips
├── auth.php                     # Authentication gatekeeper middleware
├── budgets.php                  # Category monthly budget planner & threshold tracker
├── csrf.php                     # CSRF token generator & timing-safe validator
├── dashboard.php                # Executive dashboard with Health Score, Safe-to-Spend & charts
├── db.example.php               # Database configuration template with placeholder credentials
├── db.php                       # Active PDO database connection (excluded by .gitignore)
├── export_csv.php               # Binary CSV stream exporter with formula injection defense
├── footer.php                   # Shared HTML footer layout
├── guardrails.php               # Smart Guardrails Hub (Daily limit, Freeze, Cooling queue)
├── header.php                   # Shared HTML header, navbar, and Chart.js integration
├── index.php                    # Public landing page with feature cards & CTA
├── login.php                    # User authentication with BCRYPT verification
├── logout.php                   # Secure session and cookie destruction handler
├── profile.php                  # Profile management, currency switcher & danger zone
├── register.php                 # Account registration with duplicate email defense
├── reports.php                  # Period-based financial reporting view
├── REQUIREMENTS.md              # Systems analysis & software requirements specification
├── savings.php                  # Savings milestone tracker with Vault Lock & deposits
├── simulator.php                # Read-only "What-If?" Scenario Simulator engine
├── style.css                    # Universal responsive dark theme design system
├── TEST_REPORT.md               # QA test matrix & phase-by-phase documentation
└── transactions.php             # Core transaction CRUD with guardrail limit enforcement
```

---

## 5. Local Setup & Installation Instructions

### Prerequisites
- **Web Server**: Apache (via XAMPP, WAMP, MAMP, or native Apache).
- **Database**: MySQL 8.0+ or MariaDB.
- **PHP**: PHP 8.0 or higher with `pdo_mysql` enabled.

### Step-by-Step Installation

1. **Clone or Copy the Repository**:
   Place the project directory in your web server's document root (for XAMPP on Windows: `C:\xampp\htdocs\finsight`).

2. **Start Apache & MySQL**:
   Open the XAMPP Control Panel and click **Start** next to Apache and MySQL.

3. **Import the Consolidated Database Schema**:
   - Open your browser and navigate to phpMyAdmin: `http://localhost/phpmyadmin/`.
   - Click on the **Import** tab in the top navigation.
   - Choose the file: `database/finsight_complete.sql` located inside the project folder.
   - Click **Import** at the bottom.
   - *(Alternative via MySQL CLI)*:
     ```bash
     mysql -u root -p < C:\xampp\htdocs\finsight\database\finsight_complete.sql
     ```
   - This creates `finsight_db`, configures all 6 tables with foreign keys and indexes, and seeds the 13 default global categories.

4. **Configure Database Credentials**:
   - In the root folder, verify `db.php` exists. If configuring from scratch, copy the template:
     ```bash
     cp db.example.php db.php
     ```
   - Open `db.php` and verify the connection settings:
     ```php
     $host    = '127.0.0.1';
     $dbname  = 'finsight_db';
     $user    = 'root';
     $pass    = ''; // Empty by default in XAMPP
     ```

5. **Launch FinSight**:
   - Open your web browser and navigate to:
     `http://localhost/finsight/`
   - You will see the public landing page. Click **Create Free Account** (`register.php`) to set up your primary user account, choose your preferred currency symbol, and begin managing your finances!

---

## 6. Security Architecture & Threat Mitigations

| Security Domain | Risk Addressed | Implementation Mechanism |
|---|---|---|
| **SQL Injection (SQLi)** | Unauthorized DB query manipulation | 100% of database interactions utilize PDO prepared statements with strict parameter binding (`:param`). Zero raw SQL variable concatenation. |
| **Credential Safety** | Leaked / plaintext password breaches | Passwords are cryptographically hashed using native BCRYPT (`password_hash(..., PASSWORD_DEFAULT)`). Plaintext passwords are never logged or stored. |
| **Cross-Site Request Forgery (CSRF)** | Unauthorized state-changing actions | Standalone utility (`csrf.php`) generates a 64-character token via `bin2hex(random_bytes(32))`. Verified on all mutating POST requests using `hash_equals()`. |
| **Cross-Site Scripting (XSS)** | Malicious script injection in views | Context-aware HTML entity encoding applied to all dynamic outputs via `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')`. |
| **Insecure Direct Object References (IDOR)** | Cross-user data leakage | Strict row-level isolation on every query: `WHERE user_id = :user_id`. Users cannot view, modify, or delete another user's records even if IDs are guessed. |
| **Spreadsheet Formula Injection** | Remote code execution in Excel / Calc | During CSV export (`export_csv.php`), any cell starting with `=`, `+`, `-`, or `@` is prepended with a single quote (`'`), neutralizing formula execution. |
| **Session Fixation & Hijacking** | Reused session identifiers | `session_regenerate_id(true)` is executed upon successful login and privilege changes. Cookies are invalidated upon logout. |
| **Sandbox Mutation Tampering** | Scenario testing corrupting live data | The "What-If?" Simulator (`simulator.php`) is strictly read-only, executing only `SELECT` statements with zero mutation queries. |

---

## 7. Known Limitations & Future Roadmap

### Current Scope & Limitations
- Single base currency per user profile (can be switched at any time, but does not perform live FX rate conversions between multiple currencies simultaneously).
- Local session storage (standard student/college full-stack deployment rather than distributed Redis caching).

### Future Roadmap
- Multi-currency wallet with automatic real-time API exchange rate conversions.
- Recurring transaction scheduler with automated monthly logging.
- AI-driven conversational advisor for personalized spending recommendations based on the FinSight Health Score.
