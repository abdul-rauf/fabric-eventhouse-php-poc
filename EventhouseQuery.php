<?php
/**
 * Microsoft Fabric Eventhouse - KQL Query via REST API
 * Execute Kusto Query Language (KQL) against Fabric Eventhouse / KQL Database.
 */

require_once __DIR__ . '/FabricAuth.php';

class EventhouseQuery
{
    /** @var string */
    private $clusterUrl;
    /** @var string */
    private $database;
    /** @var FabricAuth */
    private $auth;
    /** @var bool */
    private $verifySsl;

    /**
     * @param string $clusterUrl Full cluster URL (e.g. https://xxx.z1.kusto.fabric.microsoft.com)
     * @param string $database   KQL database name
     * @param FabricAuth|null $auth Auth instance (uses Kusto scope if null, loads from config)
     */
    public function __construct($clusterUrl, $database, FabricAuth $auth = null)
    {
        $this->clusterUrl = rtrim($clusterUrl, '/');
        $this->database   = $database;
        $this->verifySsl  = true;

        if ($auth !== null) {
            $this->auth = $auth;
        } else {
            $config = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
            // Fabric kusto.fabric.microsoft.com uses kusto.kusto.windows.net scope
            $config['scope'] = $config['eventhouse_scope'] ?? FabricAuth::SCOPE_KUSTO_FABRIC;
            $this->auth = new FabricAuth($config);
        }

        $config = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
        $this->verifySsl = $config['verify_ssl'] ?? true;
    }

    /**
     * Execute a KQL query and return raw JSON response.
     *
     * @param string $query KQL query (e.g. "ItemJobEventLogs | where JobStatus == 'Failed' | take 10")
     * @return array Decoded JSON with Tables, Columns, Rows
     * @throws RuntimeException on failure
     */
    public function execute($query)
    {
        $url = $this->clusterUrl . '/v1/rest/query';

        $body = json_encode([
            'db'  => $this->database,
            'csl' => $query,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Authorization: ' . $this->auth->getAuthorizationHeader(),
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new RuntimeException("cURL Error: {$error}");
        }

        $data = json_decode($response, true);

        if ($httpCode >= 400) {
            $message = isset($data['error']['@message']) ? $data['error']['@message'] : $response;
            throw new RuntimeException("Query Error (HTTP {$httpCode}): {$message}");
        }

        return $data;
    }

    /**
     * Execute query and return results as associative array of rows.
     *
     * @param string $query KQL query
     * @return array Array of associative arrays (column => value)
     */
    public function executeToRows($query)
    {
        $result = $this->execute($query);

        if (empty($result['Tables'][0])) {
            return [];
        }

        $table   = $result['Tables'][0];
        $columns = array_column($table['Columns'], 'ColumnName');
        $rows    = [];

        foreach ($table['Rows'] as $row) {
            $rows[] = array_combine($columns, $row);
        }

        return $rows;
    }
}
