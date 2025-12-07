<?php
// lib/CpanelAPI.php - cPanel API interface

class CpanelAPI
{
    private $host;
    private $port;
    private $username;
    private $apiKey;
    private $useSSL;
    
    public function __construct($host, $port, $username, $apiKey, $useSSL = true)
    {
        $this->host = $host;
        $this->port = $port;
        $this->username = $username;
        $this->apiKey = $apiKey;
        $this->useSSL = $useSSL;
    }
    
    public function testConnection()
    {
        $url = $this->getBaseURL() . '/json-api/accountsummary?api.version=1';
        $response = $this->makeRequest($url);
        
        if (isset($response['metadata']['result']) && $response['metadata']['result'] == 1) {
            return $response;
        }
        
        throw new Exception('Connection test failed: ' . ($response['metadata']['reason'] ?? 'Unknown error'));
    }
    
    public function getZoneRecords($cpanelUser, $domain)
    {
        $url = $this->getBaseURL() . '/json-api/cpanel?'
             . 'cpanel_jsonapi_user=' . urlencode($cpanelUser)
             . '&cpanel_jsonapi_module=ZoneEdit'
             . '&cpanel_jsonapi_func=fetchzone'
             . '&domain=' . urlencode($domain)
             . '&customonly=1'
             . '&api.version=3';
        
        $response = $this->makeRequest($url);
        
        if (isset($response['cpanelresult']['data'])) {
            return $response['cpanelresult']['data'];
        }
        
        throw new Exception('Failed to get DNS records: ' . ($response['cpanelresult']['error'] ?? 'Unknown error'));
    }
    
    public function addZoneRecord($cpanelUser, $domain, $record)
    {
        $url = $this->getBaseURL() . '/json-api/cpanel?'
             . 'cpanel_jsonapi_user=' . urlencode($cpanelUser)
             . '&cpanel_jsonapi_module=ZoneEdit'
             . '&cpanel_jsonapi_func=add_zone_record'
             . '&domain=' . urlencode($domain)
             . '&api.version=3';
        
        $params = [
            'name' => $record['name'],
            'type' => $record['type'],
            'ttl' => $record['ttl'] ?? 14400,
        ];
        
        // Set value based on record type
        switch (strtoupper($record['type'])) {
            case 'A':
            case 'AAAA':
                $params['address'] = $record['value'];
                break;
            case 'CNAME':
                $params['cname'] = $record['value'];
                break;
            case 'MX':
                $params['exchange'] = $record['value'];
                $params['priority'] = $record['priority'] ?? 10;
                break;
            case 'TXT':
                $params['txtdata'] = $record['value'];
                break;
            case 'NS':
                $params['nsdname'] = $record['value'];
                break;
        }
        
        $response = $this->makeRequest($url, $params);
        
        if (isset($response['cpanelresult']['event']['result']) && $response['cpanelresult']['event']['result'] == 1) {
            return true;
        }
        
        throw new Exception('Failed to add record: ' . ($response['cpanelresult']['error'] ?? 'Unknown error'));
    }
    
    private function getBaseURL()
    {
        $protocol = $this->useSSL ? 'https' : 'http';
        return $protocol . '://' . $this->host . ':' . $this->port;
    }
    
    private function makeRequest($url, $postData = null)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->useSSL);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->useSSL ? 2 : 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: whm ' . $this->username . ':' . $this->apiKey
        ]);
        
        if ($postData) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        }
        
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception('cURL error: ' . $error);
        }
        
        $data = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response: ' . json_last_error_msg());
        }
        
        return $data;
    }
}