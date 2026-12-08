<?php
// Backward-compatible PHP bridge for the Flask face service.
function flask_verify($studentId, $challengeToken, $imageTmp) {
    $ch = curl_init('http://127.0.0.1:5000/api/verify');
    $mime = function_exists('mime_content_type') ? mime_content_type($imageTmp) : 'image/jpeg';

    $post = [
        'student_id' => $studentId,
        'challenge_token' => $challengeToken,
        'image' => new CURLFile($imageTmp, $mime, 'frame.jpg')
    ];

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Accept: application/json']
    ]);

    $raw = curl_exec($ch);
    if ($raw === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ['ok' => false, 'error' => $error];
    }

    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Invalid Flask response', 'http_code' => $http];
    }

    $data['http_code'] = $http;
    return $data;
}
