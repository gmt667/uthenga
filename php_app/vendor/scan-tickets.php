<?php
/** The gate: one screen that checks tickets for any service. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
requireApprovedVendor();
require_once __DIR__ . '/../includes/vendor_workspace.php';
require_once __DIR__ . '/../includes/gate_screen.php';

$vendorId = (string) $_SESSION['user_id'];
uthenga_gate_screen($vendorId, UthengaGate::doors($vendorId), ['active' => 'vendor/scan-tickets.php']);
