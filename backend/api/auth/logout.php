<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/auth_customer.php';

customer_logout();
json_response(true, null, 'خروج با موفقیت انجام شد.');
