# Centralized Admission Portal (CAP) – Mahatma Gandhi University

A complete, modular **Centralized Admission Portal (CAP)** for undergraduate admissions under **Mahatma Gandhi University (MG University), Kottayam**, built from scratch using **Core PHP (PDO)**, **MySQL**, **HTML5**, **CSS3**, **Bootstrap 5**, **JavaScript**, and **AJAX**.

---

## Key Features & Modules

### 1. Public Landing Page (`index.php`)
- University branding, About CAP, Important Dates, Fee Structure, Public Notifications, Application Instructions, and Affiliated Colleges overview.
- Live statistics pulled directly from MySQL.
- Role-specific login links (Student, College, Administrator) and Student Registration.

### 2. Administrator Module (`admin/`)
- **Dashboard**: Real-time KPIs (students, colleges, courses, submitted/total applications, active allotments, confirmed admissions, 50% CAP seats, simulated fee revenue), category chart, and round summary.
- **College Management**: Add, edit, activate/deactivate, delete colleges, auto-generate unique College IDs (`MGUCLGxxx`) and secure random passwords, reset passwords, and assign UG courses.
- **Course Management**: Add, edit, activate/deactivate UG courses, configure eligibility rules (minimum core percentage, eligible boards, required core subjects using `,` for AND and `/` for OR), and associate with colleges.
- **Seat Matrix Management (50% CAP Rule)**: Configure college-wise & course-wise total sanctioned seats. Automatically enforces **50% CAP seats** (`floor(total * cap_percentage / 100)`) and tracks remaining non-CAP seats separately.
- **Admission Settings**: Open/close registration, configure registration/submission dates, allow/disallow post-submission edits, max rounds, max preferences, flat General & SC/ST concessional fees, max grace mark cap, CAP seat %, and allotment memo instructions.
- **Application Verification**: Search/filter student applications, verify/reject uploaded certificates, verify/adjust grace marks (auto-recalculates index mark), update status, and optionally enable editing for a specific student.
- **Centralized Allotment Engine**: Recalculate index marks & merit list, execute atomic multi-round allotment inside PDO transactions, support **higher-preference upgrades** for unconfirmed candidates, prevent duplicate allotments, publish rounds, and dispatch notifications.
- **Reports & Analytics**: Summary statistics, Student report, College report, Course-wise application report, and Allotment report with **CSV Export** and **Print** support.
- **Notifications**: Broadcast announcements to All, Students, Colleges, or the Public Landing Page.

### 3. College Module (`college/`)
- **Strict Tenant Isolation**: Every query is locked to the logged-in college's session `college_id`. Colleges cannot access another college's data.
- **Dashboard**: Total courses, 50% CAP seats, available seats, allotted students, and confirmed admissions.
- **College Profile**: View college ID and update permitted profile details.
- **Courses & Seat Matrix**: Read-only view of assigned UG courses and live CAP seat availability.
- **Allotted Students**: Search/filter allotted students, inspect candidate profiles, academic details, and uploaded documents.
- **Admission Confirmation**: Confirm or reject allotted candidates (releasing rejected seats back to the available CAP pool inside a database transaction), auto-generate Admission Numbers, and notify candidates.

### 4. Student Module (`student/`)
- **Registration & Login**: Collects personal, community, reservation, and Plus Two details; generates a unique Application Number (e.g., `MGU26CAP00001`).
- **6-Step Application Workflow**:
  1. Personal Profile (`profile.php`)
  2. Academic Details & Live Index Mark Calculation (`academic_details.php`)
  3. College & Course Preferences with AJAX course loader & priority reordering (`preferences.php` + `ajax_courses.php`)
  4. Document Upload with strict extension, size (2 MB), and `finfo` MIME validation (`documents.php`)
  5. Simulated Application Fee Payment with General / SC-ST concessional flat fee & printable receipt (`payment.php`)
  6. Final Submission Lock & Printable Application Receipt (`application.php`)
