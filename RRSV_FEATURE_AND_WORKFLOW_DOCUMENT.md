# RRSV (Rasulpur Ramkrishna Sarada Vidyapith)
# Complete Feature, Module Description, and Workflow Documentation

---

## 1. System Overview

RRSV is a web-based School Management System built with PHP 7.4, MySQL/MariaDB, HTML, CSS, Bootstrap, jQuery, DataTables, FullCalendar, and TCPDF. The system manages the full academic, administrative, financial, canteen/food, examination, uniform, vendor, inventory, and communication lifecycle of the school from a single centralized database (`rrsv_bangla`).

### 1.1 User Roles and Access Portals

1. **Public Visitor**
   - Accesses the public school landing page (`index.php`).
   - Views banners, notices, class routines, holiday lists, admission charges, syllabus, classes, gallery, about information, and contact details (controlled by landing-page visibility permissions).
   - Can apply for admission via the admission inquiry/code-verification modal.

2. **Admin (Super Admin / Office Staff)**
   - Logs in via `login.php` (verified by `loging_post.php` against `rrsv_admin`).
   - Lands on `home.php` with full navigation in `include/left_nav.php`.
   - Manages all masters, admissions, students, teachers, fees, money reports, food master, uniforms, vendors, attendance, marksheets, ID cards, TC, income/expense, stock, calendar plans, reports, permissions, and data backups.

3. **Teacher**
   - Logs in via `admin_panel/login.php` (verified by `admin_panel/auth.php` using `tech_phone_no` and `password` against `rrsv_teacher`).
   - Lands on `admin_panel/teacher/index.php`.
   - Manages Head Types, Online Exams/Quizzes, Class Work / Homework Exams, Student Behaviour comments/remarks, Notifications, and personal Food Wallet & Orders.

4. **Student**
   - Logs in via `admin_panel/login.php` (verified by `admin_panel/auth.php` using current session, `scl_reg_no`, and `password` against `rrsv_student_registration`).
   - Lands on `admin_panel/student/index.php`.
   - Accesses Online Exams, Home Work / Class Work, Food Wallet & Orders, Student Behaviour remarks, and Marksheets.

5. **ICard Operator**
   - Logs in via `admin_panel/login.php` (verified by `admin_panel/auth.php` against `rrsv_admin` with `admin_type = '3'`).
   - Lands on `admin_panel/icard/index.php`.
   - Generates and prints single, bulk, and A3 sheets of Student ID Cards and Teacher ID Cards.

---

## 2. Authentication, Session, and Security

**Key Files:** `login.php`, `loging_post.php`, `logout.php`, `add_chanepassword.php`, `change_password_post.php`, `admin_panel/login.php`, `admin_panel/auth.php`, `admin_panel/logout.php`, `include/header.php`, `include/config.php`, `include/dbcon.php`
**Tables:** `rrsv_admin`, `rrsv_student_registration`, `rrsv_teacher`

### Features
- Separate login entry points for Admin (`login.php`) and Unified Portal (`admin_panel/login.php` for Student, Teacher, Admin, and ICard Operator).
- Role-based session storage (`mid`, `_token` for Admin panel; `user_id`, `username`, `role`, `user_data`, `scl_reg_no` for `admin_panel`).
- Automatic redirect if already logged in (`!empty($_SESSION['mid'])`).
- Password change facility for Admin (`add_chanepassword.php`) and logout handlers for both portals.
- Dynamic `BASE_URL` auto-detection in `include/config.php` so all links and assets work under both root (`/`) and subdirectory (`/rrsvbangla/`).
- Timezone standardized to `Asia/Kolkata` (`+05:30`) in PHP and MySQL sessions.
- Safe session initialization guard (`PHP_SESSION_NONE`) in `include/header.php`.

### Workflow
1. User opens the respective login page (`login.php` or `admin_panel/login.php`).
2. User enters credentials and submits the form.
3. Backend validates credentials against the corresponding table (`rrsv_admin`, `rrsv_student_registration`, or `rrsv_teacher`).
4. On success, session variables are created and the user is redirected to the role-specific dashboard.
5. On every protected page, session keys are verified; unauthorized requests redirect back to the login screen.
6. Clicking Log Out clears the session and returns the user to the login page.

---

## 3. Public Landing Page Module

**Key Files:** `index.php`, `front_end/header.php`, `front_end/footer.php`, `check_admission_code.php`, `verify_registration_ajax.php`
**Tables:** `rrsv_gallery`, `rrsv_notice`, `rrsv_routine`, `rrsv_holiday`, `rrsv_syllabus`, `rrsv_class`, `rrsv_subject`, `rrsv_section`, `rrsv_permission`

### Features
- Dynamic hero banner slider loaded from active `Banner` entries in `rrsv_gallery`.
- Scrolling Latest Notices marquee loaded from active records in `rrsv_notice`.
- About Us section, school features, teacher showcase, class showcase, gallery, bank details, and contact details.
- Tabbed Information Section with live filters:
  - Notice tab
  - Class Routine tab (filter by class, section, subject, session)
  - Holiday List tab
  - Admission Charges tab
  - Syllabus tab (filter by class, unit, subject, session)
- Visibility of each landing-page section is controlled dynamically by `rrsv_permission` (`can_display_landing`).
- Opening hours summary calculated dynamically from `rrsv_routine`.
- Online admission button opening verification/application modals.
- Direct login buttons in the top header for Admin Login, Student Login, and Teacher Login.

### Workflow
1. Admin configures notices, gallery images, routines, holidays, syllabus, and landing permissions from Front Master.
2. Public visitor opens the website home page (`index.php`).
3. Page fetches only active records and checks `rrsv_permission` before displaying each tab/section.
4. Visitor filters routines or syllabus as needed, reads notices/holidays, or clicks Login to access a portal.

---

## 4. Front Master Module (Admin Panel)

