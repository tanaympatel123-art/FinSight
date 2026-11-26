# FinSight — Systems Analysis & Requirements Specification Document

**Document Version:** 1.0.0  
**Role:** Systems Analyst  
**Project:** FinSight Personal Finance Application  
**Target Environment:** PHP 8.x, MySQL 8.0+, HTML5, CSS3, Vanilla JavaScript, Chart.js  

---

## 1. Problem Statement & Objectives

### 1.1 Problem Statement
Many students and young adults struggle to maintain control over their personal finances. Fragmented record-keeping, lack of budget visibility, and complex existing financial software lead to impulse spending, poor savings habits, and financial anxiety. Existing tools are often bloated, subscription-gated, or lack non-destructive decision-testing capabilities.

### 1.2 System Objectives
FinSight aims to solve these problems by offering a modern, accessible, responsive, and secure personal finance application that allows users to:
1. **Record & Categorize**: Seamlessly log income and expense transactions with custom and pre-defined categories.
2. **Visualize Health**: View real-time aggregated metrics (Total Balance, Monthly Income, Monthly Expenses) and dynamic Chart.js visualizations.
3. **Control Spending**: Establish monthly budget limits per category and receive dynamic color-coded threshold alerts.
4. **Achieve Goals**: Define milestone savings goals with target dates and visual progress tracking.
5. **Experiment Risk-Free**: Test hypothetical financial adjustments using a **"What-If?" Scenario Simulator** with zero side-effects on actual financial records.
6. **Generate Reports**: Review period-based summaries and export secure CSV financial reports.

---

## 2. System Architecture & Data Flow

### 2.1 Technology Stack
- **Presentation Layer (Frontend)**: Semantic HTML5, Custom Responsive CSS3 (CSS Variables, Flexbox, Grid), Vanilla JavaScript (ES6+), Chart.js v4.
- **Application Layer (Backend)**: Native PHP 8.x (Modular Architecture, Session Auth, OOP Helper Wrappers).
- **Data Layer (Database)**: MySQL 8.0+ / MariaDB via PHP Data Objects (**PDO**) driver with prepared statements and parameter binding.

### 2.2 End-to-End Data Flow Architecture

```
+-----------------------------------------------------------------------------+
|                            PRESENTATION LAYER                               |
|   HTML5 Semantic Layout  |  Custom Responsive CSS3  |  Vanilla JS & Chart.js    |
+---------------------------------------+-------------------------------------+
                                        | HTTP / HTTPS Requests (Forms / Fetch)
                                        v
+-----------------------------------------------------------------------------+
|                            APPLICATION LAYER                                |
|   PHP Controller Pages (dashboard.php, transactions.php, simulator.php...)  |
|   Central Auth Check & CSRF Protection (includes/auth.php, includes/csrf.php)|
+---------------------------------------+-------------------------------------+
                                        | PDO Prepared Statements & Binding
                                        v
+-----------------------------------------------------------------------------+
|                              DATA PERSISTENCE                               |
|   MySQL Relational Database (users, categories, transactions, budgets...)   |
+-----------------------------------------------------------------------------+
```

1. **Client Interaction**: User triggers an action (e.g., submitting a transaction or adjusting a budget limit).
2. **Security Verification**: Backend verifies PHP Session, validates anti-CSRF token, and sanitizes input data.
3. **Business Logic Execution**: PHP application validates business rules (e.g., category existence, positive amounts, date formats).
4. **Data Access via PDO**: Query executed using prepared statements with parameter binding strictly scoped to the authenticated user (`WHERE user_id = :user_id`).
5. **Response Generation**: Server returns updated HTML view or JSON response; client updates dynamic UI components and Chart.js instances without full reloads where applicable.

---

## 3. Functional Requirements (10 Core Features)

1. **User Authentication & Session Management**:
   - User registration with validation (full name, unique email, strong password).
   - BCRYPT password hashing using `password_hash()` and verification via `password_verify()`.
   - Secure login, session initialization, session timeout, and clean logout.
   - Access control middleware enforcing authentication on protected pages.

2. **Interactive Financial Dashboard**:
   - Real-time summary cards: Total Available Balance, Monthly Income, Monthly Expense.
   - Category budget health widget with progress meters.
   - Savings goals snapshot widget.
   - Quick Add Transaction modal dialog.
   - Recent activity list with status pills.

3. **Transaction Management System (CRUD)**:
   - Create, Read, Edit, and Delete income and expense entries.
   - Assign categories, transaction date, amount (`DECIMAL(12,2)`), and description.
   - Search bar and multi-filter controls (Date range, Transaction Type, Category).
   - Pagination and sorting for historical data.

4. **Category & System Taxonomy**:
   - Pre-populated system categories (e.g., Salary, Freelance, Food & Dining, Rent, Utilities, Entertainment).
   - Support for custom user-created income and expense categories with color codes.

5. **Budget Planning & Threshold Alerting**:
   - Monthly category spending limits (e.g., `$300/month` for Dining Out).
   - Automatic monthly aggregation of actual category spending.
   - Visual indicator states: **Normal** (`< 80%`), **Warning** (`80-99%`), and **Exceeded** (`>= 100%`).

