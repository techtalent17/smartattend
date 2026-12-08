SMART ATTEND - PRESENTATION READY PHP / MYSQL PROJECT
======================================================

INSTALLATION (XAMPP)
1. Extract the SmartAttend_Presentation_Ready folder into C:\\xampp\\htdocs\\
2. Rename the extracted folder to SmartAttend (optional, but recommended).
3. Start Apache and MySQL from XAMPP.
4. Open http://localhost/phpmyadmin and import database.sql.
5. Check config/database.php and update the database name or credentials if needed.
6. Open http://localhost/SmartAttend/

DEFAULT ADMIN
Email: admin@smartattend.local
Password: Admin@12345

PRESENTATION UI UPDATES
- Redesigned administrator sign-in page.
- Redesigned Smart Launch attendance checkpoint page.
- Responsive layouts for desktop, tablet and mobile.
- Fixed shared navigation and stylesheet paths for nested pages.
- Existing registration, login, database and role-based panel logic retained.

IMPORTANT INTEGRATION NOTE
Smart Launch is the attendance user interface and integration entry point.
This package does not contain the live QR scanner or Flask face/liveness API.
Connect your existing scanner and Flask verification service to enable live
attendance. Do not record attendance until the server has verified the result.

SECURITY
Change the default administrator password before any deployment beyond a local
academic demonstration. Keep face photos private and collect them only with
the student's informed consent.
