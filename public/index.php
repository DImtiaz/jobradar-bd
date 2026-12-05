<?php
// Phase 0 placeholder — replaced by Laravel's front controller in Phase 1.
$ext = ['pdo_mysql', 'redis', 'mongodb', 'zip', 'intl', 'bcmath'];
header('Content-Type: text/html; charset=utf-8');
echo '<h1>JobRadar BD</h1><p>Docker environment is running. PHP ' . PHP_VERSION . '</p><ul>';
foreach ($ext as $e) {
    echo '<li>' . $e . ': ' . (extension_loaded($e) ? 'loaded' : 'MISSING') . '</li>';
}
echo '</ul>';
