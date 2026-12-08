
<?php
require_once __DIR__ . '/functions.php';
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle ?? 'Smart Attend') ?> · Smart Attend</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="<?= h(app_url('assets/style.css')) ?>">
</head>

<body>

<header class="topnav">

  <a class="brand" href="<?= h(app_url('index.php')) ?>">
    <span class="brand-icon">SA</span>
    <span>
      <b>SMART ATTEND</b>
      <small>IDENTITY · ATTENDANCE · INSIGHT</small>
    </span>
  </a>

  <nav>

    <a class="<?= $current==='index.php'?'active':'' ?>"
       href="<?= h(app_url('index.php')) ?>">Home</a>

    <a class="<?= $current==='scan.php'?'active':'' ?>"
       href="<?= h(app_url('attendance/scan.php')) ?>">Smart Launch</a>

    <a class="<?= $current==='register.php'?'active':'' ?>"
       href="<?= h(app_url('register.php')) ?>">Register</a>

    <a class="<?= $current==='login.php' && strpos($_SERVER['SCRIPT_NAME']??'','admin')===false?'active':'' ?>"
       href="<?= h(app_url('login.php')) ?>">User Login</a>

  </nav>

</header>

<main class="wrap">
