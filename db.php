<?php
$host = 'db';          // ← pakai NAMA SERVICE: db
$dbname = 'crud_db';   // ← SAMA persis dgn MYSQL_DATABASE
$user = 'xarn';        // ← SAMA persis dgn MYSQL_USER
$pass = 'qweasd123';   // ← SAMA persis dgn MYSQL_PASSWORD
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";
$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
];

$pdo = new PDO($dsn, $user, $pass, $options);
