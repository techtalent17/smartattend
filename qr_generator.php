
<?php
require_once __DIR__ . '/includes/functions.php';

if (empty($_SESSION['auth_user']) || ($_SESSION['auth_user']['role'] ?? '') !== 'admin') {
    header('Location: admin/login.php');
    exit;
}

$pageTitle = 'QR Generator';

require __DIR__ . '/includes/header.php';
?>

<section class="qr-generator">

    <h1>Student QR Generator</h1>

    <p class="description">
        Enter the student's User ID and generate a QR code for attendance scanning.
    </p>

    <div class="input-area">
        <input
            type="text"
            id="studentId"
            placeholder="Enter Student User ID"
            maxlength="20"
            autocomplete="off"
            style="text-transform:uppercase;"
        >
    </div>

    <button type="button" id="generateBtn" class="btn">
        Generate QR Code
    </button>

    <div id="qrArea" style="display:none;">

        <div class="qr-card">
            <canvas id="finalQR"></canvas>
        </div>

        <p class="student-label">
            <strong>Student ID:</strong>
            <span id="displayId"></span>
        </p>

        <button type="button" id="downloadBtn" class="btn">
            Download QR Code
        </button>

        <button type="button" id="printBtn" class="btn secondary">
            Print QR
        </button>

    </div>

    <!-- Hidden QR generation area -->
    <div id="rawQR" style="display:none;"></div>

</section>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const input = document.getElementById('studentId');
    const generateBtn = document.getElementById('generateBtn');
    const downloadBtn = document.getElementById('downloadBtn');
    const printBtn = document.getElementById('printBtn');

    const rawQR = document.getElementById('rawQR');
    const finalQR = document.getElementById('finalQR');

    const qrArea = document.getElementById('qrArea');
    const displayId = document.getElementById('displayId');

    const ctx = finalQR.getContext('2d');

    const QR_SIZE = 260;
    const QUIET_ZONE = 40;

    let currentStudentId = '';

    function showError(message) {
        alert(message);
    }

    function generateQR() {

        const studentId = input.value.trim().toUpperCase();

        // Validate Student ID
        if (!/^[A-Z0-9_-]{4,20}$/.test(studentId)) {
            showError('Student ID must contain 4-20 characters (A-Z, 0-9, _ or -).');
            input.focus();
            return;
        }

        if (typeof QRCode !== 'function') {
            showError('QR library failed to load. Please check your internet connection.');
            return;
        }

        currentStudentId = studentId;

        // Same JSON format expected by SmartAttend scanner
        const qrData = JSON.stringify({
            student_id: studentId
        });

        // Clear previous QR
        rawQR.innerHTML = '';

        // Generate original QR
        new QRCode(rawQR, {
            text: qrData,
            width: QR_SIZE,
            height: QR_SIZE,
            correctLevel: QRCode.CorrectLevel.H
        });

        // Wait for QR canvas generation
        setTimeout(function () {

            const sourceCanvas = rawQR.querySelector('canvas');

            if (!sourceCanvas) {
                showError('QR generation failed. Please try again.');
                return;
            }

            // Final canvas includes white quiet zone
            const finalSize = QR_SIZE + (QUIET_ZONE * 2);

            finalQR.width = finalSize;
            finalQR.height = finalSize;

            // White background
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, finalSize, finalSize);

            // Draw QR with 40px white margin
            ctx.drawImage(
                sourceCanvas,
                QUIET_ZONE,
                QUIET_ZONE,
                QR_SIZE,
                QR_SIZE
            );

            displayId.textContent = studentId;

            qrArea.style.display = 'block';

        }, 100);
    }

    // Generate QR
    generateBtn.addEventListener('click', generateQR);

    // Enter key
    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            generateQR();
        }
    });

    // Download final QR including quiet zone
    downloadBtn.addEventListener('click', function () {

        if (!currentStudentId) {
            showError('Please generate a QR code first.');
            return;
        }

        const link = document.createElement('a');

        link.href = finalQR.toDataURL('image/png');

        link.download = 'SmartAttend-' + currentStudentId + '-QR.png';

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

    });

    // Print QR
    printBtn.addEventListener('click', function () {

        if (!currentStudentId) {
            showError('Please generate a QR code first.');
            return;
        }

        window.print();

    });

});
</script>

<style>

.qr-generator {
    max-width: 700px;
    margin: 50px auto;
    padding: 30px;
    text-align: center;
}

.qr-generator h1 {
    margin-bottom: 12px;
}

.description {
    color: #777;
    margin-bottom: 30px;
}

.input-area {
    margin: 25px 0;
}

#studentId {
    width: 100%;
    max-width: 400px;
    padding: 14px;
    border: 1px solid #ccc;
    border-radius: 10px;
    font-size: 16px;
}

#qrArea {
    margin-top: 35px;
}

.qr-card {
    display: inline-block;
    padding: 10px;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 5px 25px rgba(0,0,0,.12);
}

#finalQR {
    display: block;
    width: 340px;
    height: 340px;
    max-width: 100%;
    image-rendering: pixelated;
}

.student-label {
    margin: 20px 0;
}

@media print {

    body * {
        visibility: hidden !important;
    }

    #qrArea,
    #qrArea * {
        visibility: visible !important;
    }

    #qrArea {
        display: block !important;
        position: absolute;
        top: 20px;
        left: 0;
        width: 100%;
        text-align: center;
    }

    #finalQR {
        width: 340px;
        height: 340px;
        margin: auto;
    }

    #downloadBtn,
    #printBtn {
        display: none !important;
    }

}

</style>

<?php require __DIR__ . '/includes/footer.php'; ?>
