@domain @cdn_configuration
Feature: Configuring the bundle
  The `cors_cdn` configuration has a section per provider; credentials default to environment variables. Which
  provider purges is chosen by Pimcore's CDN_PROVIDER, an empty one purges nothing (there is no switch of the bundle
  itself). Providers that need an SDK (google/auth, aws/aws-sdk-php) are registered only when it is installed; both
  are installed in the test app.

  Scenario: The defaults
    When the bundle loads the configuration:
      """
      cors_cdn: ~
      """
    Then the parameters were:
      | cloudflare.zone_id                      | '%env(CLOUDFLARE_ZONE_ID)%'               |
      | cloudflare.api_token                    | '%env(CLOUDFLARE_API_TOKEN)%'             |
      | cloudflare.api_base_url                 | https://api.cloudflare.com/client/v4      |
      | google.project                          | '%env(GOOGLE_CLOUD_PROJECT)%'             |
      | google.url_map                          | '%env(GOOGLE_CDN_URL_MAP)%'               |
      | google.api_base_url                     | https://compute.googleapis.com/compute/v1 |
      | google.max_tags_per_request             | 100                                       |
      | aws.distribution_id                     | '%env(AWS_CLOUDFRONT_DISTRIBUTION_ID)%'   |
      | aws.region                              | us-east-1                                 |
      | aws.tag_invalidation                    | true                                      |
      | azure.resource_id                       | '%env(AZURE_FRONTDOOR_RESOURCE_ID)%'      |
      | azure.tenant_id                         | '%env(AZURE_TENANT_ID)%'                  |
      | azure.client_id                         | '%env(AZURE_CLIENT_ID)%'                  |
      | azure.client_secret                     | '%env(AZURE_CLIENT_SECRET)%'              |
      | azure.api_version                       | '2024-02-01'                              |
      | azure.management_base_url               | https://management.azure.com              |
      | azure.login_base_url                    | https://login.microsoftonline.com         |
      | chain.providers                         | []                                        |
      | path_only_purge.unmappable_tag_strategy | skip                                      |

  Scenario: The bundle registers its purge clients next to Pimcore's
    Given the bundle is configured with:
      """
      cors_cdn: ~
      """
    Then the purge clients of the providers "null, fastly, cloudflare, google, aws, azure, chain" were registered

  Scenario: A chain cannot contain itself
    When the bundle loads the configuration:
      """
      cors_cdn:
          chain:
              providers: [cloudflare, chain]
      """
    Then the configuration was refused with the message 'Invalid configuration for path "cors_cdn.chain.providers.1": The chain provider cannot contain itself.'

  Scenario: An unknown strategy for tags without a path is refused
    When the bundle loads the configuration:
      """
      cors_cdn:
          path_only_purge:
              unmappable_tag_strategy: everything
      """
    Then the configuration was refused with the message 'The value "everything" is not allowed for path "cors_cdn.path_only_purge.unmappable_tag_strategy". Permissible values: "skip", "purge_all".'

  Scenario: Google needs at least one tag per request
    When the bundle loads the configuration:
      """
      cors_cdn:
          google:
              max_tags_per_request: 0
      """
    Then the configuration was refused with the message 'The value 0 is too small for path "cors_cdn.google.max_tags_per_request". Should be greater than or equal to 1'

  Scenario: tag_invalidation of CloudFront is a boolean
    When the bundle loads the configuration:
      """
      cors_cdn:
          aws:
              tag_invalidation: "yes"
      """
    Then the configuration was refused with a message starting with 'Invalid type for path "cors_cdn.aws.tag_invalidation". Expected "bool", but got "string".'

  Scenario: A provider the bundle does not know is refused
    When the bundle loads the configuration:
      """
      cors_cdn:
          akamai:
              api_token: token
      """
    Then the configuration was refused with the message 'Unrecognized option "akamai" under "cors_cdn". Available options are "aws", "azure", "chain", "cloudflare", "google", "path_only_purge".'

  @wip
  Scenario: An unquoted date as API version of Front Door is refused
    Suspected bug: azure.api_version is a scalar node. YAML reads an unquoted date (api_version: 2025-06-01) as a Unix
    timestamp, which the node accepts; the purges then go to "...purge?api-version=1748736000", which Azure refuses.
    The documented form of the value is a date, so expected here: a refusal that asks for a string.

    When the bundle loads the configuration:
      """
      cors_cdn:
          azure:
              api_version: 2025-06-01
      """
    Then the configuration was refused with the message 'Invalid type for path "cors_cdn.azure.api_version". Expected "string", but got "int".'

  Scenario: Without a zone id the Cloudflare client cannot be created
    Given the CDN provider is "cloudflare"
    And the environment variables are:
      | CLOUDFLARE_API_TOKEN | token-behat |
    And the environment variable CLOUDFLARE_ZONE_ID is not set
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message 'Environment variable not found: "CLOUDFLARE_ZONE_ID".'
    And no request went to any CDN API

  @wip
  Scenario: An empty zone id is refused before anything is sent
    Suspected bug: the credentials are not validated. The app's .env declares CLOUDFLARE_ZONE_ID= (empty), which the
    client accepts: it purges https://api.cloudflare.com/client/v4/zones//purge_cache and only learns from Cloudflare's
    error status (retried five times by Messenger) that something is missing. Expected here: a failure that names the
    missing variable, without a request. The other providers behave alike (empty project, distribution id, resource id,
    tenant).

    Given the CDN provider is "cloudflare"
    And the environment variables are:
      | CLOUDFLARE_ZONE_ID   |             |
      | CLOUDFLARE_API_TOKEN | token-behat |
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "CLOUDFLARE_ZONE_ID"
    And no request went to any CDN API
