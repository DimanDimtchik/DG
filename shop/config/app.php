<?php

declare(strict_types=1);

return [
    'name' => 'DG CRM',
    'tagline' => 'Ihr Business. Eine Software.',
    'base_url' => '',
    'marketing_url' => 'https://ganz-soft.de',
    'prices_url' => 'https://ganz-soft.de/preise',
    'contact_email' => 'info@ganz-soft.de',
    // Admin-Mail bei Provision-Fail nach Stripe-Zahlung (Fallback: contact_email; Override in stripe.local.php)
    'provision_fail_alert_email' => 'info@ganz-soft.de',
    'kdv_provision_url' => 'https://dg.ganz-om.de/api/kdv/provision',
    'kdv_account_url' => 'https://dg.ganz-om.de/api/kdv/account',
    'logo' => '/assets/img/logo.png',
    'favicon' => '/assets/img/favicon.png',
];
