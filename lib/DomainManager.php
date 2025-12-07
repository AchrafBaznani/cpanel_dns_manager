<?php
// lib/DomainManager.php - Simple version

namespace WHMCS\Module\Addon\cpanel_dns_manager\Lib;

use WHMCS\Database\Capsule;

class DomainManager
{
    public static function getClientDomains($clientId)
    {
        try {
            return Capsule::table('tbldomains')
                ->where('userid', $clientId)
                ->get()
                ->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }
}