- **Allotment Result & Memo (`allotment.php`)**: View published allotment, merit rank, round-by-round history, instructions, and printable/downloadable Allotment Memo.
- **Notifications (`notifications.php`)**: Personal & university-wide inbox.

---

## Confirmed Business Rules

| Rule | Implementation |
| --- | --- |
| **Index Mark Formula** | `((Subject 1 + Subject 2 + Subject 3 + Subject 4) / (Max 1..4)) × 100 + Grace Marks` (`includes/index_calculator.php`). Languages 1 & 2 are **strictly excluded**. |
| **CAP Seat Pool** | **50%** of total sanctioned seats per college & course (`floor(total × 0.50)`). Remaining 50% tracked separately in `seat_matrix`. |
| **Allotment Allocation** | Pure Merit across all 50% CAP seats. Tie-breakers: Core 4-subject % DESC → Older DOB ASC → Total marks DESC → Earlier submission ASC. |
| **Multi-Round Upgrades** | Candidates allotted in Round *N* (and not yet confirmed) stay eligible in Round *N+1* **strictly for higher preferences**, releasing their previous seat on upgrade. Confirmed students are locked. |
| **Application Fee** | Single flat fee configured in `admission_settings` (`₹450` General / `₹200` SC/ST concession). **Simulated payment gateway only.** |

---

## Default Seed Credentials

> Passwords are stored in MySQL as verified **bcrypt (`$2y$10$`)** hashes.

| Role | Username / ID | Email | Password | Login Page |
| --- | --- | --- | --- | --- |
| **Administrator** | `admin` | `admin@mgu-cap.edu.in` | `Admin@123` | `auth/admin_login.php` |
| **College 1** | `MGUCLG101` | `principal@sbcollege.edu.in` | `College@123` | `auth/college_login.php` |
| **College 2** | `MGUCLG102` | `principal@maharajas.ac.in` | `College@123` | `auth/college_login.php` |
| **College 3** | `MGUCLG103` | `principal@cmskottayam.edu.in` | `College@123` | `auth/college_login.php` |
| **College 4** | `MGUCLG104` | `principal@shcollege.ac.in` | `College@123` | `auth/college_login.php` |

> **Security Tip:** Change the default administrator and sample college passwords after your first login.

---

## Setup Instructions (XAMPP & phpMyAdmin)

### Step 1: Install & Start XAMPP
1. Install **XAMPP** (PHP 8.0+ / MySQL or MariaDB 10.4+).
2. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.

### Step 2: Copy Project Files
1. Copy the entire `cap_portal` folder into your XAMPP `htdocs` directory:
   ```text
   C:\xampp\htdocs\cap_portal\
   ```
2. Ensure PHP's `fileinfo` extension is enabled in `C:\xampp\php\php.ini` (enabled by default in modern XAMPP) for secure MIME checking during document uploads.
3. Ensure `C:\xampp\htdocs\cap_portal\uploads\` is writable.

### Step 3: Import the Database via phpMyAdmin
1. Open your browser and visit `http://localhost/phpmyadmin`.
2. Click the **Import** tab in the top navigation bar.
3. Click **Choose File** and select:
   ```text
   C:\xampp\htdocs\cap_portal\database\cap_database.sql
   ```
4. Click **Import** (or **Go**).
   - This automatically creates the `cap_mgu` database, all **16 normalized tables** with foreign keys, unique constraints, indexes, default `admission_settings`, **4 affiliated colleges**, **8 UG courses**, **50% CAP seat matrices**, and initial public notifications.

