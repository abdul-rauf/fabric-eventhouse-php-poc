<?php
/**
 * Get Microsoft Power BI / Fabric OAuth2 Access Token
 * Uses client credentials flow for server-to-server authentication.
 */

// Load config (prefer config.php, fall back to env vars)
$configFile = __DIR__ . '/config.php';
$config = file_exists($configFile)
    ? require $configFile
    : [
        'client_id'     => getenv('PBI_CLIENT_ID') ?: getenv('AZURE_CLIENT_ID'),
        'client_secret' => getenv('PBI_CLIENT_SECRET') ?: getenv('AZURE_CLIENT_SECRET'),
        'tenant_id'     => getenv('PBI_TENANT_ID') ?: getenv('AZURE_TENANT_ID'),
    ];

$clientId     = $config['client_id'] ?? '';
$clientSecret = $config['client_secret'] ?? '';
$tenantId     = $config['tenant_id'] ?? '';

if (empty($clientId) || empty($clientSecret) || empty($tenantId)) {
    die("Error: Missing credentials. Copy config.example.php to config.php and set client_id, client_secret, tenant_id.\n");
}

$tokenUrl = "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token";
$scope    = 'https://analysis.windows.net/powerbi/api/.default';

$postData = http_build_query([
    'grant_type'    => 'client_credentials',
    'client_id'     => $clientId,
    'client_secret' => $clientSecret,
    'scope'         => $scope,
]);

$verifySsl = $config['verify_ssl'] ?? true;

$ch = curl_init($tokenUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $postData,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/x-www-form-urlencoded',
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => $verifySsl,
    CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error    = curl_error($ch);
curl_close($ch);

if ($error) {
    die("cURL Error: {$error}\n");
}

$data = json_decode($response, true);

if ($httpCode !== 200) {
    $errorDesc = $data['error_description'] ?? $data['error'] ?? $response;
    die("Token Error (HTTP {$httpCode}): {$errorDesc}\n");
}

// Output token and metadata
echo "Access Token:\n";
echo $data['access_token'] . "\n\n";
echo "Expires in: " . ($data['expires_in'] ?? 'N/A') . " seconds\n";
echo "Token type: " . ($data['token_type'] ?? 'N/A') . "\n";

// Return token for programmatic use (when included)
return $data['access_token'] ?? null;
