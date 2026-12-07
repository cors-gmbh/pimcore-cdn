@domain @cdn_azure
Feature: Purging Azure Front Door
  With CDN_PROVIDER=azure Pimcore's purges go to the purge action of the Front Door endpoint (Azure Resource Manager),
  with a token of the app registration from Entra ID (client credentials), which the client keeps until a minute
  before it expires. Front Door purges by path only: tags are mapped to the paths of the thumbnails
  (TagToPathMapper), at most 100 paths per request; a URL is purged as its path on its domain.

  Background:
    Given the CDN provider is "azure"
    And the environment variables are:
      | AZURE_FRONTDOOR_RESOURCE_ID | /subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat |
      | AZURE_TENANT_ID             | tenant-behat                                                                                                                |
      | AZURE_CLIENT_ID             | client-behat                                                                                                                |
      | AZURE_CLIENT_SECRET         | secret-behat                                                                                                                |

  Scenario: A URL is purged as its path on its domain, with a token of the app registration
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo%20v2.png?width=300"
    Then the requests went out in this order:
      | api              | request                                                                                                                                                                                   |
      | Entra ID         | POST https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token                                                                                                                     |
      | Azure Front Door | POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01 |
    And the request to Entra ID was "POST https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token"
    And its form fields were:
      | grant_type    | client_credentials                    |
      | client_id     | client-behat                          |
      | client_secret | secret-behat                          |
      | scope         | https://management.azure.com/.default |
    And the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its header "Authorization" was "Bearer azure-access-token-1"
    And its header "Accept" was "application/json"
    And its JSON body was:
      """
      {"contentPaths": ["/var/assets/cdn/logo%20v2.png"], "domains": ["cdn.example.com"]}
      """

  Scenario: The tags of an asset are purged as the paths of its thumbnails
    Given there is an image asset "/cdn/logo.png"
    When the CDN purges the tags "asset-{asset-id:/cdn/logo.png}" and "asset-{asset-id:/cdn/logo.png}-thumb-teaser"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": [
        "/cdn/{asset-id:/cdn/logo.png}/*",
        "/cdn/{asset-id:/cdn/logo.png}/image-thumb__{asset-id:/cdn/logo.png}__teaser/*",
        "/cdn/{asset-id:/cdn/logo.png}/video-thumb__{asset-id:/cdn/logo.png}__teaser/*"
      ]}
      """

  Scenario: Front Door gets at most 100 paths per request
    Given there is an image asset "/cdn/logo.png"
    When the CDN purges 51 numbered tags "asset-{asset-id:/cdn/logo.png}-thumb-t{n}"
    Then Azure Front Door received 2 requests
    And request 2 to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": [
        "/cdn/{asset-id:/cdn/logo.png}/image-thumb__{asset-id:/cdn/logo.png}__t51/*",
        "/cdn/{asset-id:/cdn/logo.png}/video-thumb__{asset-id:/cdn/logo.png}__t51/*"
      ]}
      """
    And Entra ID received 1 request

  Scenario: Tags that are no path are skipped with a warning, nothing is sent for them
    When the CDN purges the tags "thumb-teaser" and "asset-path-0123456789abcdef"
    Then no request went to any CDN API
    And the warning "CDN tags thumb-teaser, asset-path-0123456789abcdef cannot be mapped to paths and were skipped." was logged

  Scenario: The token is used until a minute before it expires
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/a.png"
    And the CDN purges the URL "https://cdn.example.com/var/assets/cdn/b.png"
    Then Entra ID received 1 request
    And Azure Front Door received 2 requests
    And request 2 to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its header "Authorization" was "Bearer azure-access-token-1"

  Scenario: A token that expires within a minute is fetched anew for the next purge
    Given Entra ID answers the next request with status 200 and the body:
      """
      {"token_type": "Bearer", "expires_in": 60, "access_token": "short-lived-token"}
      """
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/a.png"
    And the CDN purges the URL "https://cdn.example.com/var/assets/cdn/b.png"
    Then Entra ID received 2 requests
    And request 1 to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its header "Authorization" was "Bearer short-lived-token"
    And request 2 to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its header "Authorization" was "Bearer azure-access-token-1"

  Scenario: Entra ID refusing the app registration fails the purge before Front Door is asked
    Given Entra ID answers the next request with status 401 and the body:
      """
      {"error": "invalid_client", "error_description": "AADSTS7000215: Invalid client secret provided."}
      """
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with the message "Azure Front Door purge request failed with HTTP 401 for POST https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token"
    And no request went to Azure Front Door
    And the error "Azure Front Door purge request failed. Method: POST, URL: https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token, Status: 401" was logged

  Scenario: An answer of Entra ID without an access token fails the purge
    Given Entra ID answers the next request with status 200 and the body:
      """
      {"token_type": "Bearer", "expires_in": 3599}
      """
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with the message "Azure Front Door purge: token endpoint returned no access_token."
    And no request went to Azure Front Door

  Scenario Outline: An error status of Front Door fails the purge
    Given Azure Front Door answers the next request with status <status>
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with the message "Azure Front Door purge request failed with HTTP <status> for POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"

    Examples:
      | status |
      | 400    |
      | 403    |
      | 429    |
      | 500    |

  Scenario: A timeout of Front Door fails the purge
    Given the next request to Azure Front Door times out
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with a message containing "cURL error 28: Operation timed out"

  Scenario: A purge from the queue is retried with the token the client already has
    Given Azure Front Door answers the next request with status 500
    When Pimcore queues a purge of the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    And the CDN purge queue is consumed
    Then Azure Front Door received 2 requests
    And Entra ID received 1 request
    And the failed CDN purge queue holds 0 messages

  Scenario: The configuration takes precedence over the environment variables
    Given the bundle is configured with:
      """
      cors_cdn:
          azure:
              resource_id: /subscriptions/sub-config/resourceGroups/rg/providers/Microsoft.Cdn/profiles/p/afdEndpoints/e
              tenant_id: tenant-config
              api_version: '2025-06-01'
      """
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the requests went out in this order:
      | api              | request                                                                                                                                                     |
      | Entra ID         | POST https://login.microsoftonline.com/tenant-config/oauth2/v2.0/token                                                                                      |
      | Azure Front Door | POST https://management.azure.com/subscriptions/sub-config/resourceGroups/rg/providers/Microsoft.Cdn/profiles/p/afdEndpoints/e/purge?api-version=2025-06-01 |
