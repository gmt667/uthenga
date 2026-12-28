<?php
/** Help for customers lives in their account; everyone else gets the contact form. */
require_once __DIR__ . '/../config.php';
redirect(BASE_URL . (isLoggedIn() && hasRole([ROLE_CUSTOMER]) ? 'dashboard.php?tab=support' : 'contact.php'));
