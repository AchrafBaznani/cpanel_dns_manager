<?php
// lib/Logger.php

namespace WHMCS\Module\Addon\cpanel_dns_manager\Lib;

use WHMCS\Database\Capsule;

class Logger
{
    public static function log($action, $details = '', $userId = null, $domainId = null)
    {
        try {
            Capsule::table('mod_cpanel_dns_logs')->insert([
                'user_id' => $userId ?: (isset($_SESSION['adminid']) ? $_SESSION['adminid'] : (isset($_SESSION['uid']) ? $_SESSION['uid'] : null)),
                'domain_id' => $domainId,
                'action' => $action,
                'details' => $details,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'created_at' => date('Y-m-d H:i:s')
            ]);
            return true;
        } catch (\Exception $e) {
            error_log('DNS Manager Logger Error: ' . $e->getMessage());
            return false;
        }
    }

    public static function getRecentLogs($limit = 10)
    {
        try {
            return Capsule::table('mod_cpanel_dns_logs')
                ->orderBy('created_at', 'desc')
                ->limit($limit)
                ->get();
        } catch (\Exception $e) {
            error_log('DNS Manager Logger Error: ' . $e->getMessage());
            return [];
        }
    }
}