<?php
/**
 * Microsoft Fabric / Power BI - OAuth2 Access Token Helper
 * Reusable class for obtaining access tokens in your PHP application.
 */

class FabricAuth
{
    /** @var string */
    private $clientId;
    /** @var string */
    private $clientSecret;
    /** @var string */
    private $tenantId;
    /** @var string */
    private $scope;
    /** @var bool */
    private $verifySsl = true;

    /** Scope for Power BI API */
    const SCOPE_POWERBI = 'https://analysis.windows.net/powerbi/api/.default';
    /** Scope for Azure Kusto (api.kusto) */
    const SCOPE_KUSTO  = 'https://api.kusto.windows.net/.default';
    /** Scope for Fabric Kusto (from cluster auth metadata - kusto.kusto) */
    const SCOPE_KUSTO_FABRIC = 'https://kusto.kusto.windows.net/.default';

    public function __construct(array $config = [])
    {
        if (!empty($config)) {
            $this->clientId     = $config['client_id'] ?? '';
            $this->clientSecret = $config['client_secret'] ?? '';
            $this->tenantId     = $config['tenant_id'] ?? '';
            $this->scope        = $config['scope'] ?? self::SCOPE_POWERBI;
            $this->verifySsl    = $config['verify_ssl'] ?? true;
        } else {
            $configFile = __DIR__ . '/config.php';
            $config     = file_exists($configFile) ? require $configFile : [];
            $this->clientId     = $config['client_id'] ?? getenv('PBI_CLIENT_ID') ?? '';
            $this->clientSecret = $config['client_secret'] ?? getenv('PBI_CLIENT_SECRET') ?? '';
            $this->tenantId     = $config['tenant_id'] ?? getenv('PBI_TENANT_ID') ?? '';
            $this->scope        = $config['scope'] ?? self::SCOPE_POWERBI;
            $this->verifySsl    = $config['verify_ssl'] ?? true;
        }

        if (empty($this->clientId) || empty($this->clientSecret) || empty($this->tenantId)) {
            throw new InvalidArgumentException('Missing client_id, client_secret, or tenant_id');
        }
    }

    /**
     * Get OAuth2 access token using client credentials flow.
     *
     * @return string Access token
     * @throws RuntimeException on failure
     */
    public function getAccessToken(): string
    {
        $tokenUrl = "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token";

        $postData = http_build_query([
            'grant_type'    => 'client_credentials',
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope'         => $this->scope,
        ]);

        $ch = curl_init($tokenUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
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

        if ($httpCode !== 200) {
            $errorDesc = $data['error_description'] ?? $data['error'] ?? $response;
            throw new RuntimeException("Token Error (HTTP {$httpCode}): {$errorDesc}");
        }

        return $data['access_token'];
    }

    /**
     * Get authorization header value for API requests.
     */
    public function getAuthorizationHeader(): string
    {
        return 'Bearer ' . $this->getAccessToken();
    }
}
