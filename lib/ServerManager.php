<?php
// lib/ServerManager.php - Simple version

namespace WHMCS\Module\Addon\cpanel_dns_manager\Lib;

use WHMCS\Database\Capsule;

class ServerManager
{
    public static function getActiveServers()
    {
        try {
            return Capsule::table('mod_cpanel_dns_servers')
                ->where('is_active', 1)
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }
}