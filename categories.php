<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
$rows = db()->query('SELECT id, name, slug, image_path FROM categories ORDER BY name ASC')->fetchAll();
json_response(true, $rows);
