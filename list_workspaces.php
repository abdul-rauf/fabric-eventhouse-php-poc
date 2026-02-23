<?php
/**
 * List Microsoft Fabric / Power BI Workspaces
 *
 * Returns all workspaces (names and IDs) the service principal can access.
 * Uses the Fabric Core API: GET https://api.fabric.microsoft.com/v1/workspaces
 *
 * Prerequisites:
 * - config.php with client_id, client_secret, tenant_id
 * - Service principal must have Workspace.Read.All or Workspace.ReadWrite.All (Power BI API)
 * - Service principal must be added as member/admin of workspaces you want to list
 *   (or use admin endpoint with Tenant.Read.All if you need all tenant workspaces)
 */

require_once __DIR__ . '/FabricAuth.php';

$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'config.php not found. Copy config.example.php to config.php and set credentials.',
    ], JSON_PRETTY_PRINT);
    exit;
}

$config = require $configFile;

try {
    $auth = new FabricAuth($config);
    $token = $auth->getAccessToken();

    $allWorkspaces = [];

    // Try Fabric Core API first, fall back to Power BI groups API
    $useFabric = true;
    $url = 'https://api.fabric.microsoft.com/v1/workspaces';

    do {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => $config['verify_ssl'] ?? true,
            CURLOPT_SSL_VERIFYHOST => ($config['verify_ssl'] ?? true) ? 2 : 0,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new RuntimeException("cURL Error: {$error}");
        }

        $data = json_decode($response, true) ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        // Fallback to Power BI groups API if Fabric API returns 401/403
        if ($httpCode === 401 || $httpCode === 403) {
            if ($useFabric) {
                $useFabric = false;
                $allWorkspaces = [];
                $url = 'https://api.powerbi.com/v1.0/myorg/groups';
                continue;
            }
        }

        if ($httpCode !== 200) {
            $errObj = $data['error'] ?? [];
            $msg = is_array($errObj) ? ($errObj['message'] ?? $errObj['msg'] ?? null) : null;
            if ($msg === null) {
                $msg = $data['message'] ?? $data['errorCode'] ?? (is_string($data['error'] ?? null) ? $data['error'] : null);
            }
            $code = is_array($errObj) ? ($errObj['code'] ?? null) : null;
            if ($msg === null || $msg === '') {
                $raw = is_string($response) && $response !== '' ? $response : (is_array($data) ? json_encode($data) : '');
                $msg = $raw ? (strlen($raw) > 400 ? substr($raw, 0, 400) . '...' : $raw) : "No response body";
            }
            $prefix = "HTTP {$httpCode}";
            if ($code) {
                $prefix .= " [{$code}]";
            }
            throw new RuntimeException("API Error: {$prefix} - {$msg}");
        }

        $workspaces = $data['value'] ?? [];
        foreach ($workspaces as $ws) {
            $allWorkspaces[] = [
                'id'          => $ws['id'] ?? '',
                'displayName' => $ws['displayName'] ?? $ws['name'] ?? '',
                'description' => $ws['description'] ?? '',
                'type'        => $ws['type'] ?? '',
            ];
        }

        // Handle pagination (Fabric uses continuationUri, Power BI uses @odata.nextLink)
        if ($useFabric) {
            $url = $data['continuationUri'] ?? null;
        } else {
            $url = $data['@odata.nextLink'] ?? null;
        }

    } while ($url);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'count'   => count($allWorkspaces),
        'workspaces' => $allWorkspaces,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_PRETTY_PRINT);
}
