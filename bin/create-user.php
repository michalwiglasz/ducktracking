<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
if ($argc !== 2 || trim($argv[1]) === '' || mb_strlen($argv[1]) > 80 || stream_isatty(STDIN)) {
    exit("Použití: předejte heslo na standardní vstup a jméno jako jediný argument.\n");
}
$password = rtrim(stream_get_contents(STDIN), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72) {
    exit("Heslo musí mít 12 až 72 bajtů.\n");
}
$db->prepare('INSERT INTO users(username,password_hash) VALUES (?,?)')->execute([trim($argv[1]),password_hash($password,PASSWORD_DEFAULT)]);
