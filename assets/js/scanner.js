
(() => {
    "use strict";

    /*
     * SMARTATTEND
     * QR + FACE RECOGNITION + LIVENESS + ATTENDANCE
     * Optimized Complete Scanner
     */

    // ==========================================
    // 1. CONFIGURATION
    // ==========================================

    const CONFIG = {
        FLASK_URL: "http://127.0.0.1:5000",

        ATTENDANCE_API:
            "/SmartAttend/attendance/api/mark_attendance.php",

        FRAME_COUNT: 24,
        FRAME_DELAY: 130,
        QR_INTERVAL: 250,
        FACE_READY_DELAY: 3000,

        CAMERA_WIDTH: 1280,
        CAMERA_HEIGHT: 720,

        JPEG_QUALITY: 0.85,

        CHALLENGE_TIMEOUT: 30000,
        VERIFY_TIMEOUT: 90000,
        ATTENDANCE_TIMEOUT: 30000
    };

    // ==========================================
    // 2. DOM ELEMENTS
    // ==========================================

    const video = document.getElementById("camera");
    const canvas = document.getElementById("frame");
    const status = document.getElementById("scanStatus");
    const challenge = document.getElementById("challenge");
    const startButton = document.getElementById("startScanner");

    if (!video || !canvas || !status ||
        !challenge || !startButton) {

        console.error(
            "[SmartAttend] Required scanner elements missing."
        );

        return;
    }

    const ctx = canvas.getContext("2d", {
        willReadFrequently: true
    });

    const workCanvas = document.createElement("canvas");
    const workCtx = workCanvas.getContext("2d", {
        willReadFrequently: true
    });

    // ==========================================
    // 3. SCANNER STATE
    // ==========================================

    let stream = null;

    let scanning = false;
    let busy = false;

    let mode = "idle";

    let studentId = null;
    let challengeToken = null;
    let challengeAction = null;

    let lastQRScan = 0;
    let lastDebugLog = 0;

    // ==========================================
    // 4. UI FUNCTIONS
    // ==========================================

    function showMessage(text) {
        status.textContent = text;

        console.log("[SmartAttend]", text);
    }

    function setButton(text, disabled = false) {
        startButton.textContent = text;
        startButton.disabled = disabled;
    }

    function delay(ms) {
        return new Promise(resolve =>
            setTimeout(resolve, ms)
        );
    }

    function resetSession() {

    studentId = null;
    challengeToken = null;
    challengeAction = null;

    mode = "complete";
    }

    function resetState() {

        scanning = false;
        busy = false;

        mode = "idle";

        resetSession();
    }

    // ==========================================
    // 5. STOP CAMERA
    // ==========================================

    function stopCamera() {

        scanning = false;

        if (stream) {

            stream.getTracks().forEach(track => {
                track.stop();
            });

            stream = null;
        }

        video.srcObject = null;
    }

    // ==========================================
    // 6. FETCH WITH TIMEOUT
    // ==========================================

    async function request(url, options = {}, timeout = 30000) {

        const controller = new AbortController();

        const timer = setTimeout(() => {
            controller.abort();
        }, timeout);

        try {

            const response = await fetch(url, {
                ...options,
                signal: controller.signal
            });

            return response;

        } catch (error) {

            if (error.name === "AbortError") {

                throw new Error(
                    "Server timeout. Please check Flask/PHP server."
                );
            }

            if (error instanceof TypeError) {

                throw new Error(
                    "Cannot connect to server. Check URL, server and CORS."
                );
            }

            throw error;

        } finally {

            clearTimeout(timer);
        }
    }

    async function readJSON(response) {

        const text = await response.text();

        try {

            return text ? JSON.parse(text) : {};

        } catch {

            throw new Error(
                "Invalid server response. Check PHP/Flask error logs."
            );
        }
    }

    // ==========================================
    // 7. CAMERA INITIALIZATION
    // ==========================================

    async function startCamera() {

        if (!navigator.mediaDevices?.getUserMedia) {

            throw new Error(
                "Camera API unavailable. Use localhost or HTTPS."
            );
        }

        stopCamera();

        showMessage("Requesting camera permission...");

        stream = await navigator.mediaDevices.getUserMedia({

            video: {

                facingMode: {
                    ideal: "environment"
                },

                width: {
                    ideal: CONFIG.CAMERA_WIDTH
                },

                height: {
                    ideal: CONFIG.CAMERA_HEIGHT
                }

            },

            audio: false
        });

        video.srcObject = stream;

        video.muted = true;
        video.autoplay = true;
        video.playsInline = true;

        await video.play();

        if (video.readyState < 2) {

            await new Promise((resolve, reject) => {

                const timeout = setTimeout(() => {

                    reject(
                        new Error("Camera initialization timeout.")
                    );

                }, 10000);

                video.addEventListener("loadeddata", () => {

                    clearTimeout(timeout);
                    resolve();

                }, { once: true });

            });
        }

        if (!video.videoWidth || !video.videoHeight) {

            throw new Error(
                "Camera started but video dimensions are unavailable."
            );
        }

        scanning = true;
        busy = false;
        mode = "scan";

        lastQRScan = 0;
        lastDebugLog = 0;

        showMessage(
            "Camera ready. Hold QR code in front of camera."
        );

        setButton("Waiting for QR...", false);

        requestAnimationFrame(scanQR);
    }

    // ==========================================
    // 8. QR DECODER
    // ==========================================

    function decodeCanvas(source) {

        if (typeof window.jsQR !== "function") {

            throw new Error(
                "jsQR library is not loaded."
            );
        }

        const sourceContext = source.getContext("2d", {
            willReadFrequently: true
        });

        const imageData = sourceContext.getImageData(
            0,
            0,
            source.width,
            source.height
        );

        return window.jsQR(
            imageData.data,
            imageData.width,
            imageData.height,
            {
                inversionAttempts: "attemptBoth"
            }
        );
    }

    // ==========================================
    // 9. QR IMAGE ENLARGEMENT
    // ==========================================

    function decodePadded(
        source,
        x,
        y,
        width,
        height,
        scale = 1.5
    ) {

        const border = Math.max(
            32,
            Math.round(Math.min(width, height) * 0.08)
        );

        const scaledWidth = Math.round(width * scale);
        const scaledHeight = Math.round(height * scale);

        workCanvas.width = scaledWidth + border * 2;
        workCanvas.height = scaledHeight + border * 2;

        workCtx.fillStyle = "#ffffff";

        workCtx.fillRect(
            0,
            0,
            workCanvas.width,
            workCanvas.height
        );

        workCtx.imageSmoothingEnabled = false;

        workCtx.drawImage(
            source,
            x,
            y,
            width,
            height,
            border,
            border,
            scaledWidth,
            scaledHeight
        );

        return decodeCanvas(workCanvas);
    }

    // ==========================================
    // 10. MULTI-MODE QR DETECTION
    // ==========================================

    function decodeVideoFrame() {

        const width = video.videoWidth;
        const height = video.videoHeight;

        canvas.width = width;
        canvas.height = height;

        ctx.drawImage(
            video,
            0,
            0,
            width,
            height
        );

        // Attempt 1: Original camera frame

        let result = decodeCanvas(canvas);

        if (result?.data) {
            return result;
        }

        // Attempt 2: Enlarged image with white quiet zone

        result = decodePadded(
            canvas,
            0,
            0,
            width,
            height,
            1.25
        );

        if (result?.data) {
            return result;
        }

        // Attempt 3: Center crop and enlargement

        const cropWidth = Math.round(width * 0.75);
        const cropHeight = Math.round(height * 0.80);

        const cropX = Math.round(
            (width - cropWidth) / 2
        );

        const cropY = Math.round(
            (height - cropHeight) / 2
        );

        result = decodePadded(
            canvas,
            cropX,
            cropY,
            cropWidth,
            cropHeight,
            2
        );

        return result?.data ? result : null;
    }

    // ==========================================
    // 11. QR SCAN LOOP
    // ==========================================

    function scanQR(timestamp) {

        if (!scanning || mode !== "scan") {
            return;
        }

        if (
            video.readyState < 2 ||
            !video.videoWidth ||
            !video.videoHeight
        ) {

            requestAnimationFrame(scanQR);
            return;
        }

        if (
            timestamp - lastQRScan <
            CONFIG.QR_INTERVAL
        ) {

            requestAnimationFrame(scanQR);
            return;
        }

        lastQRScan = timestamp;

        if (timestamp - lastDebugLog >= 5000) {

            console.log(
                "[SmartAttend] Scanner running",
                {
                    mode,
                    videoWidth: video.videoWidth,
                    videoHeight: video.videoHeight,
                    jsQR: typeof window.jsQR
                }
            );

            lastDebugLog = timestamp;
        }

        if (typeof window.jsQR !== "function") {

            showMessage(
                "ERROR: jsQR library not loaded."
            );

            scanning = false;

            setButton("Try Again", false);

            return;
        }

        if (!busy) {

            try {

                const code = decodeVideoFrame();

                if (code?.data) {

                    console.log(
                        "[SmartAttend] QR detected:",
                        code.data
                    );

                    busy = true;
                    scanning = false;

                    handleQR(code.data);

                    return;
                }

            } catch (error) {

                console.error(
                    "[SmartAttend] QR error:",
                    error
                );
            }
        }

        requestAnimationFrame(scanQR);
    }

    // ==========================================
    // 12. PARSE QR DATA
    // ==========================================

    function parseStudentId(raw) {

        let parsed;

        try {

            parsed = JSON.parse(raw);

        } catch {

            parsed = {
                student_id: raw
            };
        }

        const id = String(
            parsed.student_id ||
            parsed.user_id ||
            parsed.id ||
            ""
        ).trim().toUpperCase();

        if (!id) {

            throw new Error(
                "QR code does not contain a Student ID."
            );
        }

        // Basic input validation

        if (!/^[A-Z0-9_-]{1,50}$/.test(id)) {

            throw new Error(
                "Invalid Student ID format."
            );
        }

        return id;
    }

    // ==========================================
    // 13. START FLASK CHALLENGE
    // ==========================================

    async function startChallenge(id) {

        showMessage(
            `Student ${id} found. Connecting to Flask...`
        );

        const response = await request(
            `${CONFIG.FLASK_URL}/api/challenge/start`,
            {
                method: "POST",

                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json"
                },

                body: JSON.stringify({
                    student_id: id
                })
            },
            CONFIG.CHALLENGE_TIMEOUT
        );

        const data = await readJSON(response);

        if (!response.ok || data.ok !== true) {

            throw new Error(
                data.error || "Flask challenge failed."
            );
        }

        const token = data.challenge_token;

        if (!token) {

            throw new Error(
                "Flask did not return challenge_token."
            );
        }

        challengeToken = token;

        challengeAction =
            data.action ||
            data.challenge_action ||
            "look at the camera";

        return data;
    }

    // ==========================================
    // 14. HANDLE QR
    // ==========================================

    async function handleQR(raw) {

        try {

            studentId = parseStudentId(raw);

            challenge.textContent =
                `Student: ${studentId}`;

            await startChallenge(studentId);

            mode = "verify";

            // Important: Give user time to remove QR
            // and position their face in front of camera.

            challenge.textContent =
                `Student: ${studentId} · Show your face`;

            showMessage(
                "QR verified. Remove the QR code and look directly at the camera."
            );

            setButton(
                "Position Your Face...",
                true
            );

            await delay(CONFIG.FACE_READY_DELAY);

            if (!stream || !video.videoWidth) {

                throw new Error(
                    "Camera is no longer available."
                );
            }

            challenge.textContent =
                `Liveness Action: ${challengeAction}`;

            showMessage(
                `Please ${challengeAction}. Keep your face visible.`
            );

            await delay(1000);

            await captureFramesAndVerify();

        } catch (error) {

            console.error(
                "[SmartAttend] QR/Challenge error:",
                error
            );

            showMessage(
                `Verification preparation failed: ${error.message}`
            );

            mode = "retry";

            resetSession();

            setButton(
                "Scan QR Again",
                false
            );

            busy = false;
        }
    }

    // ==========================================
    // 15. CAPTURE CAMERA FRAME
    // ==========================================

    async function captureOneFrame() {

        if (
            !stream ||
            video.readyState < 2 ||
            !video.videoWidth ||
            !video.videoHeight
        ) {

            throw new Error(
                "Camera frame is not ready."
            );
        }

        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;

        ctx.drawImage(
            video,
            0,
            0,
            canvas.width,
            canvas.height
        );

        const blob = await new Promise((resolve, reject) => {

            canvas.toBlob(
                result => {

                    if (result) {
                        resolve(result);
                    } else {
                        reject(
                            new Error("Camera image encoding failed.")
                        );
                    }

                },
                "image/jpeg",
                CONFIG.JPEG_QUALITY
            );

        });

        return blob;
    }

    // ==========================================
    // 16. CAPTURE MULTIPLE FRAMES
    // ==========================================

    async function captureFrames() {

        const frames = [];

        for (
            let i = 0;
            i < CONFIG.FRAME_COUNT;
            i++
        ) {

            if (!stream) {

                throw new Error(
                    "Camera stopped during frame capture."
                );
            }

            const blob = await captureOneFrame();

            frames.push(blob);

            const progress = i + 1;

            setButton(
                `Capturing ${progress}/${CONFIG.FRAME_COUNT}`,
                true
            );

            showMessage(
                `Capturing face frames: ${progress}/${CONFIG.FRAME_COUNT}`
            );

            if (progress < CONFIG.FRAME_COUNT) {

                await delay(CONFIG.FRAME_DELAY);
            }
        }

        return frames;
    }

    // ==========================================
    // 17. SEND FRAMES TO FLASK
    // ==========================================

    async function verifyFace(frames) {

        const formData = new FormData();

        formData.append(
            "student_id",
            studentId
        );

        formData.append(
            "challenge_token",
            challengeToken
        );

        frames.forEach((blob, index) => {

            formData.append(
                `frame_${index + 1}`,
                blob,
                `frame_${index + 1}.jpg`
            );

        });

        showMessage(
            "Sending face frames to Flask..."
        );

        setButton(
            "Verifying Face...",
            true
        );

        const response = await request(
            `${CONFIG.FLASK_URL}/api/verify_frames`,
            {
                method: "POST",
                body: formData
            },
            CONFIG.VERIFY_TIMEOUT
        );

        const result = await readJSON(response);

        console.log(
            "[SmartAttend] Face verification result:",
            result
        );

        if (!response.ok || result.ok !== true) {

            throw new Error(
                result.error ||
                result.message ||
                "Face verification failed."
            );
        }

        if (result.face_match !== true) {

            throw new Error(
                "Face does not match the registered student."
            );
        }

        return result;
    }

    // ==========================================
    // 18. SAVE ATTENDANCE IN PHP
    // ==========================================

    async function saveAttendance(result) {

        /*
         * IMPORTANT:
         * PHP must receive Flask's signed verification token,
         * NOT merely the challenge token.
         */

        const verificationToken =
            result.verification_token ||
            result.face_token ||
            result.signed_token ||
            result.token;

        if (!verificationToken) {

            throw new Error(
                "Flask did not return a signed verification token. Check app.py."
            );
        }

        const payload = {

            student_id:
                result.student_id || studentId,

            verification_token:
                verificationToken,

            face_match:
                result.face_match === true,

            liveness:
                result.liveness || ""
        };

        console.log(
            "[SmartAttend] Saving attendance:",
            payload.student_id
        );

        showMessage(
            "Face verified. Saving attendance..."
        );

        setButton(
            "Saving Attendance...",
            true
        );

        const response = await request(
            CONFIG.ATTENDANCE_API,
            {
                method: "POST",

                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json"
                },

                body: JSON.stringify(payload)
            },
            CONFIG.ATTENDANCE_TIMEOUT
        );

        const attendance = await readJSON(response);

        console.log(
            "[SmartAttend] PHP response:",
            attendance
        );

        if (!response.ok || attendance.ok !== true) {

            throw new Error(
                attendance.message ||
                attendance.error ||
                `Attendance save failed. HTTP ${response.status}`
            );
        }

        return attendance;
    }

    // ==========================================
    // 19. COMPLETE VERIFICATION WORKFLOW
    // ==========================================

    async function captureFramesAndVerify() {

        if (mode !== "verify" || !busy) {
            return;
        }

        try {

            // Step 1: Capture frames

            const frames = await captureFrames();

            showMessage(
                `${frames.length} frames captured successfully.`
            );

            // Step 2: Face verification

            const result = await verifyFace(frames);

            // Step 3: Attendance save

            const attendance = await saveAttendance(result);

            // Step 4: Success

            mode = "complete";

            const finalStudentId =
                attendance.student_id ||
                result.student_id ||
                studentId;

            challenge.textContent =
                `Attendance Recorded · ${finalStudentId}`;

            showMessage(
                attendance.message ||
                "Attendance recorded successfully."
            );

            setButton(
                "Scan Another Student",
                false
            );

            stopCamera();

            resetSession();

            mode = "complete";

        } catch (error) {

            console.error(
                "[SmartAttend] Verification failed:",
                error
            );

            showMessage(
                `Scan failed: ${error.message}`
            );

            challenge.textContent =
                "Verification failed. Please try again.";

            mode = "retry";

            setButton(
                "Scan QR Again",
                false
            );

            resetSession();

        } finally {

            busy = false;
        }
    }

    // ==========================================
    // 20. RESTART SCANNER
    // ==========================================

    async function restartScanner() {

        stopCamera();

        resetState();

        setButton(
            "Starting Camera...",
            true
        );

        try {

            await startCamera();

        } catch (error) {

            console.error(
                "[SmartAttend] Camera error:",
                error
            );

            showMessage(
                `Camera error: ${error.name} - ${error.message}`
            );

            stopCamera();

            mode = "retry";

            setButton(
                "Try Again",
                false
            );
        }
    }

    // ==========================================
    // 21. BUTTON EVENT
    // ==========================================

    startButton.addEventListener(
        "click",
        async () => {

            if (busy) {
                return;
            }

            await restartScanner();
        }
    );

    // ==========================================
    // 22. PAGE CLEANUP
    // ==========================================

    window.addEventListener(
        "beforeunload",
        stopCamera
    );

    // ==========================================
    // 23. INITIALIZATION
    // ==========================================

    console.log(
        "===================================="
    );

    console.log(
        "SMARTATTEND SCANNER INITIALIZED"
    );

    console.log(
        "Flask:",
        CONFIG.FLASK_URL
    );

    console.log(
        "Attendance API:",
        CONFIG.ATTENDANCE_API
    );

    console.log(
        "Frames:",
        CONFIG.FRAME_COUNT
    );

    console.log(
        "QR: Original + Enlarged + Center Crop"
    );

    console.log(
        "Face: Flask Recognition + Liveness"
    );

    console.log(
        "===================================="
    );

})();