6. **Savings Goal Milestone Tracker**:
   - Create savings goals (Title, Target Amount, Current Amount, Target Date).
   - Deposit / Withdraw progress logging.
   - Completion state calculation and milestone celebration badge upon reaching 100%.

7. **Financial Analytics & Visualizations**:
   - Income vs. Expense monthly bar chart comparison (Chart.js).
   - Expense distribution pie/donut chart by category.
   - Net savings trend line chart over time.
   - Automated financial insight cards (e.g., "Dining accounts for 35% of your monthly spending").

8. **"What-If?" Financial Scenario Simulator**:
   - Interactive sandbox allowing users to model hypothetical spending cuts or income increases.
   - Side-by-side comparison of current metrics vs. projected scenario metrics.
   - **Guaranteed non-destructive execution**: Scenario calculations are performed in memory with zero database mutations.

9. **Financial Reports & Safe CSV Export Engine**:
   - Period-based financial summary report generator.
   - Printable report view layout.
   - Safe CSV download engine hardened against spreadsheet formula injection (`=`, `+`, `-`, `@`).

10. **User Profile & Preference Settings**:
    - Update profile name and preferred currency symbol (`$`, `₹`, `€`, `£`).
    - Password update with current password verification.
    - Account deletion option with confirmation gate.

---

## 4. Non-Functional Requirements

### 4.1 Security Requirements
- **Password Hashing**: Passwords stored using BCRYPT (`PASSWORD_DEFAULT` in PHP). Plaintext passwords are never logged or stored.
- **SQL Injection Prevention**: 100% of database queries use PDO prepared statements with strict parameter binding. No raw SQL concatenation.
- **Cross-Site Request Forgery (CSRF)**: Cryptographically secure CSRF tokens generated per session and validated on all POST/mutating requests.
- **Cross-Site Scripting (XSS)**: Context-aware HTML entity escaping applied via `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` on all dynamic user outputs.
- **Row-Level Data Isolation**: All query statements explicitly scope records using `WHERE user_id = :user_id` to prevent cross-user data leakage.
- **CSV Formula Injection Defense**: CSV cell values starting with `=`, `+`, `-`, or `@` prepended with a single quote `'` to prevent arbitrary command execution when opened in Microsoft Excel or LibreOffice Calc.
- **Session Security**: Cookies set with `HttpOnly` and `SameSite=Strict` flags; session ID regenerated upon login/logout (`session_regenerate_id()`).

### 4.2 Performance & Usability Requirements
- **Page Load Speed**: Sub-200ms local server response time for core page loads.
- **Responsive Layout**: Seamless presentation across Mobile (320px+), Tablet, and Desktop viewports using mobile-first CSS Flexbox/Grid.
- **Lightweight Footprint**: Standard vanilla JavaScript and single lightweight Chart.js library to eliminate framework bloat.
- **Database Optimization**: 3rd Normal Form (3NF) relational schema with composite indexes on high-frequency lookup columns `(user_id, transaction_date)` and `(user_id, type)`.
- **Accessibility**: High contrast ratio text, clear keyboard focus rings, semantic HTML structure, and form element label associations.

---

## 5. User Flow / Sitemap Architecture

```
FinSight Application Sitemap
│
├── Public Landing Page (index.php)
│   ├── User Registration Page (register.php)
│   └── User Login Page (login.php)
│
└── Authenticated Application Workspace (Session Enforced)
    │
    ├── Dashboard (dashboard.php) ── [Central Overview Hub]
    │   ├── Quick Add Transaction Modal
    │   ├── Balance / Income / Expense Widgets
    │   ├── Budget Usage Preview Widget
    │   └── Savings Goal Snapshot Widget
    │
    ├── Transactions Manager (transactions.php)
    │   ├── Search & Multi-Filter Controls
    │   ├── Add / Edit Transaction Modals
    │   └── Delete Transaction Confirmation Modal
    │
    ├── Budgets Manager (budgets.php)
    │   └── Create / Edit Category Budget Modals
    │
    ├── Savings Goals Manager (savings.php)
    │   ├── Create Savings Goal Modal
    │   └── Deposit / Withdraw Progress Modal
    │
    ├── Analytics & Insights (analytics.php)
    │   └── Dynamic Chart.js Analytics & Automated Insights
    │
    ├── "What-If?" Simulator (simulator.php)
    │   └── Hypothetical Scenario Sandbox (Zero Database Side-Effects)
    │
    ├── Reports & CSV Export (reports.php)
    │   ├── Summary Period Date Range Selector
    │   └── Secure CSV Download Engine (export_csv.php)
    │
    ├── Profile & Settings (profile.php)
    │   ├── Currency Preference Selector
    │   ├── Password Change Form
    │   └── Account Deletion Confirmation Modal
    │
    └── Logout Handler (logout.php)
```

---

## 6. Document Sign-Off & Verification

This Requirements Analysis document defines the technical scope, functional specs, non-functional security baseline, and system sitemap for the **FinSight** project. All subsequent database schema designs, backend scripts, and frontend views will strictly conform to this specification.
