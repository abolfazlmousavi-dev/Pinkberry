<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_current();
if (!$admin) {
    json_response(true, ['logged_in' => false]);
}

json_response(true, [
    'logged_in' => true,
    'id' => $admin['id'],
    'role' => $admin['role'],
    'email' => $admin['email'],
    'mobile' => $admin['mobile'],
]);
