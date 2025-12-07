<?php
// admin.php - FIXED with column name handling
if (!defined("WHMCS")) die("Direct access not permitted");

// Initialize database
function getDatabase()
{
    static $db = null;
    
    if ($db === null) {
        try {
            // Use WHMCS Capsule if available
            if (class_exists('WHMCS\Database\Capsule')) {
                $db = \WHMCS\Database\Capsule::connection()->getPdo();
                initTables($db);
                return $db;
            }
            
            // Fallback to direct PDO connection
            $db = getPDOConnection();
            initTables($db);
            
        } catch (Exception $e) {
            die('<div class="alert alert-danger">Database Error: ' . htmlspecialchars($e->getMessage()) . '</div>');
        }
    }
    
    return $db;
}

function getPDOConnection()
{
    // Try to get WHMCS database config
    $whmcs = \DI::make('app');
    $config = $whmcs->getConfig();
    
    return new PDO(
        "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
        $config['db_username'],
        $config['db_password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

function initTables($db)
{
    // First, check what columns exist
    $columns = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM cpdns_servers");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        // Table doesn't exist, create it
        createTable($db);
        return;
    }
    
    // Check if we have 'ssl' column (old) or 'use_ssl' column (new)
    if (in_array('ssl', $columns) && !in_array('use_ssl', $columns)) {
        // Rename ssl to use_ssl
        try {
            $db->exec("ALTER TABLE cpdns_servers CHANGE COLUMN ssl use_ssl TINYINT DEFAULT 1");
        } catch (Exception $e) {
            // If rename fails, add new column
            $db->exec("ALTER TABLE cpdns_servers ADD COLUMN use_ssl TINYINT DEFAULT 1");
        }
    } elseif (!in_array('use_ssl', $columns)) {
        // Add use_ssl column if it doesn't exist
        $db->exec("ALTER TABLE cpdns_servers ADD COLUMN use_ssl TINYINT DEFAULT 1");
    }
}

function createTable($db)
{
    $db->exec("CREATE TABLE IF NOT EXISTS `cpdns_servers` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(255) NOT NULL,
        `hostname` VARCHAR(255) NOT NULL,
        `port` INT DEFAULT 2087,
        `username` VARCHAR(255) NOT NULL,
        `api_key` TEXT NOT NULL,
        `use_ssl` TINYINT DEFAULT 1,
        `active` TINYINT DEFAULT 1,
        `created` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    $db->exec("CREATE TABLE IF NOT EXISTS `cpdns_domains` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `domain_id` INT NOT NULL,
        `server_id` INT NOT NULL,
        `cpanel_user` VARCHAR(255) NOT NULL,
        `zone` VARCHAR(255) NOT NULL,
        `enabled` TINYINT DEFAULT 1,
        `created` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `domain_server` (`domain_id`, `server_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Get current action from URL
$action = isset($_GET['action']) ? $_GET['action'] : 'dashboard';

// Start output
?>
<div class="container-fluid">
    <h2><i class="fas fa-cogs"></i> cPanel DNS Manager</h2>
    
    <!-- Simple navigation -->
    <div class="btn-group" style="margin-bottom: 20px;">
        <a href="addonmodules.php?module=cpanel_dns_manager&action=dashboard" class="btn btn-default">Dashboard</a>
        <a href="addonmodules.php?module=cpanel_dns_manager&action=servers" class="btn btn-default">Servers</a>
        <a href="addonmodules.php?module=cpanel_dns_manager&action=domains" class="btn btn-default">Domains</a>
    </div>
    
    <?php
    try {
        $db = getDatabase();
        
        // Handle different actions
        switch ($action) {
            case 'servers':
                handleServers($db);
                break;
            case 'addserver':
                handleAddServer($db);
                break;
            case 'editserver':
                handleEditServer($db);
                break;
            case 'testserver':
                handleTestServer($db);
                break;
            case 'deleteserver':
                handleDeleteServer($db);
                break;
            case 'domains':
                handleDomains($db);
                break;
            case 'enabledomain':
                handleEnableDomain($db);
                break;
            case 'disabledomain':
                handleDisableDomain($db);
                break;
            default:
                handleDashboard($db);
                break;
        }
        
    } catch (Exception $e) {
        echo '<div class="alert alert-danger"><strong>Error:</strong> ' . htmlspecialchars($e->getMessage()) . '</div>';
        echo '<p>Please check your database configuration or contact support.</p>';
    }
    ?>
</div>

<?php
// ========== FUNCTIONS ==========

function handleDashboard($db)
{
    try {
        $servers = $db->query("SELECT COUNT(*) as count FROM cpdns_servers")->fetch(PDO::FETCH_ASSOC);
        $domains = $db->query("SELECT COUNT(*) as count FROM cpdns_domains WHERE enabled = 1")->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $servers = ['count' => 0];
        $domains = ['count' => 0];
    }
    ?>
    <div class="row">
        <div class="col-md-4">
            <div class="panel panel-primary">
                <div class="panel-heading">Servers</div>
                <div class="panel-body text-center">
                    <h1 style="margin: 0; font-size: 36px;"><?php echo $servers['count']; ?></h1>
                    <p>cPanel Servers Configured</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="panel panel-success">
                <div class="panel-heading">Domains</div>
                <div class="panel-body text-center">
                    <h1 style="margin: 0; font-size: 36px;"><?php echo $domains['count']; ?></h1>
                    <p>Domains with DNS Enabled</p>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title">Quick Start</h3>
                </div>
                <div class="panel-body">
                    <ol>
                        <li><a href="addonmodules.php?module=cpanel_dns_manager&action=addserver">Add your cPanel/WHM servers</a></li>
                        <li><a href="addonmodules.php?module=cpanel_dns_manager&action=enabledomain">Enable DNS management for domains</a></li>
                        <li>Clients can then manage DNS from their client area</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function handleServers($db)
{
    // Handle delete action
    if (isset($_GET['delete'])) {
        $id = intval($_GET['delete']);
        $stmt = $db->prepare("DELETE FROM cpdns_servers WHERE id = ?");
        if ($stmt->execute([$id])) {
            echo '<div class="alert alert-success">Server deleted successfully!</div>';
        } else {
            echo '<div class="alert alert-danger">Failed to delete server.</div>';
        }
    }
    
    // Get all servers
    $servers = $db->query("SELECT * FROM cpdns_servers ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    ?>
    
    <div class="row">
        <div class="col-md-12">
            <div class="pull-right" style="margin-bottom: 15px;">
                <a href="addonmodules.php?module=cpanel_dns_manager&action=addserver" class="btn btn-success">
                    <i class="fas fa-plus"></i> Add New Server
                </a>
            </div>
        </div>
    </div>
    
    <div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">cPanel/WHM Servers</h3>
        </div>
        <div class="panel-body">
            <?php if (empty($servers)): ?>
                <div class="alert alert-info">
                    No servers configured yet. <a href="addonmodules.php?module=cpanel_dns_manager&action=addserver">Add your first server</a>.
                </div>
            <?php else: ?>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Hostname</th>
                            <th>Username</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($servers as $server): ?>
                            <tr>
                                <td><?php echo $server['id']; ?></td>
                                <td><?php echo htmlspecialchars($server['name']); ?></td>
                                <td><?php echo htmlspecialchars($server['hostname']); ?></td>
                                <td><?php echo htmlspecialchars($server['username']); ?></td>
                                <td>
                                    <?php if ($server['active']): ?>
                                        <span class="label label-success">Active</span>
                                    <?php else: ?>
                                        <span class="label label-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="addonmodules.php?module=cpanel_dns_manager&action=editserver&id=<?php echo $server['id']; ?>" 
                                       class="btn btn-xs btn-primary">
                                        Edit
                                    </a>
                                    <a href="addonmodules.php?module=cpanel_dns_manager&action=testserver&id=<?php echo $server['id']; ?>" 
                                       class="btn btn-xs btn-info">
                                        Test
                                    </a>
                                    <a href="addonmodules.php?module=cpanel_dns_manager&action=servers&delete=<?php echo $server['id']; ?>" 
                                       class="btn btn-xs btn-danger"
                                       onclick="return confirm('Delete this server?')">
                                        Delete
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function handleAddServer($db)
{
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        try {
            // First check what columns exist
            $columns = [];
            $stmt = $db->query("SHOW COLUMNS FROM cpdns_servers");
            $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $use_ssl = isset($_POST['use_ssl']) ? 1 : 0;
            $active = isset($_POST['active']) ? 1 : 0;
            
            if (in_array('use_ssl', $columns)) {
                // Use new column name
                $stmt = $db->prepare("INSERT INTO cpdns_servers (name, hostname, port, username, api_key, use_ssl, active) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $_POST['name'],
                    $_POST['hostname'],
                    $_POST['port'] ?? 2087,
                    $_POST['username'],
                    $_POST['api_key'],
                    $use_ssl,
                    $active
                ]);
            } else {
                // Try with ssl column (old)
                $stmt = $db->prepare("INSERT INTO cpdns_servers (name, hostname, port, username, api_key, ssl, active) 
                                     VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $_POST['name'],
                    $_POST['hostname'],
                    $_POST['port'] ?? 2087,
                    $_POST['username'],
                    $_POST['api_key'],
                    $use_ssl,
                    $active
                ]);
            }
            
            echo '<div class="alert alert-success">Server added successfully!</div>';
            echo '<script>setTimeout(function(){ window.location.href = "addonmodules.php?module=cpanel_dns_manager&action=servers"; }, 1500);</script>';
            return;
            
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error adding server: ' . htmlspecialchars($e->getMessage()) . '</div>';
            // Show the error for debugging
            echo '<pre>POST data: ' . print_r($_POST, true) . '</pre>';
        }
    }
    ?>
    
    <div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">Add New cPanel/WHM Server</h3>
        </div>
        <div class="panel-body">
            <form method="post">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Server Name *</label>
                            <input type="text" name="name" class="form-control" required 
                                   placeholder="e.g., Main Production Server">
                        </div>
                        
                        <div class="form-group">
                            <label>Hostname/IP Address *</label>
                            <input type="text" name="hostname" class="form-control" required 
                                   placeholder="server.example.com or 192.168.1.100">
                        </div>
                        
                        <div class="form-group">
                            <label>Port</label>
                            <input type="number" name="port" class="form-control" value="2087">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>WHM Username *</label>
                            <input type="text" name="username" class="form-control" required 
                                   placeholder="e.g., root">
                        </div>
                        
                        <div class="form-group">
                            <label>API Key *</label>
                            <input type="password" name="api_key" class="form-control" required 
                                   placeholder="WHM API Token">
                        </div>
                        
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="use_ssl" value="1" checked> Use SSL (recommended)
                            </label>
                        </div>
                        
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    Add Server
                </button>
                <a href="addonmodules.php?module=cpanel_dns_manager&action=servers" class="btn btn-default">
                    Cancel
                </a>
            </form>
        </div>
    </div>
    <?php
}

function handleEditServer($db)
{
    $id = intval($_GET['id'] ?? 0);
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        try {
            // Check what columns exist
            $columns = [];
            $stmt = $db->query("SHOW COLUMNS FROM cpdns_servers");
            $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $use_ssl = isset($_POST['use_ssl']) ? 1 : 0;
            $active = isset($_POST['active']) ? 1 : 0;
            
            if (in_array('use_ssl', $columns)) {
                if (!empty($_POST['api_key'])) {
                    $stmt = $db->prepare("UPDATE cpdns_servers 
                                         SET name = ?, hostname = ?, port = ?, username = ?, api_key = ?, use_ssl = ?, active = ?
                                         WHERE id = ?");
                    $stmt->execute([
                        $_POST['name'],
                        $_POST['hostname'],
                        $_POST['port'] ?? 2087,
                        $_POST['username'],
                        $_POST['api_key'],
                        $use_ssl,
                        $active,
                        $id
                    ]);
                } else {
                    $stmt = $db->prepare("UPDATE cpdns_servers 
                                         SET name = ?, hostname = ?, port = ?, username = ?, use_ssl = ?, active = ?
                                         WHERE id = ?");
                    $stmt->execute([
                        $_POST['name'],
                        $_POST['hostname'],
                        $_POST['port'] ?? 2087,
                        $_POST['username'],
                        $use_ssl,
                        $active,
                        $id
                    ]);
                }
            } else {
                // Use old column name
                if (!empty($_POST['api_key'])) {
                    $stmt = $db->prepare("UPDATE cpdns_servers 
                                         SET name = ?, hostname = ?, port = ?, username = ?, api_key = ?, ssl = ?, active = ?
                                         WHERE id = ?");
                    $stmt->execute([
                        $_POST['name'],
                        $_POST['hostname'],
                        $_POST['port'] ?? 2087,
                        $_POST['username'],
                        $_POST['api_key'],
                        $use_ssl,
                        $active,
                        $id
                    ]);
                } else {
                    $stmt = $db->prepare("UPDATE cpdns_servers 
                                         SET name = ?, hostname = ?, port = ?, username = ?, ssl = ?, active = ?
                                         WHERE id = ?");
                    $stmt->execute([
                        $_POST['name'],
                        $_POST['hostname'],
                        $_POST['port'] ?? 2087,
                        $_POST['username'],
                        $use_ssl,
                        $active,
                        $id
                    ]);
                }
            }
            
            echo '<div class="alert alert-success">Server updated successfully!</div>';
            echo '<script>setTimeout(function(){ window.location.href = "addonmodules.php?module=cpanel_dns_manager&action=servers"; }, 1500);</script>';
            return;
            
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
    
    try {
        $stmt = $db->prepare("SELECT * FROM cpdns_servers WHERE id = ?");
        $stmt->execute([$id]);
        $server = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error loading server: ' . htmlspecialchars($e->getMessage()) . '</div>';
        return;
    }
    
    if (!$server) {
        echo '<div class="alert alert-danger">Server not found!</div>';
        echo '<a href="addonmodules.php?module=cpanel_dns_manager&action=servers" class="btn btn-default">Back to Servers</a>';
        return;
    }
    
    // Check if server has use_ssl or ssl column
    $ssl_value = isset($server['use_ssl']) ? $server['use_ssl'] : (isset($server['ssl']) ? $server['ssl'] : 1);
    ?>
    
    <div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">Edit Server: <?php echo htmlspecialchars($server['name']); ?></h3>
        </div>
        <div class="panel-body">
            <form method="post">
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Server Name *</label>
                            <input type="text" name="name" class="form-control" required 
                                   value="<?php echo htmlspecialchars($server['name']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>Hostname/IP Address *</label>
                            <input type="text" name="hostname" class="form-control" required 
                                   value="<?php echo htmlspecialchars($server['hostname']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>Port</label>
                            <input type="number" name="port" class="form-control" 
                                   value="<?php echo htmlspecialchars($server['port']); ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>WHM Username *</label>
                            <input type="text" name="username" class="form-control" required 
                                   value="<?php echo htmlspecialchars($server['username']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>API Key (leave blank to keep current)</label>
                            <input type="password" name="api_key" class="form-control" 
                                   placeholder="Enter new API key to change">
                        </div>
                        
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="use_ssl" value="1" <?php echo $ssl_value ? 'checked' : ''; ?>> Use SSL
                            </label>
                        </div>
                        
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="active" value="1" <?php echo $server['active'] ? 'checked' : ''; ?>> Active
                            </label>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    Update Server
                </button>
                <a href="addonmodules.php?module=cpanel_dns_manager&action=servers" class="btn btn-default">
                    Cancel
                </a>
            </form>
        </div>
    </div>
    <?php
// Add these missing functions to admin.php after the existing functions
}
function handleTestServer($db)
{
    $id = intval($_GET['id'] ?? 0);
    
    try {
        $stmt = $db->prepare("SELECT * FROM cpdns_servers WHERE id = ?");
        $stmt->execute([$id]);
        $server = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error loading server: ' . htmlspecialchars($e->getMessage()) . '</div>';
        return;
    }
    
    if (!$server) {
        echo '<div class="alert alert-danger">Server not found!</div>';
        return;
    }
    
    echo '<div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">Testing Connection: ' . htmlspecialchars($server['name']) . '</h3>
        </div>
        <div class="panel-body">';
    
    try {
        $ssl_column = isset($server['use_ssl']) ? 'use_ssl' : 'ssl';
        $use_ssl = $server[$ssl_column] ?? 1;
        
        $protocol = $use_ssl ? 'https' : 'http';
        $url = $protocol . '://' . $server['hostname'] . ':' . $server['port'] . '/json-api/listaccts?api.version=1';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: whm ' . $server['username'] . ':' . $server['api_key']
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            echo '<div class="alert alert-success">
                <h4><i class="fas fa-check-circle"></i> Connection Successful!</h4>
                <p>Server responded correctly. API connection established.</p>
            </div>';
        } else {
            echo '<div class="alert alert-danger">
                <h4><i class="fas fa-times-circle"></i> Connection Failed!</h4>
                <p>HTTP Code: ' . $httpCode . '</p>
                <p>Please check your server configuration and API key.</p>
            </div>';
        }
        
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">
            <h4><i class="fas fa-times-circle"></i> Connection Failed!</h4>
            <p>Error: ' . htmlspecialchars($e->getMessage()) . '</p>
        </div>';
    }
    
    echo '<a href="addonmodules.php?module=cpanel_dns_manager&action=servers" class="btn btn-default">
            Back to Servers
          </a>
        </div>
    </div>';
}

function handleDeleteServer($db)
{
    // Already handled in handleServers()
    header("Location: addonmodules.php?module=cpanel_dns_manager&action=servers");
    exit;
}

function handleDomains($db)
{
    // Handle disable domain
    if (isset($_GET['disable'])) {
        $id = intval($_GET['disable']);
        try {
            $stmt = $db->prepare("UPDATE cpdns_domains SET enabled = 0 WHERE id = ?");
            $stmt->execute([$id]);
            echo '<div class="alert alert-success">DNS management disabled!</div>';
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
    
    // Get all domains with server info
    try {
        $stmt = $db->prepare("SELECT d.*, s.name as server_name 
                             FROM cpdns_domains d 
                             LEFT JOIN cpdns_servers s ON d.server_id = s.id 
                             ORDER BY d.zone");
        $stmt->execute();
        $domains = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error loading domains: ' . htmlspecialchars($e->getMessage()) . '</div>';
        $domains = [];
    }
    ?>
    
    <div class="row">
        <div class="col-md-12">
            <div class="pull-right" style="margin-bottom: 15px;">
                <a href="addonmodules.php?module=cpanel_dns_manager&action=enabledomain" class="btn btn-success">
                    <i class="fas fa-plus"></i> Enable Domain DNS
                </a>
            </div>
        </div>
    </div>
    
    <div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">Domains with DNS Management</h3>
        </div>
        <div class="panel-body">
            <?php if (empty($domains)): ?>
                <div class="alert alert-info">
                    No domains enabled for DNS management. <a href="addonmodules.php?module=cpanel_dns_manager&action=enabledomain">Enable your first domain</a>.
                </div>
            <?php else: ?>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>cPanel User</th>
                            <th>Server</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($domains as $domain): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($domain['zone']); ?></td>
                                <td><?php echo htmlspecialchars($domain['cpanel_user']); ?></td>
                                <td><?php echo htmlspecialchars($domain['server_name'] ?: 'Unknown'); ?></td>
                                <td>
                                    <?php if ($domain['enabled']): ?>
                                        <span class="label label-success">Enabled</span>
                                    <?php else: ?>
                                        <span class="label label-default">Disabled</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($domain['enabled']): ?>
                                        <a href="addonmodules.php?module=cpanel_dns_manager&action=domains&disable=<?php echo $domain['id']; ?>" 
                                           class="btn btn-xs btn-warning"
                                           onclick="return confirm('Disable DNS management?')">Disable</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function handleEnableDomain($db)
{
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        try {
            $domainId = intval($_POST['domain_id']);
            $serverId = intval($_POST['server_id']);
            
            // Get domain name from WHMCS
            $stmt = $db->prepare("SELECT domain FROM tbldomains WHERE id = ?");
            $stmt->execute([$domainId]);
            $domain = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$domain) {
                echo '<div class="alert alert-danger">Domain not found in WHMCS database!</div>';
            } else {
                $stmt = $db->prepare("INSERT INTO cpdns_domains (domain_id, server_id, cpanel_user, zone, enabled) 
                                     VALUES (?, ?, ?, ?, 1)");
                $stmt->execute([
                    $domainId,
                    $serverId,
                    $_POST['cpanel_user'],
                    $domain['domain']
                ]);
                
                echo '<div class="alert alert-success">DNS management enabled for ' . htmlspecialchars($domain['domain']) . '!</div>';
                echo '<script>setTimeout(function(){ window.location.href = "addonmodules.php?module=cpanel_dns_manager&action=domains"; }, 1500);</script>';
                return;
            }
            
        } catch (Exception $e) {
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
    
    // Get active servers
    try {
        $servers = $db->query("SELECT * FROM cpdns_servers WHERE active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        echo '<div class="alert alert-danger">Error loading servers: ' . htmlspecialchars($e->getMessage()) . '</div>';
        $servers = [];
    }
    ?>
    
    <div class="panel panel-default">
        <div class="panel-heading">
            <h3 class="panel-title">Enable Domain for DNS Management</h3>
        </div>
        <div class="panel-body">
            <form method="post">
                <div class="form-group">
                    <label for="domain_id">WHMCS Domain ID *</label>
                    <input type="number" class="form-control" id="domain_id" name="domain_id" required 
                           placeholder="Enter domain ID from WHMCS">
                    <small class="text-muted">Find in WHMCS: Clients → Domains (ID column)</small>
                </div>
                
                <div class="form-group">
                    <label for="server_id">cPanel Server *</label>
                    <select class="form-control" id="server_id" name="server_id" required>
                        <option value="">-- Select Server --</option>
                        <?php foreach ($servers as $server): ?>
                            <option value="<?php echo $server['id']; ?>">
                                <?php echo htmlspecialchars($server['name']); ?> (<?php echo htmlspecialchars($server['hostname']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="cpanel_user">cPanel Username *</label>
                    <input type="text" class="form-control" id="cpanel_user" name="cpanel_user" required 
                           placeholder="cPanel account username">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    Enable DNS Management
                </button>
                <a href="addonmodules.php?module=cpanel_dns_manager&action=domains" class="btn btn-default">
                    Cancel
                </a>
            </form>
        </div>
    </div>
    <?php
}

function handleDisableDomain($db)
{
    // Already handled in handleDomains()
    header("Location: addonmodules.php?module=cpanel_dns_manager&action=domains");
    exit;
}

// Other functions remain the same as previous version...
// (handleTestServer, handleDeleteServer, handleDomains, handleEnableDomain, handleDisableDomain)