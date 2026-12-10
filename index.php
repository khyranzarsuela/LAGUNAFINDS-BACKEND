<?php
// Render healthcheck & API status endpoint
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok'      => true,
    'service' => 'LagunaFinds Backend API',
    'status'  => 'running',
    'php'     => PHP_VERSION,
], JSON_UNESCAPED_UNICODE);
