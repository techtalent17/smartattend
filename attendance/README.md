# QR + Flask integration

`scan.php` is the browser checkpoint. `assets/js/qr-scanner.js` scans a QR payload
containing either plain `student_id` or JSON such as `{"student_id":"STU1001"}`.

Flow:
1. Browser reads QR.
2. Browser requests `/api/challenge/start` from Flask.
3. Browser captures a frame and sends it to `/api/verify`.
4. Only a successful server response should be used to insert an attendance row.

For a production deployment, proxy the Flask API through the same origin or configure
CORS, authenticate service-to-service calls, validate challenge behavior with actual
landmark/video liveness detection, and add replay protection.
