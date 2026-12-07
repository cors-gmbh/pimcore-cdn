@domain @cdn_cloudflare
Feature: Purging Cloudflare
  With CDN_PROVIDER=cloudflare Pimcore's purges go to Cloudflare's purge_cache endpoint of the zone: tags as "tags",
  at most 100 per request, URLs as "files". Every failure is re-thrown, so that Messenger retries the purge.

  Background:
    Given the CDN provider is "cloudflare"
    And the environment variables are:
      | CLOUDFLARE_ZONE_ID   | zone-behat  |
      | CLOUDFLARE_API_TOKEN | token-behat |

  Scenario: A tag is purged with the API token of the zone
    When the CDN purges the single tag "asset-42"
    Then the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its header "Authorization" was "Bearer token-behat"
    And its header "Accept" was "application/json"
    And its header "Content-Type" was "application/json"
    And its JSON body was:
      """
      {"tags": ["asset-42"]}
      """

  Scenario: Several tags go out in one request, each once
    When the CDN purges the tags "asset-42", "thumb-teaser", "asset-42-thumb-teaser" and "asset-42"
    Then the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-42", "thumb-teaser", "asset-42-thumb-teaser"]}
      """

  Scenario Outline: Cloudflare takes at most 100 tags per request
    When the CDN purges <count> numbered tags "tag-{n}"
    Then the purge requests to Cloudflare carried the <count> items "tag-{n}" in batches of <batches>

    Examples:
      | count | batches         |
      | 100   | 100             |
      | 101   | 100 and 1       |
      | 250   | 100, 100 and 50 |

  Scenario: A URL is purged as a file
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo%20v2.png?width=300"
    Then the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its header "Authorization" was "Bearer token-behat"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/logo%20v2.png?width=300"]}
      """

  Scenario: A tag with whitespace is refused before anything is sent
    Cloudflare would read it as two tags and purge objects of an unrelated tag.

    When the CDN tries to purge the tags "asset-42" and "asset 43"
    Then the purge failed with the message 'Cache tag "asset 43" must not contain whitespace.'
    And no request went to any CDN API

  Scenario: Cloudflare rejects the purge in its answer
    Given Cloudflare answers the next request with status 200 and the body:
      """
      {"success": false, "errors": [{"code": 7003, "message": "Could not route to /zones/zone-behat/purge_cache"}, {"code": 10000, "message": "Authentication error"}], "messages": [], "result": null}
      """
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message "Cloudflare purge rejected: Could not route to /zones/zone-behat/purge_cache (7003); Authentication error (10000)"
    And the error "Cloudflare purge rejected. Errors: Could not route to /zones/zone-behat/purge_cache (7003); Authentication error (10000)" was logged

  Scenario: An answer without a body counts as success
    Given Cloudflare answers the next request with status 200
    When the CDN tries to purge the tags "asset-42"
    Then the purge succeeded

  Scenario Outline: An error status of Cloudflare fails the purge
    Given Cloudflare answers the next request with status <status>
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message "Cloudflare purge request failed with HTTP <status> for POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And the error "Cloudflare purge request failed. Method: POST, URL: https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache, Status: <status>" was logged

    Examples:
      | status |
      | 400    |
      | 403    |
      | 429    |
      | 500    |
      | 503    |

  Scenario: A timeout fails the purge
    Given the next request to Cloudflare times out
    When the CDN tries to purge the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    Then the purge failed with a message containing "cURL error 28: Operation timed out"
    And the error "Cloudflare purge request threw an exception. Method: POST, URL: https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache, Error: cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received" was logged

  Scenario: A failing batch stops the purge, the batches after it are not sent
    The whole purge is retried by Messenger, so the batches before it are sent again then.

    Given Cloudflare answers the next request with status 200
    And Cloudflare answers the next request with status 503
    When the CDN tries to purge 250 numbered tags "tag-{n}"
    Then the purge failed with a message containing "HTTP 503"
    And the purge requests to Cloudflare carried the 200 items "tag-{n}" in batches of 100 and 100

  Scenario: A failed purge from the queue is retried until Cloudflare takes it
    Given Cloudflare answers the next 2 requests with status 503
    When Pimcore queues a purge of the tags "asset-42" and "asset-path-0123456789abcdef"
    And the CDN purge queue is consumed
    Then Cloudflare received 3 requests
    And request 3 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-42", "asset-path-0123456789abcdef"]}
      """
    And the CDN purge queue is empty
    And the failed CDN purge queue holds 0 messages

  Scenario: A purge Cloudflare keeps refusing ends in the failure queue after Pimcore's 5 retries
    Given Cloudflare answers every request with status 429
    When Pimcore queues a purge of the URL "https://cdn.example.com/var/assets/cdn/logo.png"
    And the CDN purge queue is consumed
    Then Cloudflare received 6 requests
    And the CDN purge queue is empty
    And the failed CDN purge queue holds 1 message

  Scenario: The configuration takes precedence over the environment variables
    Given the bundle is configured with:
      """
      cors_cdn:
          cloudflare:
              zone_id: zone-from-config
              api_token: token-from-config
              api_base_url: https://api.cloudflare.com/client/v4/
      """
    When the CDN purges the single tag "asset-42"
    Then the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-from-config/purge_cache"
    And its header "Authorization" was "Bearer token-from-config"