### Step 4: Verify Database Credentials
1. Open `config/config.php` and verify the database constants match your XAMPP MySQL setup (defaults work out of the box on standard XAMPP):
   ```php
   define('DB_HOST', getenv('CAP_DB_HOST') ?: '127.0.0.1');
   define('DB_PORT', getenv('CAP_DB_PORT') ?: '3306');
   define('DB_NAME', getenv('CAP_DB_NAME') ?: 'cap_mgu');
   define('DB_USER', getenv('CAP_DB_USER') ?: 'root');
   define('DB_PASS', getenv('CAP_DB_PASS') !== false ? getenv('CAP_DB_PASS') : '');
   ```

### Step 5: Run the Portal Locally
Open your browser and visit:
```text
http://localhost/cap_portal/
```

---

## Project Structure

```text
cap_portal/
├── admin/
│   ├── dashboard.php
│   ├── settings.php
│   ├── notifications.php
│   ├── colleges/        (index.php, form.php)
│   ├── courses/         (index.php, form.php)
│   ├── seat_matrix/     (index.php)
│   ├── students/        (index.php)
│   ├── applications/    (index.php, view.php)
│   ├── allotments/      (index.php)
│   └── reports/         (index.php)
├── college/
│   ├── dashboard.php
│   ├── profile.php
│   ├── courses.php
│   ├── students.php
│   ├── admissions.php
│   └── notifications.php
├── student/
│   ├── dashboard.php
│   ├── profile.php
│   ├── academic_details.php
│   ├── preferences.php
│   ├── ajax_courses.php
│   ├── documents.php
│   ├── payment.php
│   ├── application.php
│   ├── allotment.php
│   └── notifications.php
├── auth/
│   ├── student_register.php
│   ├── student_login.php
│   ├── college_login.php
│   ├── admin_login.php
│   └── logout.php
├── config/
│   ├── config.php
│   └── database.php
├── includes/
│   ├── index_calculator.php
│   ├── functions.php
│   ├── auth_check.php
│   ├── allotment_engine.php
│   ├── header.php
│   ├── sidebar.php
│   └── footer.php
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── uploads/
│   └── .htaccess
├── database/
│   └── cap_database.sql
├── .htaccess
├── index.php
└── README.md
```

---

## Security Highlights
- **Password Hashing**: `password_hash()` (bcrypt) & `password_verify()` everywhere — zero plaintext passwords.
- **SQL Injection Prevention**: 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`.
- **XSS Prevention**: Consistent `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`) across all templates.
- **CSRF Protection**: Cryptographic session tokens verified with `hash_equals()` on all POST actions and AJAX calls.
- **Session Security**: `HttpOnly`, `SameSite=Lax`, inactivity timeout, and `session_regenerate_id(true)` on login.
- **Upload Security**: Extension whitelist, 2 MB cap, `finfo` real MIME verification, randomized filenames, and script execution disabled via `uploads/.htaccess`.
- **Directory Protection**: Root `.htaccess` blocks direct HTTP access to `config/`, `database/`, and `includes/`.

---

## Recommended End-to-End Test Checklist (on XAMPP)
1. **Student Flow**: Register a student → verify unique `MGU26CAP00001` number → enter Plus Two marks (verify Languages 1 & 2 do not affect index mark) → add & reorder preferences → upload certificates → complete simulated fee payment → submit final application → print receipt.
2. **Admin Flow**: Log in as `admin` / `Admin@123` → review application → verify grace marks & documents → update seat matrix (verify 50% CAP split) → generate merit list → execute Round 1 → publish Round 1.
3. **College Flow**: Log in as `MGUCLG101` / `College@123` → verify only allotted students for `MGUCLG101` are visible → inspect documents → confirm admission (verify seat count & admission number).
4. **Upgrade Flow (Round 2)**: Register a second student with a higher index mark and overlapping preferences, or leave Round 1 unconfirmed for a candidate with a higher unfilled preference → execute Round 2 → confirm upgrade releases the lower seat and preserves `allotment_history`.
5. **RBAC Check**: Confirm a logged-in student cannot visit `admin/dashboard.php` or `college/dashboard.php` and receives a redirect + authorization error.
