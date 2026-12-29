<?php

// Ensure writable /tmp directories for Vercel read-only serverless filesystem
foreach (['/tmp/views', '/tmp/cache', '/tmp/sessions'] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// Prevent Symfony/Laravel from treating "/api" as baseUrl when Vercel invokes /api/index.php
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../public/index.php';
