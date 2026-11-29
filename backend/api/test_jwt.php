<?php
require_once __DIR__ . '/../../helpers/jwt.php';

$token = generateJwt([
    'sub' => 1,
    'username' => 'admin',
], 0, 'test_sid_123');

echo $token;