<?php
// lib/Database.php - Database helper class

class DatabaseHelper
{
    public function countServers()
    {
        return Capsule::table('mod_cpdnsservers')->count();
    }
    
    public function countDomains()
    {
        return Capsule::table('mod_cpdnssettings')->where('enabled', 1)->count();
    }
    
    public function getServers()
    {
        return Capsule::table('mod_cpdnsservers')->get()->toArray();
    }
    
    public function getServer($id)
    {
        $server = Capsule::table('mod_cpdnsservers')->where('id', $id)->first();
        return $server ? (array)$server : null;
    }
    
    public function addServer($data)
    {
        return Capsule::table('mod_cpdnsservers')->insert($data);
    }
    
    public function updateServer($id, $data)
    {
        return Capsule::table('mod_cpdnsservers')->where('id', $id)->update($data);
    }
    
    public function deleteServer($id)
    {
        return Capsule::table('mod_cpdnsservers')->where('id', $id)->delete();
    }
    
    public function getDomainSettings()
    {
        return Capsule::table('mod_cpdnssettings')->get()->toArray();
    }
    
    public function getDomainInfo($domainId)
    {
        $domain = Capsule::table('tbldomains')->where('id', $domainId)->first();
        return $domain ? (array)$domain : null;
    }
    
    public function addDomainSetting($data)
    {
        return Capsule::table('mod_cpdnssettings')->insert($data);
    }
    
    public function disableDomain($id)
    {
        return Capsule::table('mod_cpdnssettings')->where('id', $id)->update(['enabled' => 0]);
    }
    
    public function getClientDomains($clientId)
    {
        return Capsule::table('tbldomains as d')
            ->join('mod_cpdnssettings as s', 'd.id', '=', 's.domain_id')
            ->where('d.userid', $clientId)
            ->where('s.enabled', 1)
            ->select('d.id as domain_id', 'd.domain', 's.*')
            ->get()
            ->toArray();
    }
    
    public function getDomainSettingForClient($domainId, $clientId)
    {
        $result = Capsule::table('tbldomains as d')
            ->join('mod_cpdnssettings as s', 'd.id', '=', 's.domain_id')
            ->join('mod_cpdnsservers as sv', 's.server_id', '=', 'sv.id')
            ->where('d.id', $domainId)
            ->where('d.userid', $clientId)
            ->where('s.enabled', 1)
            ->where('sv.active', 1)
            ->select('s.*', 'sv.hostname', 'sv.port', 'sv.username', 'sv.api_key', 'sv.ssl', 'd.domain as zone_name')
            ->first();
        
        return $result ? (array)$result : null;
    }
    
    public function logActivity($userId, $domainId, $action, $details = '')
    {
        return Capsule::table('mod_cpdnslogs')->insert([
            'user_id' => $userId,
            'domain_id' => $domainId,
            'action' => $action,
            'details' => $details,
            'created' => date('Y-m-d H:i:s')
        ]);
    }
}