**Key Folders:** `admin/admission/`, `admin/syllabus/`, `admin/routine/`, `admin/vendor/`, `admin/gallery/`, `admin/notice/`, `admin/permission/`
**Tables:** `rrsv_admission`, `rrsv_syllabus`, `rrsv_syllabus_details`, `rrsv_routine`, `rrsv_vendor`, `rrsv_gallery`, `rrsv_notice`, `rrsv_permission`

### Sub-modules and Features
1. **Admission (`admin/admission/`)**
   - Manage admission inquiries/forms, admission charges, re-admission charges, and admission fee PDF receipts (`admission_fee_pdf.php`).
   - Add, edit, and view student admission records (`add_admission.php`, `manage_admission.php`, `viewreg.php`).
2. **Syllabus (`admin/syllabus/`)**
   - Upload, edit, filter, view, and download class-wise, subject-wise, and unit-wise syllabus files.
3. **Routine (`admin/routine/`)**
   - Create and manage weekly class timetables (Monday to Friday/Sunday, day, time slot, class, section, subject, teacher, session).
   - Fetch routine dynamically, copy/update for current year, view and download printable PDF (`routine_pdf.php`).
4. **Vendor (`admin/vendor/manage_vendor.php`)**
   - Create, edit, and maintain vendor/supplier directory records used in vendor billing.
5. **Gallery (`admin/gallery/`)**
   - Upload and activate/deactivate images categorized by `Banner`, `Gallery`, `Teacher`, `Class`, `Contact`, `About`, and `Bank`.
6. **Notice (`admin/notice/`)**
   - Publish, edit, activate, or deactivate school notices with title, date, and description.
7. **Permission (`admin/permission/`)**
   - Manage module/table permissions (`can_view`, `can_insert`, `can_update`, `can_delete`, `can_display_landing`, `status`) controlling what displays on the landing page and across roles.

### Workflow
1. Admin selects the required sub-module under Front Master in the left sidebar.
2. Admin creates or updates records (e.g., notice, gallery image, routine, syllabus, vendor, or permission flag).
3. Changes are saved to MySQL and immediately reflected on the public website and linked internal modules.

---

## 5. Master Setup Module (Admin Panel)

**Key Files:** `manage_class.php`, `manage_section.php`, `manage_fee.php`, `manage_book.php`, `manage_subject.php`, `manage_copy.php`, `manage_car.php`, `manage_event.php`, `manage_holiday.php`, `manage_time.php`, `manage_expencehead.php`, `manage_incomehead.php`, `manage_stock.php`, `manage_publishers.php` (plus corresponding `add_*.php`, `*_post.php`, and `ajax*.php` files)
**Tables:** `rrsv_class`, `rrsv_section`, `rrsv_fee`, `rrsv_book`, `rrsv_subject`, `rrsv_copy`, `rrsv_car`, `rrsv_event`, `rrsv_holiday`, `rrsv_time`, `rrsv_expence_head`, `rrsv_income_head`, `stock_master`, `rrsv_publishers`

### Features
- **Add Class:** Define classes (e.g., Nursery, Kinder Garden, Standard 1–5).
- **Add Section:** Define sections (e.g., A, B).
- **Add Student Fees Rate (`rrsv_fee`):** Configure session-wise and class-wise rates for monthly tuition fee, admission fee, re-admission fee, admission form charge, uniform, diary, I-card, bag, sweater, shoes, book charge, and car fees.
- **Add Book Rate & Publishers:** Maintain book catalog, prices, and publishers.
- **Add Subject:** Define class-wise subjects used in routines, syllabus, exams, and marksheets.
- **Add Copy Rate:** Maintain exercise copy rates.
- **Add Car Rate:** Maintain transport/vehicle rates.
- **Add School Events & Holidays:** Maintain annual event list and holiday calendar.
- **Add Time:** Define class/period timings.
- **Add Expense Head & Income Head:** Define accounting categories for income and expense tracking.
- **Add Stock:** Maintain general inventory item master records.

### Workflow
1. Before a new academic session starts, Admin sets up classes, sections, subjects, timings, and publishers.
2. Admin enters session-wise fee structures in `manage_fee.php`, plus book, copy, and car rates.
3. All admission, billing, marksheet, routine, and report modules pull default rates and dropdown options from these master tables.

---

## 6. Student Management Module (Admin Panel)

**Key Files:** `manage_registration.php`, `add_registration.php`, `add_registration_post.php`, `viewreg.php`, `manage_student_behaviour.php`, `add_student_behaviour.php`, `student_behaviour_post.php`, `update_dise.php`
**Tables:** `rrsv_student_registration`, `rrsv_student_behaviour`, `rrsv_behaviour_comments`

### Features
- Full student registration profile: registration number (`scl_reg_no`), roll number, session, class, section, admission type (`New Admission` or `Readmission`), admission date (`scl_date`), personal/parent details, address, phone numbers, Aadhaar, bank details, U-DISE code, transport flag (`scl_car`), and document/photo uploads (`dob_image`, Aadhaar/voter images, passbook image, student photo).
- Stores student-specific fee snapshot values (admission fee, re-admission fee, monthly fee, yearly tuition, car fee, uniform, shoes, winter wear, bag, I-card, diary, books, copy, admission form charge).
- Edit, view, search, and manage student records across sessions.
- Student Behaviour tracking: record behaviour entries and follow-up comments visible to teachers and students.
- Student status management (`Active` / `Inactive`).

### Workflow
1. Admin opens Student Registration (`manage_registration.php`).
2. Selects New Admission or Readmission and fills student, parent, class, session, and fee/item details.
3. Uploads required photos and identity documents.
4. System saves the record to `rrsv_student_registration` (generating/storing `scl_reg_no` and session-specific `id`).
5. Student automatically becomes available for billing, attendance, marksheets, ID cards, food ordering, and portal login.

---

