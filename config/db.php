<?php
declare(strict_types=1);

namespace Bookstore\Config;

use PDO;

require_once __DIR__ . DIRECTORY_SEPARATOR . 'database.php';

function db(): PDO
{
    return database();
}
