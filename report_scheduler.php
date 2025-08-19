<?php

echo "✅ Scheduler file executed at " . date('Y-m-d H:i:s');

// This file triggers the email report sender
require_once __DIR__ . '/send_scheduled_reports.php';
?>