## 7. Teacher Management Module (Admin Panel)

**Key Files:** `manage_teacher.php`, `add_teachers.php`, `add_teachers_post.php`, `view_teacher.php`, `teacher_p_c_class.php`
**Tables:** `rrsv_teacher`, `rrsv_p_c_teacher_class`

### Features
- Add, view, edit, and manage teacher profiles (name, phone number, password, parents' names, DOB, DOJ, address, email, designation, qualification, monthly salary, CL/medical leave counts, Aadhaar, PAN, bank account/IFSC, photo, status).
- Assign teachers to classes/subjects (`teacher_p_c_class.php`).
- Teacher phone number (`tech_phone_no`) and password act as login credentials for the Teacher Portal (`admin_panel/login.php`).
- Active teachers automatically appear in Teacher Attendance, Teacher Salary, Teacher ID Card, and Teacher Food Order modules.

### Workflow
1. Admin adds a new teacher with personal, qualification, salary, bank, and login phone details.
2. Admin assigns classes/subjects as needed.
3. Teacher can now log in to `admin_panel/login.php`, receive salary, have attendance tracked, print ID cards, and order food.

---

## 8. Payment & Billing Module (Admin Panel)

**Key Files:** `manage_inquery.php`, `add_inquery.php`, `add_inquery_post.php`, `inquery.php`, `manage_bill.php`, `add_bill.php`, `add_bill_post.php`, `add_bill_post_delete.php`, `invoice.php`, `payment.php`, `teacher_salary.php`, `teacher_salary_generate.php`, `teacher_salary_post.php`, `teacher_salary_report.php`, `teacher_salary_statement4.php`, `teacher_salary_status.php`, `teacher_salary_submit.php`, `manage_fee.php`, `manage_otherfee.php`
**Tables:** `rrsv_inquery`, `rrsv_scl_studen_fee`, `rrsv_other_fee`, `rrsv_teacher_salary_statement`, `rrsv_bill_maping_stock`, `rrsv_book_cost`, `rrsv_copy_cost`

### Features
1. **Admission Form Sell (Inquiry):** Record admission form sales and generate inquiry/form fee entries before formal registration.
2. **Student Bill Payment:**
   - Create fee receipts linked to student registration (`pay_id = rrsv_student_registration.id`).
   - Supports admission fee, re-admission fee, monthly tuition fee, car fee, uniform, shoes, winter wear, bag, I-card, diary, admission form fee, book cost, and copy cost.
   - Tracks payment mode (`Cash`, `Online`, `Nil`), purpose, month (`scl_month`), receipt number (`recep_no`), payment received (`payment_recive`), previous due/advance adjustment, and running due/advance balance (`val_ad_du`).
   - Printable invoice/receipt (`invoice.php`).
   - Supports deleting/adjusting bill entries (password-checked where configured).
3. **Teachers Salary:**
   - Generate monthly teacher salary statements based on monthly salary and attendance/leave deductions.
   - Track paid/pending status and print salary statements/reports.

### Workflow
1. **Form Sell:** Guardian buys an admission form; staff records it in Admission Form Sell.
2. **Admission / Monthly Billing:** Staff opens Student Bill Payment, selects student, chooses month/fee components (tuition, car, books, copy, items), enters received amount and payment mode, and saves the receipt.
3. System computes net payable, remaining due or advance, saves the row in `rrsv_scl_studen_fee`, and prints the receipt.
4. All saved receipts feed directly into Status Reports and New Money Reports.
5. **Salary:** At month-end, Admin generates salary sheets from teacher profiles and attendance, records disbursement, and prints salary statements.

---

## 9. Attendance Module (Admin Panel)

**Key Files:** `manage_student_absent_late.php`, `add_student_absent_late.php`, `add_student_search_absent_late.php`, `student_absent_late_post.php`, `student_attendence.php`, `student_attendence_post.php`, `edit_student_attendence.php`, `teacher_attendence.php`, `teacher_attendence_post.php`, `edit_teacher_attendence.php`
**Tables:** `rrsv_student_attendence`, `rrsv_teacher_attendence`

### Features
- Mark and edit daily student attendance, absences, and late arrivals by class/section/date.
- Search student attendance/absent/late history.
- Mark and edit daily teacher attendance (present, absent, leave).
- Attendance data supports academic monitoring and teacher salary calculation.

### Workflow
1. Staff opens Students Attendance or Teachers Attendance and selects the date (and class/section for students).
2. Marks each person as present, absent, or late.
3. Saves records to `rrsv_student_attendence` or `rrsv_teacher_attendence`.
4. Entries can be searched or edited later if corrections are required.

---

## 10. Marksheet & Examination Module (Admin Panel)

**Key Files:** `manage_marksheet.php`, `add_marksheet2.php`, `add_marksheet2_edit2.php`, `add_marksheet_post.php`, `add_marksheet_post2.php`, `add_marksheet_edit_post.php`, `marksheet.php`, `marksheet1.php`, `marksheet2.php`, `print_marksheet.php`, `extra_curricular_activities.php`, `admin/test_marksheet/*`
**Tables:** `rrsv_marksheet`, `rrsv_marksheet_unit`, `marksheet`, `marksheet_details`, `rrsv_test_marksheet`

### Features
- **Students Marksheet:** Create, edit, manage, and print full term/unit-wise academic marksheets including subject marks and extra-curricular activities.
- **Test Marksheet (`admin/test_marksheet/`):** Separate module for creating, editing, managing, and printing periodic/semester test marksheets.
- Printed marksheets are accessible both to Admin and to Students inside the Student Portal.

### Workflow
1. Admin selects Students Marksheet or Test Marksheet and filters by session, class, section, and student.
2. Enters subject-wise marks, unit totals, and extra-curricular grades.
3. Saves marksheet data to `rrsv_marksheet` / `rrsv_marksheet_unit` / `rrsv_test_marksheet`.
4. Admin prints the final formatted marksheet, and students can view/print it from their portal.

---

## 11. Print, ID Card, and Transfer Certificate Module

**Key Files:** `manage_icard.php`, `id_card1.php`, `manage_teacher_icard.php`, `teacher_id_card1.php`, `manage_tc.php`, `g_tc.php`, `g_tc_post.php`, `tc.php`, `admin_panel/icard/*`
**Tables:** `rrsv_student_registration`, `rrsv_teacher`, `rrsv_tc`

### Features
- **Student ID Card:** Generate and print individual student ID cards (`manage_icard.php`, `id_card1.php`).
- **Teacher ID Card:** Generate and print individual teacher ID cards (`manage_teacher_icard.php`, `teacher_id_card1.php`).
- **Dedicated ICard Operator Panel (`admin_panel/icard/`):** Supports single card print, bulk print (`print_icard_bulk.php`, `print_icard_bulk4.php`), A3 sheet layout (`print_icard_a3.php`), and bulk teacher ID card printing (`print_tech_icard_bulk.php`).
- **Transfer Certificate (TC):** Generate, store, manage, and print official Transfer Certificates (`manage_tc.php`, `g_tc.php`, `tc.php`). Tracks `id_status` and duplicate print status (`print_issue`).

### Workflow
1. **ID Card:** Admin or ICard Operator selects students or teachers, chooses single, bulk, or A3 print layout, verifies photo/details, and prints cards.
2. **Transfer Certificate:** Admin opens Transfer Certificate, selects the departing student, enters TC details/issue date, saves to `rrsv_tc`, and prints the certificate.

---

## 12. Uniform Management Module

**Key Folder:** `admin/uniform/` (`add_items.php`, `save_items.php`, `edit_items.php`, `edit_save_items.php`, `delete_item.php`, `student_vendor_list.php`, `search_student.php`, `print_slip.php`)
**Tables:** `rrsv_uniform_orders`, `rrsv_order_items`

### Features
- Add, edit, and delete uniform items and pricing.
- Search students and assign/record uniform orders and vendor distribution (`student_vendor_list.php`).
- Generate and print uniform order/issue slips (`print_slip.php`).

### Workflow
1. Admin creates uniform items and prices in Add Uniform.
2. Opens Uniform Manage, searches a student, selects required uniform items/sizes, and records the order.
3. Prints the uniform slip for student/vendor fulfillment.

---

## 13. Vendor Entry & Bill Management Module

**Key Folder:** `admin/vendor/` (`add_vendor.php`, `manage_vendor.php`, `add_vendor_bill.php`, `save_vendor_bill.php`, `manage_vendor_bill.php`, `edit_vendor_bill.php`, `update_vendor_bill.php`, `save_payment.php`, `return_bill.php`, `save_return.php`, `single_bill_report.php`, `multi_bill_report.php`, `final_bill_report.php`, `print_bill.php`)
**Tables:** `rrsv_vendor`, `rrsv_vendor_bills`, `rrsv_vendor_bill_items`, `rrsv_vendor_bill_payments`

### Features
- Maintain vendor directory records.
- Create itemized vendor purchase bills with optional bill image attachment (`expence_image`).
- Edit existing vendor bills.
- Record partial or full payments against vendor bills (`save_payment.php`).
- Record bill returns/adjustments (`return_bill.php`, `save_return.php`).
- Generate single-bill, multi-bill, and final vendor ledger reports and print bills.

### Workflow
1. Admin registers a vendor (if not already present).
2. Creates a vendor bill with item details, amounts, and optional receipt image.
3. Records payments over time against the bill and logs any returns if goods are sent back.
4. Reviews outstanding/paid balances using single, multi, or final bill reports and prints receipts as needed.

---

## 14. Income & Expense Module

**Key Files:** `manage_income.php`, `add_income.php`, `add_income_post.php`, `print_income.php`, `manage_expence.php`, `add_expence.php`, `add_expence_post.php`, `print_exp.php`
**Tables:** `rrsv_income`, `rrsv_income_head`, `rrsv_expence`, `rrsv_expence_head`

### Features
- Record non-fee school income categorized under Income Heads, with printable vouchers (`print_income.php`).
- Record school expenses categorized under Expense Heads, with optional receipt image upload and printable vouchers (`print_exp.php`).
- Search and filter income/expense records by date and head.

### Workflow
1. Admin selects Add Income or Add Expense.
2. Chooses the appropriate head, enters date, description, amount (and uploads receipt image for expenses).
3. Saves the entry and optionally prints the voucher.
4. Data automatically aggregates into Income & Expense Reports and Profit & Loss Reports.

---

## 15. Stock Management Module

**Key Files:** `stock.php`, `add_stock.php`, `add_stock_post.php`, `add_manage_stock.php`, `add_manage_stock_post.php`, `return_stock.php`, `update_stock.php`, `stock_report.php`, `stock_return_report.php`, `stock_duct.php`, `validate_stock.php`, `get_stock_data.php`, `get_stock_details.php`
**Tables:** `stock_master`, `stock`, `rrsv_bill_maping_stock`

### Features
- Maintain stock item quantities (books, copies, uniforms, supplies).
- Issue/deduct stock against bills and manage stock updates.
- Process stock returns (`return_stock.php`).
- Real-time stock availability checks via AJAX.
- View stock inventory reports and stock return reports.

### Workflow
1. Admin adds/updates inventory quantities in Stock Manage (`stock.php`).
2. When items are sold/issued via billing, stock levels are mapped and deducted.
3. Returned items are entered in Stock Return (`return_stock.php`) to restore quantity.
4. Admin monitors stock levels and return history via stock reports.

---

## 16. Calendar Plan & Events Module

**Key Folder:** `admin/plan_calender/` (`manage_event.php`, `add_event.php`, `add_event_post.php`, `event.php`, `fetch_events.php`, `manage_calender.php`)
**Tables:** `rrsv_calender_plan`, `rrsv_event`

### Features
- Plan and schedule academic/school events on an interactive calendar view.
- Add, update, and manage calendar events fetched dynamically via AJAX (`fetch_events.php`).

### Workflow
1. Admin opens Calendar Plan from the sidebar.
2. Adds or edits school events with dates and details.
3. Events populate dynamically on the calendar for planning and reference.

---

## 17. Reports & Money Reports Module

**Key Files:** `manage_status.php`, `status_report.php`, `manage_expenditure.php`, `expenditure_report.php`, `manage_report.php`, `report.php`, `admin/reports/*`, `admin/money_reports/index.php`, `admin/money_reports/get_statement.php`, `admin/money_reports/export_pdf.php`, `admin/money_reports/save_daily_snapshot.php`, `admin/money_reports/student_money_bill.php`
**Tables:** `rrsv_scl_studen_fee`, `rrsv_student_registration`, `rrsv_fee`, `rrsv_daily_money_report_snapshot`, `rrsv_income`, `rrsv_expence`, `rrsv_scl_pl`

### Sub-modules and Features
1. **Status Report (`manage_status.php`):** Legacy student fee status report.
2. **New Money Report (`admin/money_reports/index.php`):**
   - Filter by Session, Class, Admission Status (`New Admission` / `Readmission`), Search Text (name, reg no, roll, phone), Date Range (`fromDate` to `endDate`), Date Filter Mode (`Paid in Range` vs `All Students`), and Due Calculation Month (`upToMonth`).
   - Top summary stat cards showing Total Collection, New Admission Collection, Re-Admission Collection, Range Collection, Current Month Due, Year-End Due, and Advance Amount.
   - Scrollable ledger table with frozen left columns (Sl., Reg. No, Student Name) and column-wise totals in the footer.
   - Displays Admission Fee, Re-Admission Fee, Tuition/Mo, Tuition/Yr, Car flag, Car Rate/Mo, Car Cost/Yr, Uniform, Shoes, Winter, Adm Form (Paid), Bag, I-Card, Diary, Books, Copy, Total Items, Gross Package, Range Paid, Total Paid, Advance, Current Due, and Year-End Due.
   - **Pro-Rata Late Admission Calculation:**
     - If admitted in a previous year for the session (e.g., admitted in 2026 for session 2027), tuition and car fees calculate from January (12 months).
     - If admitted during the session year (e.g., admitted in March 2026 for session 2026), tuition and car fees calculate starting from the admission month (or the admission receipt's starting `scl_month` if later, such as March 30 admission billed from April = 9 months).
     - Rows with fewer than 12 billable months display a small indicator (e.g., `10m · Mar–Dec`, `9m · Apr–Dec`).
   - **Accurate Fee & Payment Lookup:**
     - Joins `rrsv_fee` as fallback when `rrsv_student_registration.monthly_fee` is `0` (never multiplies yearly `totalmonthly_fee_val` by 12).
     - Sums all `rrsv_scl_studen_fee` payments grouped by `pay_id` regardless of empty `scl_session` strings on older/Nov–Dec receipts.
     - Falls back `admissionval` to `MAX(rrsv_scl_studen_fee.admission_val)` if `0` on the registration record.
   - **Student Fee Statement Modal (`get_statement.php`):** Shows complete letterhead with RRSV logo (`libray/images/logo.jpeg`), student details, fee breakdown, payment history table, period filters (All / H1 Jan–Jun / H2 Jul–Dec), Printable Statement view, and pre-filled WhatsApp Due Notice button.
   - **PDF Export (`export_pdf.php`):** Generates landscape A4 PDF via TCPDF with embedded RRSV logo, summary bar, complete table totals, and signature blocks (Prepared By, Accountant/Cashier, Principal/Headmaster).
   - **Print Report:** Generates a formatted landscape print window with RRSV logo, filter metadata, full table totals, and signature blocks.
   - **CSV Export:** Exports table data as a spreadsheet CSV file.
   - **Save Day Report & Saved Daily Snapshots (`save_daily_snapshot.php`):** Saves daily collection snapshots into `rrsv_daily_money_report_snapshot` (auto-creates table if missing, updates on duplicate `report_date + scl_session`), and allows reviewing/opening any saved day report.
   - **WhatsApp Due Notice:** Direct button per student to send a pre-formatted fee summary and due message to the guardian's phone number.
3. **Income & Expense Report (`manage_expenditure.php`):** Period-wise summary of total income and expenses.
4. **Profit & Loss Report (`manage_report.php`):** Net school profit and loss report.

### Workflow
1. Admin opens New Money Report (`admin/money_reports/index.php`).
2. Selects session, class, admission status, date range, and calculation month.
3. Reviews summary cards and the per-student ledger table.
4. Opens individual student Statement Modals to verify receipts, print statements, or send WhatsApp reminders.
5. Exports the report to PDF, Print, or CSV, or clicks Save Day Report to store a daily collection snapshot.

---

## 18. Food Master Module (Admin Panel)

**Key Folder:** `admin/food/`
**Tables:** `rrsv_food_units`, `rrsv_food_items`, `rrsv_food_purchases`, `rrsv_food_stock`, `rrsv_food_stock_ledger`, `rrsv_food_expense`, `rrsv_food`, `rrsv_menu_package`, `rrsv_menu_package_items`, `rrsv_food_daily_menu`, `rrsv_food_orders`, `rrsv_food_order_items`, `rrsv_food_wallet`, `rrsv_food_wallet_ledger`

### Sub-modules and Features
1. **Grocery Items (`grocery_items_list.php`, `food_add_item.php`, `unit_list.php`):** Define raw grocery items, units, and active status.
2. **Grocery Purchase (`purchase-list.php`, `food_purchase_add.php`, `purchase-edit.php`, `purchase-view.php`, `food_expense_add.php`):** Record raw grocery purchases and kitchen expenses; updates stock IN ledger (`rrsv_food_stock_ledger`).
3. **Stock Reports (`stock_report.php`, `stock_report1.php`, `ajax_get_stock.php`, `ajax_get_item_rate.php`):** Monitor current grocery stock, rates, and stock movement ledger.
4. **Menu Items (`food_items_list.php`):** Manage prepared food items.
5. **Menu Package (`menu-package-list.php`, `menu-package-add.php`):** Combine prepared food items into priced meal packages (Breakfast, Lunch, Tiffin, Dinner).
6. **Menu Set (`menu_add.php`):** Assign meal packages to each day of the week (`Sunday`–`Saturday`) and meal type (`Breakfast`, `Lunch`, `Tiffin`, `Dinner`) in `rrsv_food_daily_menu`.
7. **Student Order Detail (`student_list.php`, `student_manage.php`):**
   - Summary table of all students showing balance, total confirmed orders, and total amount.
   - Manage page with 6 tabs: `RECHARGE`, `RECHARGE HISTORY`, `FOOD ORDER`, `Calendar Order`, `ORDER SUMMARY`, `YOUR TRANSACTIONS`.
   - Password-protected ledger deletion for recharge reversals.
8. **Teacher Order Detail (`teacher_list.php`, `teacher_manage.php`):**
   - Same full wallet and order management workflow for teachers.
   - Uses collision-free key format **`TCH-<teacher_id>`** (e.g., `TCH-1`, `TCH-3`) inside the shared `rrsv_food_wallet`, `rrsv_food_orders`, and `rrsv_food_wallet_ledger` tables — no schema change required.
   - Summary table shows Teacher ID, Name, Phone, Balance, Total Orders, Total Amount, and View button.
   - Manage page with all 6 tabs, live wallet balance badge (`get_balance.php`), CSRF-protected recharge, unique `tns_id` generation, fixed meal-column select-all checkboxes, FullCalendar cancel modal with soft-cancel (`status='Cancelled'`), atomic wallet refund, ledger Credit entry, and password-protected recharge deletion.
9. **Order Daily List (`order_meal_type_token.php`, `order_reports.php`, `order_student_wish_token.php`, `order_token.php`, `oroder_report_daily.php`):**
   - Date-range filterable and printable daily meal preparation token list grouped by meal type (`Breakfast`, `Lunch`, `Tiffin`, `Dinner`).
   - Uses `LEFT JOIN` on both `rrsv_student_registration` and `rrsv_teacher`, labeling teacher orders with `[Teacher]`.
10. **Daily Profit Summary (`date-wise-purchase-sales-profit-loss.php`, `ajax_purchase_details.php`, `ajax_sales_details.php`, `ajax_profit_details.php`):**
    - Date-wise comparison of total grocery Purchases (`rrsv_food_stock_ledger`, `direction = 'IN'`) minus total confirmed Food Sales (`rrsv_food_order_items`, `status = 'Confirmed'` — automatically includes both student and teacher orders) with printable summary.

### Workflow
1. Admin sets up grocery items and units, then records grocery purchases (which increase stock).
2. Admin creates menu items, bundles them into priced menu packages, and schedules the weekly menu in Menu Set.
3. Student or Teacher wallet is recharged (either by Admin or via their panel).
4. Orders are placed for future dates (at least 1 day in advance from the user panels); wallet balance is deducted atomically and recorded in the ledger.
5. Each day, kitchen/admin prints the Order Daily List showing all confirmed student and teacher orders grouped by meal type.
6. Admin tracks food business profitability in Daily Profit Summary.

---

## 19. Student Panel Module

**Key Folders:** `admin_panel/student/`, `admin_panel/student/food/`, `admin_panel/exam/students/`, `admin_panel/student_behaviour/`
**Tables:** `rrsv_student_registration`, `rrsv_homework_exam`, `rrsv_homework_exam_questions`, `rrsv_student_answers`, `rrsv_student_homework_summary`, `quiz`, `quiz_assignments`, `questions`, `options`, `answer`, `history`, `rank`, `rrsv_food_*`, `rrsv_student_behaviour`, `rrsv_behaviour_comments`, `rrsv_marksheet`, `rrsv_test_marksheet`

### Features
1. **Dashboard & Profile (`admin_panel/student/index.php`, `profile.php`):** Personal student info and navigation.
2. **Online Exam (`admin_panel/exam/students/account.php`):** View assigned quizzes/exams, attempt questions, submit answers, view scores/results/rankings.
3. **Home Work / Class Work (`admin_panel/student/homework_exam_list.php`, `start_exam.php`, `submit_exam.php`, `view_results.php`, `view_student_answers.php`):** View active homework/classwork assignments, attempt and submit answers online, check teacher remarks and results.
4. **Food (`admin_panel/student/food/student_order_history.php`, `ajax_food_orders.php`, `get_balance.php`):**
   - Displays live wallet balance and 1-day advance ordering rule notice.
   - Tabs: Food Order, Calendar Order (FullCalendar), Recharge History, Order Summary (with cancel/lock controls), Your Transactions (Credit/Debit ledger).
5. **Student Behaviour (`admin_panel/student_behaviour/`):** View teacher behaviour entries and exchange comments/messages.
6. **Marksheet (`admin_panel/student/student_detals.php`, `marksheet.php`, `semester_report.php`, `semester_test_report.php`, `print_marksheet.php`):** View and print personal term and test marksheets.

### Workflow
1. Student logs in via `admin_panel/login.php` using `scl_reg_no` and password (current session).
2. Student accesses Exams, Home Work, Food, Behaviour, or Marksheet from the left sidebar (`admin_panel/left_navbar.php`).
3. For Home Work / Exams: opens assignment, submits answers, and views evaluated results and teacher remarks.
4. For Food: checks wallet balance, selects start/end dates (tomorrow or later) and meal checkboxes, places order, views orders on calendar, and cancels future meals if needed (refunded to wallet).
5. For Marksheet: opens marksheet page to view/print academic results.

---

## 20. Teacher Panel Module

**Key Folders:** `admin_panel/teacher/`, `admin_panel/teacher/food/`, `admin_panel/teacher/comment/`, `admin_panel/head/`, `admin_panel/exam/teach/`, `admin_panel/student_behaviour/`
**Tables:** `rrsv_teacher`, `rrsv_homework_exam`, `rrsv_homework_exam_questions`, `rrsv_teacher_answers`, `rrsv_student_answers`, `quiz`, `quiz_assignments`, `questions`, `options`, `answer`, `rrsv_food_*`, `rrsv_student_behaviour`, `rrsv_behaviour_comments`, `rrsv_notifications`

### Features
1. **Dashboard & Profile (`admin_panel/teacher/index.php`, `dashboard.php`, `profile.php`):** Teacher overview and personal profile.
2. **Head Type (`admin_panel/head/`):** Manage academic/homework head types and question categories.
3. **Online Exam Management (`admin_panel/exam/teach/dash.php`):** Create quizzes, add/edit questions, assign quizzes to students, monitor exam status, view results and rankings, handle feedback/chats.
4. **Class Work / Homework Exam (`admin_panel/teacher/homework_exam.php`):**
   - Create, edit, toggle active/inactive status, delete, and print homework/classwork assignments.
   - Add, edit, copy, and delete homework questions (supports file/image uploads under `uploads/homework`).
   - Review student submissions (`view_student_answers.php`), results (`home_work_results.php`, `view_results.php`), and save teacher remarks (`save_remarks.php`, `load_remarks.php`).
5. **Food (`admin_panel/teacher/food/teacher_order_history.php`, `ajax_food_orders.php`, `get_balance.php`):**
   - Mirrors the Student Food panel with all 6 tabs:
     1. `RECHARGE` (CSRF-protected wallet recharge with unique transaction ID)
     2. `RECHARGE HISTORY`
     3. `FOOD ORDER` (Sunday–Saturday weekly menu, enforces 1-day advance ordering, atomic deduction + order + ledger creation)
     4. `Calendar Order` (FullCalendar view with modal details and cancel option for upcoming dates)
     5. `ORDER SUMMARY` (grouped by order ID with Confirmed/Cancelled badges and Cancel/Locked buttons)
     6. `YOUR TRANSACTIONS` (Credit/Debit ledger with running balance summary)
   - Uses `TCH-<teacher_id>` key for complete separation from students.
6. **Student Behaviour (`admin_panel/student_behaviour/`, `admin_panel/teacher/comment/`):** Search students, record behaviour notes, respond to comments, and view notifications/mailbox.

### Workflow
1. Teacher logs in via `admin_panel/login.php` using `tech_phone_no` and password.
2. Teacher creates Head Types and prepares Online Quizzes or Class Work / Homework assignments with questions.
3. Assigns/activates assignments for students; reviews student submissions, marks, and adds remarks.
4. Monitors student behaviour notes and replies to parent/student messages via notifications.
5. Uses the **Food** menu to recharge personal wallet, order upcoming meals (at least 1 day ahead), track orders on the calendar, cancel future meals with automatic refund, and check transaction history.

---

## 21. Messaging / Chat Module

**Key Folder:** `chat/` (`chat_login.php`, `chat_logout.php`, `chats.php`, `chats_message.php`, `single_chats_message.php`, `change_password.php`, `dbConnection.php`)
**Tables:** Chat messages table (defined in `chat/chat_messages.sql`)

### Features
- Standalone chat login/logout and password change.
- Group/general chat list and one-to-one messaging (`single_chats_message.php`).
- Uses its own AdminLTE-based responsive UI.

### Workflow
1. User logs in via `chat/chat_login.php`.
2. Selects a conversation or opens single chat messaging.
3. Sends and reads messages; logs out via `chat/chat_logout.php`.

---

## 22. Data Backup & System Utilities

**Key Files:** `export.php`, `include/config.php`, `include/dbcon.php`, `admin/dbcon.php`, `admin_panel/dbcon.php`, `chat/dbConnection.php`

### Features
- **Data Backup (`export.php`):** Generates and downloads a backup export of the school database from the Admin sidebar.
- **Centralized DB Configuration:** All four `dbcon.php` / `dbConnection.php` files point to database `rrsv_bangla` on `localhost` with `root` credentials.
- **Dynamic Path Config (`include/config.php`):** Automatically computes `BASE_URL` for both local XAMPP aliases (`/rrsvbangla/`) and live root domains (`/`).

---

## 23. End-to-End Core Workflows (Summary)

### Workflow A: Student Admission to Money Report
1. Admin sets up Class, Section, and Session Fee Rates in Master Setup (`rrsv_fee`).
2. Admission form is sold (optional) in Admission Form Sell (`rrsv_inquery`).
3. Student is registered in Student Registration (`rrsv_student_registration`) with session, class, admission date, type (`New Admission` / `Readmission`), and document uploads.
4. Fee payments (admission/re-admission, tuition, car, books, copy, uniform, items) are collected in Student Bill Payment (`rrsv_scl_studen_fee`) and receipts are printed.
5. Admin opens New Money Report (`admin/money_reports/index.php`), which pulls registration data, falls back to `rrsv_fee` if needed, sums all payments by `pay_id`, computes pro-rata months based on admission date vs session year, and displays due/advance totals.
6. Admin can open Student Fee Statement modal (with RRSV logo), send WhatsApp due notice, save a daily snapshot, print the ledger, or export PDF/CSV.

### Workflow B: Late Admission Pro-Rata Tuition & Car Calculation
1. If a student's admission year is earlier than their session year (e.g., admitted in 2026 for session 2027), billing starts from January (Month 1 = 12 billable months).
2. If a student is admitted within the same session year (e.g., admitted in 2026 for session 2026), billing starts from the admission month (or the admission receipt's starting `scl_month` if later, e.g., admitted 30 March with April receipt = April, 9 months).
3. Total billable months = `12 - start_month + 1`.
4. Elapsed months up to selected `upToMonth` = `upToMonth - start_month + 1` (or `0` if `upToMonth < start_month`).
5. Yearly Tuition, Yearly Car Cost, Expected Due, and Year-End Due all use these exact month counts across Screen, Statement Modal, and PDF Export.

### Workflow C: Food Canteen (Student & Teacher)
1. Admin configures Grocery Items, Units, Grocery Purchases (stock IN), Menu Items, Menu Packages, and Weekly Menu Set (`Sunday`–`Saturday`).
2. Admin (or user via portal) recharges wallet in `rrsv_food_wallet`, logging a `Credit` entry in `rrsv_food_wallet_ledger`.
3. Student (`scl_reg_no`) or Teacher (`TCH-<teacher_id>`) selects future dates (at least 1 day ahead) and meals to place an order.
4. System validates no duplicate meal for that date, locks wallet balance, verifies sufficient balance, creates order + items, deducts wallet, and records a `Debit` ledger entry inside a database transaction.
5. Cancellation of upcoming orders marks the item `Cancelled`, atomically refunds wallet balance, and records a `Credit` ledger entry.
6. Kitchen/Admin filters and prints the Order Daily List (`order_meal_type_token.php`), showing both student and `[Teacher]` orders.
7. Admin reviews Daily Profit Summary (`date-wise-purchase-sales-profit-loss.php`) comparing total grocery purchases vs total confirmed student + teacher sales.

### Workflow D: Classwork / Online Exam to Marksheet
1. Teacher sets up Head Types and creates Online Quizzes or Class Work / Homework Exams with questions.
2. Student logs in, attempts assigned exams/homework, and submits answers online.
3. Teacher evaluates submissions, records remarks, and checks student rankings/results.
4. Admin enters term/unit marks and extra-curricular activities in Students Marksheet or Test Marksheet.
5. Admin and Students can view and print formatted marksheets.

### Workflow E: Vendor Billing to Income/Expense & P&L
1. Admin registers vendors and enters itemized vendor bills (`rrsv_vendor_bills`).
2. Records payments and any returns against vendor bills; prints single/multi/final bill reports.
3. Records general school income and expenses under configured heads.
4. Admin reviews Income & Expense Reports and Profit & Loss Reports for financial oversight.

### Workflow F: ID Card & Transfer Certificate Issuance
1. Student/Teacher profiles are completed with photos and status.
2. Admin or ICard Operator selects individuals or batches and prints single, bulk, or A3 ID cards.
3. When a student leaves, Admin generates a Transfer Certificate (`rrsv_tc`) and prints it.

---

## 24. Database Tables Quick Reference by Module

- **Authentication:** `rrsv_admin`, `rrsv_student_registration`, `rrsv_teacher`
- **Public Front-End & Front Master:** `rrsv_gallery`, `rrsv_notice`, `rrsv_routine`, `rrsv_holiday`, `rrsv_syllabus`, `rrsv_syllabus_details`, `rrsv_admission`, `rrsv_permission`
- **Master Setup:** `rrsv_class`, `rrsv_section`, `rrsv_subject`, `rrsv_fee`, `rrsv_book`, `rrsv_copy`, `rrsv_car`, `rrsv_event`, `rrsv_time`, `rrsv_expence_head`, `rrsv_income_head`, `rrsv_publishers`, `stock_master`
- **Students & Attendance:** `rrsv_student_registration`, `rrsv_student_attendence`, `rrsv_student_behaviour`, `rrsv_behaviour_comments`, `rrsv_tc`
- **Teachers & Salary:** `rrsv_teacher`, `rrsv_p_c_teacher_class`, `rrsv_teacher_attendence`, `rrsv_teacher_salary_statement`
- **Fees & Money Reports:** `rrsv_inquery`, `rrsv_scl_studen_fee`, `rrsv_other_fee`, `rrsv_book_cost`, `rrsv_copy_cost`, `rrsv_bill_maping_stock`, `rrsv_daily_money_report_snapshot`, `rrsv_scl_pl`
- **Marksheets & Homework/Exams:** `rrsv_marksheet`, `rrsv_marksheet_unit`, `rrsv_test_marksheet`, `rrsv_homework_exam`, `rrsv_homework_exam_questions`, `rrsv_question_type`, `rrsv_student_answers`, `rrsv_teacher_answers`, `rrsv_student_homework_summary`, `quiz`, `quiz_assignments`, `questions`, `options`, `answer`, `history`, `rank`, `feedback`
- **Food Master (Student + Teacher):** `rrsv_food_units`, `rrsv_food_items`, `rrsv_food_purchases`, `rrsv_food_stock`, `rrsv_food_stock_ledger`, `rrsv_food_expense`, `rrsv_food`, `rrsv_menu_package`, `rrsv_menu_package_items`, `rrsv_food_daily_menu`, `rrsv_food_orders`, `rrsv_food_order_items`, `rrsv_food_wallet`, `rrsv_food_wallet_ledger`
- **Uniform, Vendor, Stock, Accounts, Calendar:** `rrsv_uniform_orders`, `rrsv_order_items`, `rrsv_vendor`, `rrsv_vendor_bills`, `rrsv_vendor_bill_items`, `rrsv_vendor_bill_payments`, `stock`, `rrsv_income`, `rrsv_expence`, `rrsv_calender_plan`, `rrsv_notifications`

---

*Document generated strictly in text format describing all active modules, features, roles, workflows, and database mappings of the RRSV application (`d:\xampp74\htdocs\rrsvbangla`).*
