@domain @cdn_chain
Feature: Purging a chain of CDNs
  With CDN_PROVIDER=chain every purge goes to each provider of cors_cdn.chain.providers, in their order (the layer
  closest to the origin first). A failing provider does not keep the others from purging; the first failure is
  re-thrown after all of them ran, so that Messenger retries the purge.

  Background:
    Given the CDN provider is "chain"
    And the environment variables are:
      | CLOUDFLARE_ZONE_ID          | zone-behat                                                                                                                  |
      | CLOUDFLARE_API_TOKEN        | token-behat                                                                                                                 |
      | AZURE_FRONTDOOR_RESOURCE_ID | /subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat |
      | AZURE_TENANT_ID             | tenant-behat                                                                                                                |
      | AZURE_CLIENT_ID             | client-behat                                                                                                                |
      | AZURE_CLIENT_SECRET         | secret-behat                                                                                                                |
      | FASTLY_API_TOKEN            | fastly-token-behat                                                                                                          |
      | FASTLY_API_SERVICE          | fastly-service-behat                                                                                                        |
      | FASTLY_API_BASE_URL         | https://api.fastly.com                                                                                                      |

  Scenario: Every provider purges, in the order of the configuration
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [azure, cloudflare]
      """
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the requests went out in this order:
      | api              | request                                                                                                                                                                                   |
      | Entra ID         | POST https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token                                                                                                                     |
      | Azure Front Door | POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01 |
      | Cloudflare       | POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache                                                                                                                    |
    And the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/logo.png"]}
      """

  Scenario: The tags reach each provider in the form it purges
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [fastly, cloudflare]
      """
    When the CDN purges the tags "asset-42" and "thumb-teaser"
    Then the requests went out in this order:
      | api        | request                                                                |
      | Fastly     | POST https://api.fastly.com/service/fastly-service-behat/purge         |
      | Cloudflare | POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache |
    And the request to Fastly was "POST https://api.fastly.com/service/fastly-service-behat/purge"
    And its header "Surrogate-Key" was "asset-42 thumb-teaser"
    And its header "Fastly-Key" was "fastly-token-behat"
    And the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-42", "thumb-teaser"]}
      """

  Scenario: A failing provider does not keep the next one from purging
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [azure, cloudflare]
      """
    And Azure Front Door answers the next request with status 500
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with the message "Azure Front Door purge request failed with HTTP 500 for POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And Cloudflare received 1 request
    And the error "CDN chain: purge on provider azure failed: Azure Front Door purge request failed with HTTP 500 for POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01" was logged

  Scenario: With every provider failing, the first failure is the one re-thrown
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [cloudflare, azure]
      """
    And Cloudflare answers the next request with status 503
    And Entra ID answers the next request with status 401
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with the message "Cloudflare purge request failed with HTTP 503 for POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And the error "CDN chain: purge on provider cloudflare failed: Cloudflare purge request failed with HTTP 503 for POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache" was logged
    And the error "CDN chain: purge on provider azure failed: Azure Front Door purge request failed with HTTP 401 for POST https://login.microsoftonline.com/tenant-behat/oauth2/v2.0/token" was logged

  Scenario: A purge retried from the queue goes to every provider again, also to those that succeeded
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [cloudflare, azure]
      """
    And Azure Front Door answers the next request with status 500
    When Pimcore queues a purge of the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    And the CDN purge queue is consumed
    Then Cloudflare received 2 requests
    And Azure Front Door received 2 requests
    And the failed CDN purge queue holds 0 messages

  Scenario: Without providers every purge fails
    The app's own configuration has no providers.

    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message 'CDN_PROVIDER is "chain" but cors_cdn.chain.providers is empty.'
    And no request went to any CDN API

  Scenario: A provider that is not registered fails the purge, the providers before it have purged
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: [cloudflare, akamai, azure]
      """
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message 'CDN chain provider "akamai" is not a registered purge client.'
    And Cloudflare received 1 request
    And no request went to Azure Front Door

  Scenario: Pimcore's null client is a provider of the chain like any other
    Given the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: ["null", cloudflare]
      """
    When the CDN purges the single tag "asset-42"
    Then Cloudflare received 1 request
