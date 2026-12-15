<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');

function database(array $config): PDO
{
    $dsn = 'mysql:host=127.0.0.1;port='.(int)$config['port'].';charset=utf8mb4';
    if (isset($config['database'])) {
        $dsn .= ';dbname='.$config['database'];
    }
    $db = new PDO($dsn, $config['user'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET time_zone = '+07:00'");
    return $db;
}

function query(PDO $db, string $sql, array $values = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($values);
    return $statement;
}
