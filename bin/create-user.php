<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
if ($argc !== 2 || trim($argv[1]) === '' || mb_strlen($argv[1]) > 80 || stream_isatty(STDIN)) {
    exit("Použití: předejte heslo na standardní vstup a jméno jako jediný argument.\n");
}
$password = rtrim(stream_get_contents(STDIN), "\r\n");
if (strlen($password) < 12 || strlen($password) > 72) {
    exit("Heslo musí mít 12 až 72 bajtů.\n");
}
DuckTracking\Bootstrap::boot()->getByType(DuckTracking\Model\Security\Accounts::class)->create($argv[1], $password);
