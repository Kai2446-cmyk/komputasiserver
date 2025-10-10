<?php
$host = 'db';
$dbname = 'game_todo'; // boleh pakai crud_db jika sudah ada
$user = 'xarn';
$pass = 'qweasd123';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";
$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
];

try { $pdo = new PDO($dsn, $user, $pass, $options); }
catch (\PDOException $e) { throw new \PDOException($e->getMessage(), (int)$e->getCode()); }
