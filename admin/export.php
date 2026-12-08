<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

/*
|--------------------------------------------------------------------------
| Filters
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$from   = trim($_GET['from'] ?? '');
$to     = trim($_GET['to'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = ['Present', 'Absent', 'Late'];

if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}


/*
|--------------------------------------------------------------------------
| Validate dates
|--------------------------------------------------------------------------
*/

if ($from !== '') {

    $date = DateTime::createFromFormat('Y-m-d', $from);

    if (!$date || $date->format('Y-m-d') !== $from) {
        $from = '';
    }
}


if ($to !== '') {

    $date = DateTime::createFromFormat('Y-m-d', $to);

    if (!$date || $date->format('Y-m-d') !== $to) {
        $to = '';
    }
}


/*
|--------------------------------------------------------------------------
| CSV headers
|--------------------------------------------------------------------------
*/

$filename = 'attendance_export_' . date('Y-m-d_H-i-s') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header(
    'Content-Disposition: attachment; filename="' . $filename . '"'
);
header('Pragma: no-cache');
header('Expires: 0');


/*
|--------------------------------------------------------------------------
| UTF-8 BOM
| Helps Excel display Bangla/text correctly.
|--------------------------------------------------------------------------
*/

echo "\xEF\xBB\xBF";


/*
|--------------------------------------------------------------------------
| Query
|--------------------------------------------------------------------------
*/

try {

    $sql = "
        SELECT
            a.id,
            a.user_id,
            a.attendance_date,
            a.status,
            a.created_at,
            u.user_id AS student_id,
            u.first_name,
            u.last_name,
            u.email
        FROM attendance a
        LEFT JOIN users u
            ON a.user_id = u.user_id
        WHERE 1=1
    ";

    $params = [];


    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    */

    if ($search !== '') {

        $sql .= "
            AND (
                u.user_id LIKE ?
                OR u.first_name LIKE ?
                OR u.last_name LIKE ?
                OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?
                OR u.email LIKE ?
            )
        ";

        $searchValue = '%' . $search . '%';

        $params[] = $searchValue;
        $params[] = $searchValue;
        $params[] = $searchValue;
        $params[] = $searchValue;
        $params[] = $searchValue;
    }


    /*
    |--------------------------------------------------------------------------
    | From date
    |--------------------------------------------------------------------------
    */

    if ($from !== '') {

        $sql .= "
            AND a.attendance_date >= ?
        ";

        $params[] = $from;
    }


    /*
    |--------------------------------------------------------------------------
    | To date
    |--------------------------------------------------------------------------
    */

    if ($to !== '') {

        $sql .= "
            AND a.attendance_date <= ?
        ";

        $params[] = $to;
    }


    /*
    |--------------------------------------------------------------------------
    | Status
    |--------------------------------------------------------------------------
    */

    if ($status !== '') {

        $sql .= "
            AND a.status = ?
        ";

        $params[] = $status;
    }


    /*
    |--------------------------------------------------------------------------
    | Order
    |--------------------------------------------------------------------------
    */

    $sql .= "
        ORDER BY
            a.attendance_date DESC,
            a.id DESC
    ";


    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
    |--------------------------------------------------------------------------
    | CSV output
    |--------------------------------------------------------------------------
    */

    $output = fopen('php://output', 'w');


    /*
    |--------------------------------------------------------------------------
    | CSV heading
    |--------------------------------------------------------------------------
    */

    fputcsv($output, [
        'Attendance ID',
        'Student ID',
        'Student Name',
        'Email',
        'Attendance Date',
        'Status',
        'Created At'
    ]);


    /*
    |--------------------------------------------------------------------------
    | Data
    |--------------------------------------------------------------------------
    */

    foreach ($records as $record) {

        $studentName = trim(
            ($record['first_name'] ?? '') .
            ' ' .
            ($record['last_name'] ?? '')
        );


        fputcsv($output, [

            $record['id'] ?? '',

            $record['student_id']
                ?? $record['user_id']
                ?? '',

            $studentName,

            $record['email'] ?? '',

            $record['attendance_date'] ?? '',

            $record['status'] ?? '',

            $record['created_at'] ?? ''
        ]);
    }


    fclose($output);

    exit;


} catch (PDOException $e) {

    /*
    |--------------------------------------------------------------------------
    | Log database error
    |--------------------------------------------------------------------------
    */

    error_log($e->getMessage());

    /*
    |--------------------------------------------------------------------------
    | CSV error response
    |--------------------------------------------------------------------------
    */

    echo "Unable to export attendance data.";
    exit;
}