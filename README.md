# Fabric POC – PHP App Overview

PHP Proof of Concept that queries **Microsoft Fabric Eventhouse** (Workspace Monitoring) via REST API and returns **ItemJobEventLogs** as JSON.

---

## What This App Does

1. **Obtains an OAuth2 access token** from Microsoft Entra ID using a service principal (client credentials).
2. **Calls the Fabric Eventhouse REST API** to run KQL (Kusto Query Language) queries.
3. **Returns failed job events** from `ItemJobEventLogs` in JSON format.

---

## Architecture Flow

```
┌─────────────────┐     ┌──────────────────────────────┐     ┌─────────────────────────┐
│   PHP Script    │────▶│  Microsoft Entra ID (Azure)  │────▶│   Access Token          │
│  (config.php)   │     │  login.microsoftonline.com   │     │   (Bearer JWT)          │
└─────────────────┘     └──────────────────────────────┘     └───────────┬─────────────┘
        │                                                                 │
        │                                                                 ▼
        │     ┌──────────────────────────────────────────────────────────────────┐
        └────▶│  Fabric Eventhouse REST API                                       │
              │  https://{cluster}.kusto.fabric.microsoft.com/v1/rest/query       │
              │  POST { "db": "database-id", "csl": "KQL query" }                 │
              └──────────────────────────────────────────────────────────────────┘
                                        │
                                        ▼
              ┌──────────────────────────────────────────────────────────────────┐
              │  Fabric Workspace Monitoring KQL Database                         │
              │  Table: ItemJobEventLogs (failed pipelines, notebooks, etc.)      │
              └──────────────────────────────────────────────────────────────────┘
                                        │
                                        ▼
              ┌──────────────────────────────────────────────────────────────────┐
              │  JSON Response: { success, count, data: [...] }                   │
              └──────────────────────────────────────────────────────────────────┘
```

---

## File Structure

| File | Purpose |
|------|---------|
| **config.php** | Credentials and Eventhouse settings. Not committed (see `.gitignore`). |
| **config.example.php** | Template for config. Copy to `config.php` and fill in values. |
| **FabricAuth.php** | OAuth2 client credentials flow. Obtains access token from Entra ID. |
| **EventhouseQuery.php** | Runs KQL queries against Fabric Eventhouse via REST API. |
| **get_access_token.php** | CLI script to test token retrieval. Outputs token and expiry. |
| **query_itemjob_eventlogs.php** | Main script. Queries failed jobs and returns JSON. |
| **.gitignore** | Excludes `config.php` so secrets are not committed. |

---

## Authentication Flow

1. **FabricAuth** loads `client_id`, `client_secret`, `tenant_id` from `config.php`.
2. Calls Microsoft Entra ID:
   - **URL:** `https://login.microsoftonline.com/{tenant_id}/oauth2/v2.0/token`
   - **Method:** POST
   - **Body:** `grant_type=client_credentials`, `client_id`, `client_secret`, `scope`
3. **Scopes used:**
   - Power BI: `https://analysis.windows.net/powerbi/api/.default`
   - Eventhouse: `https://kusto.kusto.windows.net/.default`
4. Response contains an access token (JWT), valid for ~1 hour.

---

## Eventhouse Query Flow

1. **EventhouseQuery** is given:
   - Cluster URL (e.g. `https://trd-avkrs82f7c5e6hc843.z2.kusto.fabric.microsoft.com`)
   - Database ID (GUID, e.g. `b85274ee-6fde-447f-a569-5a5f98602580`)
2. Builds a request:
   - **URL:** `{cluster}/v1/rest/query`
   - **Headers:** `Authorization: Bearer {token}`, `Content-Type: application/json`
   - **Body:** `{ "db": "{database-id}", "csl": "KQL query" }`
3. KQL query:
   ```kql
   ItemJobEventLogs
   | where JobStatus == 'Failed'
   | order by Timestamp desc
   ```
4. Kusto returns JSON with `Tables`, `Columns`, `Rows`.
5. **executeToRows()** maps that to an array of associative arrays (column → value).

---

## query_itemjob_eventlogs.php Flow

1. Load config and validate `eventhouse_cluster_url` and `eventhouse_database`.
2. Instantiate `EventhouseQuery` with cluster URL and database ID.
3. Call `executeToRows()` with the KQL query.
4. Return JSON:
   - **Success:** `{ "success": true, "count": N, "data": [ {...}, ... ] }`
   - **Error:** `{ "success": false, "error": "message" }`
5. Sets `Content-Type: application/json`.

---

## Configuration (config.php)

| Key | Description |
|-----|-------------|
| `client_id` | Azure AD App (service principal) Application (client) ID |
| `client_secret` | Client secret for the app |
| `tenant_id` | Azure AD tenant ID |
| `verify_ssl` | `false` for local/WAMP if CA bundle is missing |
| `eventhouse_cluster_url` | Eventhouse cluster (from `print current_cluster_endpoint()` in Fabric) |
| `eventhouse_database` | KQL database ID (GUID) — display name does not work |

---

## Prerequisites

1. **Azure AD App Registration**
   - Create an app registration with a client secret.

2. **Workspace Monitoring**
   - In Fabric workspace: **Settings** → **Monitoring** → enable **Log workspace activity**.
   - This creates the Eventhouse and `ItemJobEventLogs` table.

3. **Service Principal Database Admin**
   - In the workspace monitoring Eventhouse, run:
   ```kql
   .add database admins ('aadapp=YOUR_CLIENT_ID')
   ```

4. **Cluster URL and Database ID**
   - In Fabric Eventhouse: run `print current_cluster_endpoint()` for the cluster URL.
   - Use the KQL database GUID (not the display name) for `eventhouse_database`.

---

## Usage

### Get access token (CLI)

```bash
php get_access_token.php
```

### Query failed jobs (CLI or web)

```bash
php query_itemjob_eventlogs.php
```

Via web (if running under Apache/WAMP):

```
http://localhost/fabric-poc/query_itemjob_eventlogs.php
```

### Example JSON output

```json
{
    "success": true,
    "count": 12,
    "data": [
        {
            "Timestamp": "2026-02-12T11:14:02.6309162Z",
            "ItemId": "c59db1a3-673f-4e8f-839e-c4c1c5c0ab83",
            "ItemKind": "Pipeline",
            "ItemName": "ingestdata",
            "WorkspaceId": "a9db59b5-3499-4554-9208-311a8cc31bcb",
            "WorkspaceName": "A2_SANDBOX",
            "JobStatus": "Failed",
            "DurationMs": 60671,
            ...
        }
    ]
}
```

## Requirements

- **PHP 7.3+** (no Composer)
- **cURL** enabled
- **json** extension
- **config.php** with valid credentials and Eventhouse settings
