<?php
// Drivers post and manage trips in their business dashboard.
require_once __DIR__ . "/../config.php";
redirect(BASE_URL . (isLoggedIn() && hasRole(VENDOR_ROLES) ? "vendor/taxi.php" : "vendor/register.php"));
