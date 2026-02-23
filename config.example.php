<?php
/**
 * Power BI / Microsoft Fabric - OAuth2 Configuration
 * 
 * Copy this file to config.php and fill in your credentials.
 * NEVER commit config.php to version control.
 */

return [
    'client_id'     => 'YOUR_CLIENT_ID',
    'client_secret' => 'YOUR_CLIENT_SECRET',
    'tenant_id'     => 'YOUR_TENANT_ID',
    // Set to false only for local POC when SSL CA bundle is not configured
    'verify_ssl'    => true,

    // Eventhouse / KQL Database (for query_itemjob_eventlogs.php)
    // Get cluster URL: in Fabric Eventhouse run "print current_cluster_endpoint()"
    'eventhouse_cluster_url' => 'https://xxx.z1.kusto.fabric.microsoft.com',
    'eventhouse_database'    => 'YourWorkspaceMonitoring_KQL_Database',
];
