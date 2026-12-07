@domain @cdn_purge_triggers
Feature: What Pimcore purges when elements change
  Pimcore decides when to purge (its CdnPurgeListener queues purge messages to the transport pimcore_cdn_purge), the
  bundle's client sends them. Only assets and thumbnail configurations are purged: their thumbnails and originals are
  what the CDN caches. Documents and data objects are not purged. A failing CDN never fails saving an element: the
  purge runs later, in the worker of the queue.

  The scenarios save real elements and purge through Cloudflare. The asset tags are "asset-<id>" (every thumbnail of
  the asset) and "asset-path-<xxh3 hash of the web path>" (the original); with a CDN base URL the original is also
  purged by its URL, since it is served from disk without any cache tag.

  Background:
    Given the CDN provider is "cloudflare"
    And the environment variables are:
      | CLOUDFLARE_ZONE_ID   | zone-behat  |
      | CLOUDFLARE_API_TOKEN | token-behat |
    And the CDN base URL is "https://cdn.example.com"

  Scenario: Uploading a new asset purges nothing, there is nothing cached of it yet
    Given there is a text asset "/cdn/readme.txt"
    Then the CDN purge queue is empty

  Scenario: Saving an asset purges its thumbnails and its original
    Given there is a text asset "/cdn/readme.txt"
    When I save the asset "/cdn/readme.txt"
    Then the CDN purge queue holds 2 messages
    And no request went to any CDN API
    When the CDN purge queue is consumed
    Then Cloudflare received 2 requests
    And request 1 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn/readme.txt}", "{path-tag:/var/assets/cdn/readme.txt}"]}
      """
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/readme.txt"]}
      """

  Scenario: Without a CDN base URL the original is purged by its tag only
    Given the CDN base URL is ""
    And there is a text asset "/cdn/readme.txt"
    When I save the asset "/cdn/readme.txt"
    And the CDN purge queue is consumed
    Then the request to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn/readme.txt}", "{path-tag:/var/assets/cdn/readme.txt}"]}
      """

  Scenario: The URL of an original is purged URL-encoded, as browsers request it
    Given there is a text asset "/Car Images/Übersicht 2026.txt"
    When I save the asset "/Car Images/Übersicht 2026.txt"
    And the CDN purge queue is consumed
    Then request 1 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/Car Images/Übersicht 2026.txt}", "{path-tag:/var/assets/Car Images/Übersicht 2026.txt}"]}
      """
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/Car%20Images/%C3%9Cbersicht%202026.txt"]}
      """

  Scenario: Saving only a new version leaves the published asset and the CDN alone
    Given there is a text asset "/cdn/readme.txt"
    When I save only a new version of the asset "/cdn/readme.txt"
    Then the CDN purge queue is empty

  Scenario: Renaming an asset purges its original under the old and the new path
    Given there is a text asset "/cdn/readme.txt"
    When I rename the asset "/cdn/readme.txt" to "notes.txt"
    And the CDN purge queue is consumed
    Then Cloudflare received 3 requests
    And request 1 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn/readme.txt}", "{path-tag:/var/assets/cdn/notes.txt}", "{path-tag:/var/assets/cdn/readme.txt}"]}
      """
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/notes.txt"]}
      """
    And request 3 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/readme.txt"]}
      """

  Scenario: Renaming a folder purges every asset below it under its old path
    Given there is a text asset "/cdn/a.txt"
    And there is a text asset "/cdn/b.txt"
    When I rename the asset "/cdn" to "media"
    And the CDN purge queue is consumed
    Then Cloudflare received 6 requests
    And request 1 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn/a.txt}", "{path-tag:/var/assets/cdn/a.txt}", "asset-{asset-id:/cdn/b.txt}", "{path-tag:/var/assets/cdn/b.txt}"]}
      """
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/a.txt"]}
      """
    And request 3 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/b.txt"]}
      """
    And request 4 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn}", "{path-tag:/var/assets/media}", "{path-tag:/var/assets/cdn}"]}
      """

  Scenario: Deleting an asset purges its thumbnails and its original
    Given there is a text asset "/cdn/readme.txt"
    When I delete the asset "/cdn/readme.txt"
    And the CDN purge queue is consumed
    Then Cloudflare received 2 requests
    And request 1 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["asset-{asset-id:/cdn/readme.txt}", "{path-tag:/var/assets/cdn/readme.txt}"]}
      """
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"files": ["https://cdn.example.com/var/assets/cdn/readme.txt"]}
      """

  Scenario Outline: Changing a thumbnail configuration purges every thumbnail made with it
    Given there is an <type> thumbnail configuration "teaser"
    And the CDN purge queue is consumed
    When I <action> the <type> thumbnail configuration "teaser"
    And the CDN purge queue is consumed
    Then Cloudflare received 2 requests
    And request 2 to Cloudflare was "POST https://api.cloudflare.com/client/v4/zones/zone-behat/purge_cache"
    And its JSON body was:
      """
      {"tags": ["thumb-teaser"]}
      """

    Examples:
      | type  | action |
      | image | save   |
      | image | delete |
      | video | save   |
      | video | delete |

  Scenario: Documents are not purged
    Given there is a document-page at path "/" with key "about"
    When I save the document "/about"
    And I unpublish the document "/about"
    And I publish the document "/about"
    And I delete the document "/about"
    Then the CDN purge queue is empty

  Scenario: Data objects are not purged
    Given there is a pimcore class "Product"
    And there is an instance of behat-class "Product" with key "shirt"
    And there is a data object folder "/catalog"
    When I save the data object "/shirt"
    And I unpublish the data object "/shirt"
    And I publish the data object "/shirt"
    And I delete the data object "/shirt"
    And I save the data object "/catalog"
    And I delete the data object "/catalog"
    Then the CDN purge queue is empty

  Scenario: Without a CDN provider nothing is queued
    Given no CDN provider is selected
    And there is a text asset "/cdn/readme.txt"
    When I save the asset "/cdn/readme.txt"
    And I delete the asset "/cdn/readme.txt"
    Then the CDN purge queue is empty

  Scenario: An unknown CDN provider purges nothing, Pimcore warns and falls back to its null client
    Given the CDN provider is "akamai"
    And there is a text asset "/cdn/readme.txt"
    When I save the asset "/cdn/readme.txt"
    And the CDN purge queue is consumed
    Then no request went to any CDN API
    And the warning 'CDN provider "akamai" is not registered, falling back to NullPurgeClient.' was logged
    And the failed CDN purge queue holds 0 messages

  Scenario: A CDN that is down does not keep an asset from being saved
    Given Cloudflare answers every request with status 503
    And there is a text asset "/cdn/readme.txt"
    When I save the asset "/cdn/readme.txt"
    And I rename the asset "/cdn/readme.txt" to "notes.txt"
    Then the asset "/cdn/notes.txt" exists
    And no request went to any CDN API
    When the CDN purge queue is consumed
    Then the CDN purge queue is empty
    And the failed CDN purge queue holds 5 messages

  Scenario: A CDN that does not answer does not keep an asset from being deleted
    Given the next 100 requests to Cloudflare time out
    And there is a text asset "/cdn/readme.txt"
    When I delete the asset "/cdn/readme.txt"
    And the CDN purge queue is consumed
    Then the failed CDN purge queue holds 2 messages
    And Cloudflare received 12 requests
