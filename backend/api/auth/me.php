<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

$user = customer_current();
if (!$user) {
    json_response(true, ['logged_in' => false]);
}

json_response(true, [
    'logged_in' => true,
    'id' => $user['id'],
    'first_name' => $user['first_name'],
    'last_name' => $user['last_name'],
    'mobile' => $user['mobile'],
]);
