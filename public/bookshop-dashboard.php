<?php
declare(strict_types=1);

$publicPath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$publicPath = $publicPath === '/' || $publicPath === '.' ? '' : rtrim($publicPath, '/');
header('Location: ' . $publicPath . '/seller/', true, 303);
exit;
