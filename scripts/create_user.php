<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
if ($argc < 5 || !in_array($argv[3], ['admin','student'], true)) {
    fwrite(STDERR, "Usage: php scripts/create_user.php USERNAME PASSWORD admin|student DISPLAY_NAME [EMAIL]\n");
    exit(2);
}
[$script, $username, $password, $role, $displayName] = $argv;
$email = $argv[5] ?? null;
if (strlen($password) < 12) { fwrite(STDERR, "Password must contain at least 12 characters.\n"); exit(2); }
try {
    query('INSERT INTO users (username,display_name,email,password_hash,role) VALUES (?,?,?,?,?)', [$username,$displayName,$email?:null,password_hash($password,PASSWORD_DEFAULT),$role]);
    echo "Created {$role}: {$username}\n";
} catch (Throwable $e) { fwrite(STDERR, "Create failed: " . $e->getMessage() . "\n"); exit(1); }
