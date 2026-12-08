# SMART ATTEND — Complete local integration package

This ZIP combines the uploaded PHP/MySQL Smart Attend presentation project with a
local Flask face-verification service, random-action challenge source, QR scanner
JavaScript, registration bridge, and the attendance integration page.

## Folder map
- `index.php`, `register.php`, `login.php` — PHP web app
- `attendance/scan.php` — QR + camera checkpoint
- `assets/js/qr-scanner.js` — browser QR/camera integration
- `face_service/app.py` — Flask API
- `face_service/face_engine.py` — face descriptor helpers
- `face_service/liveness.py` — random action challenge source
- `face_service/register_face.py` — copy registration photo into face store
- `attendance/api/verify_face.php` — PHP-to-Flask server bridge
- `database.sql` — MySQL schema

## Run with XAMPP
1. Extract `SmartAttend` into `C:\xampp\htdocs\SmartAttend`.
2. Import `database.sql` into MySQL and check `config/database.php`.
3. Start Apache + MySQL.
4. In a terminal:
   `cd C:\xampp\htdocs\SmartAttend\face_service`
   `python -m venv .venv`
   `.venv\Scripts\activate`
   `pip install -r requirements.txt`
   `python app.py`
5. Open `http://localhost/SmartAttend/attendance/scan.php`.
6. Register a student first. The PHP registration photo remains in `uploads/faces`.
   If using the Flask service's separate face store, copy it with:
   `python face_service/register_face.py STU1001 uploads/faces/STU1001.jpg`

## Important
The original uploaded ZIP did NOT contain the live Flask engine or QR scanner source.
Those components are therefore supplied here as a clean integration implementation,
not represented as the original missing source. The face comparison included is a
lightweight academic prototype, not production-grade biometric verification.
