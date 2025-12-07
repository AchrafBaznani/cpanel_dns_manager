<?php
// hooks.php - Module hooks

if (!defined("WHMCS")) die("Direct access not permitted");

add_hook('ClientAreaPrimaryNavbar', 1, function($vars) {
    return [
        'dns_manager' => [
            'label' => 'DNS Manager',
            'uri' => 'index.php?m=cpanel_dns_manager',
            'order' => 30,
            'icon' => 'fa-globe'
        ]
    ];
});

add_hook('ClientAreaSecondaryNavbar', 1, function($vars) {
    return [
        'dns_manager' => [
            'label' => 'DNS Manager',
            'uri' => 'index.php?m=cpanel_dns_manager',
            'order' => 99,
            'icon' => 'fa-globe'
        ]
    ];
});