<?php
/**
 * Query ItemJobEventLogs from Fabric Workspace Monitoring Eventhouse
 *
 * Prerequisites:
 * - Enable "Log workspace activity" in Workspace Settings > Monitoring
 * - Add your service principal (client_id) as Admin on the workspace monitoring KQL database:
 *   .add database admins ('aadapp=YOUR_CLIENT_ID')
 * - Set eventhouse_cluster_url and eventhouse_database in config.php
 *
 * To get cluster URL: In Fabric Eventhouse, run: print current_cluster_endpoint()
 * Database is typically your workspace monitoring KQL DB name.
 */

require_once __DIR__ . '/EventhouseQuery.php';

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    die("Error: config.php not found. Copy config.example.php and set eventhouse_cluster_url, eventhouse_database.\n");
}

$config = require $configFile;
$clusterUrl = $config['eventhouse_cluster_url'] ?? '';
$database   = $config['eventhouse_database'] ?? '';

if (empty($clusterUrl) || empty($database)) {
    die("Error: Set eventhouse_cluster_url and eventhouse_database in config.php.\n"
      . "Cluster URL: from Fabric Eventhouse, run: print current_cluster_endpoint()\n"
      . "Database: workspace monitoring KQL database name.\n");
}

/**
 * Query ItemJobEventLogs table for failed jobs, sorted by timestamp (descending).
 * Uses EventhouseQuery class with clusterUrl and database from config.php.
 * Returns results as formatted JSON using executeToRows method.
 */
$query = <<<'KQL'
ItemJobEventLogs
| where JobStatus == 'Failed'
| order by Timestamp desc
KQL;

try {
    $client = new EventhouseQuery($clusterUrl, $database);
    $rows   = $client->executeToRows($query);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'count'   => count($rows),
        'data'    => $rows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (RuntimeException $e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_PRETTY_PRINT);
}
