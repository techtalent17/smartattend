<?php
// Run once from browser locally, then DELETE this file.
// Change the password before running this script.
require_once __DIR__.'/../config/database.php';
$userId='ADMIN001'; $first='System'; $last='Admin'; $email='admin@smartattend.local'; $password='Admin@12345';
$q=$pdo->prepare("SELECT id FROM users WHERE email=?"); $q->execute([$email]);
if(!$q->fetch()) {
 $ins=$pdo->prepare("INSERT INTO users(user_id,first_name,last_name,email,password_hash,face_photo,role) VALUES(?,?,?,?,?,'','admin')");
 $ins->execute([$userId,$first,$last,$email,password_hash($password,PASSWORD_DEFAULT)]);
 echo 'Admin created. Email: '.htmlspecialchars($email).' Password: '.htmlspecialchars($password).'. Delete this file now.';
} else echo 'Admin already exists. Delete this file now.';
