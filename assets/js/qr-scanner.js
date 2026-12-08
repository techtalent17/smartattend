
(() => {
    "use strict";

    /* =====================================================
       SMARTATTEND
       QR + FACE RECOGNITION + LIVENESS + ATTENDANCE
       COMPLETE SCANNER - REPLACEMENT VERSION
    ===================================================== */

    // =====================================================
    // 1. DOM ELEMENTS
    // =====================================================

    const video = document.getElementById("camera");
    const canvas = document.getElementById("frame");
    const status = document.getElementById("scanStatus");
    const challenge = document.getElementById("challenge");
    const start = document.getElementById("startScanner");

    if (!video || !canvas || !status || !challenge || !start) {
        console.error("[SmartAttend] Scanner elements missing.");
        return;
    }

    const ctx = canvas.getContext("2d", {
        willReadFrequently: true
    });

    const workCanvas = document.createElement("canvas");
    const workCtx = workCanvas.getContext("2d", {
        willReadFrequently: true
    });

    // =====================================================
    // 2. CONFIGURATION
    // =====================================================

   
const CONFIG = {
    // Automatically select Flask URL
    FLASK_URL: "/flask-api",

    ATTENDANCE_API:
        "/SmartAttend/attendance/api/mark_attendance.php",

    // QR scanning
    QR_SCAN_INTERVAL: 250,

    // Camera resolution
    CAMERA_WIDTH: 1280,
    CAMERA_HEIGHT: 720,

    // Time after QR scan
    FACE_READY_DELAY: 4000,

    // Time to prepare for BLINK / SMILE / TURN
    CHALLENGE_ACTION_DELAY: 3000,

    // Frame capture
    FRAME_COUNT: 24,
    FRAME_DELAY: 180,

    // Image quality
    JPEG_QUALITY: 0.88,

    // Server timeout
    CHALLENGE_TIMEOUT: 30000,
    VERIFY_TIMEOUT: 90000,
    ATTENDANCE_TIMEOUT: 30000
};


    // =====================================================
    // 3. SCANNER STATE
    // =====================================================

    let stream = null;
    let scanning = false;
    let busy = false;

    let studentId = null;
    let challengeToken = null;
    let challengeAction = null;

    let mode = "idle";

    let lastQRScan = 0;
    let lastDebugLog = 0;
    let frameCounter = 0;

    // =====================================================
    // 4. UI FUNCTIONS
    // =====================================================

    function message(text) {
        status.textContent = text;
        console.log("[SmartAttend]", text);
    }

    function setButton(text, disabled = false) {
        start.textContent = text;
        start.disabled = disabled;
    }

    function wait(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }

    function resetSession() {
        studentId = null;
        challengeToken = null;
        challengeAction = null;

        challenge.textContent =
            "QR Scan Â· Face Match Â· Liveness";
    }

    function resetStudentDataOnly() {
        studentId = null;
        challengeToken = null;
        challengeAction = null;
    }

    // =====================================================
    // 5. CAMERA CONTROL
    // =====================================================

    function stopCamera() {
        scanning = false;

        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }

        video.srcObject = null;
    }

    async function waitForVideoReady() {
        if (
            video.readyState >= 2 &&
            video.videoWidth &&
            video.videoHeight
        ) {
            return;
        }

        await new Promise((resolve, reject) => {
            const timeout = setTimeout(() => {
                cleanup();
                reject(new Error("Camera video initialization timeout."));
            }, 10000);

            function cleanup() {
                clearTimeout(timeout);
                video.removeEventListener("loadeddata", onReady);
                video.removeEventListener("error", onError);
            }

            function onReady() {
                cleanup();
                resolve();
            }

            function onError() {
                cleanup();
                reject(new Error("Camera video could not be loaded."));
            }

            video.addEventListener("loadeddata", onReady, { once: true });
            video.addEventListener("error", onError, { once: true });
        });
    }

    async function startCamera() {
        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error(
                "Camera API unavailable. Use localhost or HTTPS."
            );
        }

        stopCamera();

        message("Requesting camera permission...");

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
        await waitForVideoReady();

        scanning = true;
        busy = false;
        mode = "scan";

        lastQRScan = 0;
        lastDebugLog = 0;
        frameCounter = 0;

        message(
            "Camera ready. Hold the QR code steady in front of the camera."
        );

        setButton("Waiting for QR...", false);

        requestAnimationFrame(scanQR);
    }

    // =====================================================
    // 6. FETCH WITH TIMEOUT
    // =====================================================

    async function fetchWithTimeout(url, options = {}, timeout = 30000) {
        const controller = new AbortController();

        const timer = setTimeout(() => {
            controller.abort();
        }, timeout);

        try {
            return await fetch(url, {
                ...options,
                signal: controller.signal
            });

        } catch (error) {
            if (error.name === "AbortError") {
                throw new Error(
                    "Server timeout. Check that Flask/PHP server is running."
                );
            }

            if (error instanceof TypeError) {
                throw new Error(
                    "Cannot connect to server. Check Flask URL and CORS."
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
                "Invalid server response. Check Flask/PHP error logs."
            );
        }
    }

    // =====================================================
    // 7. QR DECODING
    // =====================================================

    function decodeCanvas(sourceCanvas) {
        if (typeof window.jsQR !== "function") {
            throw new Error("jsQR library is not loaded.");
        }

        const sourceCtx = sourceCanvas.getContext("2d", {
            willReadFrequently: true
        });

        const imageData = sourceCtx.getImageData(
            0,
            0,
            sourceCanvas.width,
            sourceCanvas.height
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

    // =====================================================
    // 8. ENLARGE QR WITH WHITE MARGIN
    // =====================================================

    function decodePadded(
        source,
        x,
        y,
        width,
        height,
        scale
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

    // =====================================================
    // 9. MULTI-MODE QR DETECTION
    // =====================================================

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

        // Attempt 1: Original image
        let result = decodeCanvas(canvas);

        if (result?.data) {
            return result;
        }

        // Attempt 2: Enlarged image
        result = decodePadded(
            canvas,
            0,
            0,
            width,
            height,
            1.5
        );

        if (result?.data) {
            return result;
        }

        // Attempt 3: Center crop
        const cropWidth = Math.round(width * 0.72);
        const cropHeight = Math.round(height * 0.78);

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

    // =====================================================
    // 10. QR SCAN LOOP
    // =====================================================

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
            CONFIG.QR_SCAN_INTERVAL
        ) {
            requestAnimationFrame(scanQR);
            return;
        }

        lastQRScan = timestamp;
        frameCounter++;

        if (timestamp - lastDebugLog >= 3000) {
            console.log("[SmartAttend] Scanner running", {
                mode,
                videoWidth: video.videoWidth,
                videoHeight: video.videoHeight,
                jsQR: typeof window.jsQR,
                framesChecked: frameCounter
            });

            lastDebugLog = timestamp;
        }

        if (typeof window.jsQR !== "function") {
            message("ERROR: jsQR library not loaded.");

            scanning = false;
            setButton("Try Again", false);
            return;
        }

        if (!busy) {
            try {
                const code = decodeVideoFrame();

                if (code?.data) {
                    console.log(
                        "[SmartAttend] QR DETECTED:",
                        code.data
                    );

                    busy = true;
                    scanning = false;

                    handleQR(code.data);
                    return;
                }

            } catch (error) {
                console.error(
                    "[SmartAttend] QR decoding error:",
                    error
                );
            }
        }

        requestAnimationFrame(scanQR);
    }

    // =====================================================
    // 11. PARSE STUDENT QR
    // =====================================================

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

        if (!/^[A-Z0-9_-]{1,50}$/.test(id)) {
            throw new Error("Invalid Student ID format.");
        }

        return id;
    }

    // =====================================================
    // 12. REQUEST FLASK CHALLENGE
    // =====================================================

    async function startChallenge(id) {
        message(
            `Student ${id} found. Connecting to Flask...`
        );

        const response = await fetchWithTimeout(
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

        console.log("[SmartAttend] Flask challenge:", data);

        if (!response.ok || data.ok !== true) {
            throw new Error(
                data.error || "Flask challenge request failed."
            );
        }

        challengeToken = data.challenge_token;

        challengeAction =
            data.action ||
            data.challenge_action ||
            "look at the camera";

        if (!challengeToken) {
            throw new Error(
                "Flask did not return challenge_token."
            );
        }

        return data;
    }

    // =====================================================
    // 13. HANDLE QR AND CHALLENGE
    // =====================================================

    async function handleQR(raw) {
        try {
            console.log("[SmartAttend] Raw QR:", raw);

            studentId = parseStudentId(raw);

            console.log(
                "[SmartAttend] Student ID:",
                studentId
            );

            challenge.textContent =
                `Student: ${studentId}`;

            await startChallenge(studentId);

            mode = "verify";

            // Step 1: Remove QR and position face
            challenge.textContent =
                `Student: ${studentId} Â· Position Your Face`;

            message(
                "QR verified! Remove the QR code and position your face in front of the camera."
            );

            setButton("Preparing Face...", true);

            await wait(CONFIG.FACE_READY_DELAY);

            if (
                !stream ||
                !video.videoWidth ||
                video.readyState < 2
            ) {
                throw new Error(
                    "Camera is not ready for face capture."
                );
            }

            // Step 2: Show liveness action
            challenge.textContent =
                `Liveness Action: ${challengeAction}`;

            message(
                `Please ${challengeAction} now. Keep your face visible.`
            );

            setButton("Get Ready for Liveness...", true);

            await wait(CONFIG.CHALLENGE_ACTION_DELAY);

            // Step 3: Capture frames and verify
            await captureFramesAndVerify();

        } catch (error) {
            console.error(
                "[SmartAttend] QR/Challenge error:",
                error
            );

            message(
                `Verification preparation failed: ${error.message}`
            );

            resetSession();

            mode = "retry";
            busy = false;

            setButton("Scan QR Again", false);
        }
    }

    // =====================================================
    // 14. CAPTURE ONE CAMERA FRAME
    // =====================================================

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

    // =====================================================
    // 15. CAPTURE 24 FRAMES
    // =====================================================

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

            message(
                `Liveness ${challengeAction}: frame ${progress}/${CONFIG.FRAME_COUNT}`
            );

            if (progress < CONFIG.FRAME_COUNT) {
                await wait(CONFIG.FRAME_DELAY);
            }
        }

        return frames;
    }

    // =====================================================
    // 16. SEND FRAMES TO FLASK
    // =====================================================

    async function verifyFace(frames) {
        const formData = new FormData();

        formData.append("student_id", studentId);
        formData.append("challenge_token", challengeToken);

        frames.forEach((blob, index) => {
            formData.append(
                `frame_${index + 1}`,
                blob,
                `frame_${index + 1}.jpg`
            );
        });

        message(
            `Sending ${frames.length} face frames to Flask...`
        );

        setButton("Verifying Face...", true);

        const response = await fetchWithTimeout(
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
                "Face/liveness verification failed."
            );
        }

        if (result.face_match !== true) {
            throw new Error(
                "Face does not match the registered student."
            );
        }

        return result;
    }

    // =====================================================
    // 17. SAVE ATTENDANCE IN PHP
    // =====================================================

    async function saveAttendance(result) {
        /*
         * Use Flask's verification token.
         * Do not send challengeToken as verification_token.
         */

        const verificationToken =
            result.verification_token ||
            result.face_token ||
            result.signed_token ||
            result.token;

        if (!verificationToken) {
            throw new Error(
                "Flask did not return a verification token."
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
                result.liveness || "verified"
        };

        console.log(
            "[SmartAttend] Saving attendance:",
            payload.student_id
        );

        message(
            "Face verified. Saving attendance..."
        );

        setButton("Saving Attendance...", true);

        const response = await fetchWithTimeout(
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
            "[SmartAttend] PHP attendance response:",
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

    // =====================================================
    // 18. COMPLETE VERIFICATION WORKFLOW
    // =====================================================

    async function captureFramesAndVerify() {
        if (mode !== "verify" || !busy) {
            return;
        }

        try {
            // Step 1: Capture 24 frames
            const frames = await captureFrames();

            message(
                `${frames.length} frames captured successfully.`
            );

            // Step 2: Flask face and liveness verification
            const result = await verifyFace(frames);

            // Step 3: Save attendance through PHP
            const attendance = await saveAttendance(result);

            // Step 4: Success
            mode = "complete";

            const finalStudentId =
                attendance.student_id ||
                result.student_id ||
                studentId;

            challenge.textContent =
                `Attendance Recorded Â· ${finalStudentId}`;

            message(
                attendance.message ||
                "Attendance recorded successfully."
            );

            setButton(
                "Scan Another Student",
                false
            );

            stopCamera();
            resetStudentDataOnly();

        } catch (error) {
            console.error(
                "[SmartAttend] Verification failed:",
                error
            );

            message(
                `Scan failed: ${error.message}`
            );

            challenge.textContent =
                "Verification failed. Please try again.";

            mode = "retry";

            setButton(
                "Scan QR Again",
                false
            );

            resetStudentDataOnly();

        } finally {
            busy = false;
        }
    }

    // =====================================================
    // 19. RESTART SCANNER
    // =====================================================

    async function restart() {
        stopCamera();

        resetSession();

        busy = false;
        scanning = false;
        mode = "idle";

        setButton("Starting Camera...", true);

        try {
            await startCamera();

        } catch (error) {
            console.error(
                "[SmartAttend] Camera error:",
                error
            );

            message(
                `Camera error: ${error.name} - ${error.message}`
            );

            stopCamera();

            mode = "retry";

            setButton("Try Again", false);
        }
    }

    // =====================================================
    // 20. START BUTTON
    // =====================================================

    start.addEventListener("click", async () => {
        if (busy) {
            return;
        }

        await restart();
    });

    // =====================================================
    // 21. PAGE CLEANUP
    // =====================================================

    window.addEventListener(
        "beforeunload",
        stopCamera
    );

    // =====================================================
    // 22. INITIALIZATION LOG
    // =====================================================

    console.log("====================================");
    console.log("SMARTATTEND SCANNER INITIALIZED");
    console.log("[SmartAttend] Flask:", CONFIG.FLASK_URL);
    console.log("[SmartAttend] Attendance API:", CONFIG.ATTENDANCE_API);
    console.log("[SmartAttend] Frames:", CONFIG.FRAME_COUNT);
    console.log("[SmartAttend] Frame delay:", CONFIG.FRAME_DELAY);
    console.log("[SmartAttend] Face ready delay:", CONFIG.FACE_READY_DELAY);
    console.log("[SmartAttend] Challenge action delay:", CONFIG.CHALLENGE_ACTION_DELAY);
    console.log("[SmartAttend] QR: Original + Enlarged + Padded Crop");
    console.log("[SmartAttend] Face: Flask Recognition + Liveness");
    console.log("====================================");

})();

