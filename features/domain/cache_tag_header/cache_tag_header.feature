@domain @cdn_cache_tag_header
Feature: The Cache-Tag header of the responses
  Pimcore tags the responses of thumbnails and originals for the CDN: Surrogate-Key and Cache-Tag, the tags separated
  by spaces. Cloudflare, Google Cloud CDN and CloudFront read Cache-Tag as a comma-separated list, so with one of them
  as CDN_PROVIDER (or in the chain) the bundle rewrites Cache-Tag of every response to commas. Surrogate-Key (Fastly)
  stays as it is. The requests are handled by the kernel of the test app, as the CDN sends them to the origin.

  Scenario Outline: The separator of Cache-Tag on a thumbnail follows the CDN provider
    Given the CDN provider is "<provider>"
    And there is an image thumbnail configuration "teaser"
    And there is an image asset "/cdn/logo.png"
    When I request the thumbnail "teaser" of the image "/cdn/logo.png"
    Then the response status was 200
    And the response header "Cache-Tag" was "<cache tag>"
    And the response header "Surrogate-Key" was "asset-{asset-id:/cdn/logo.png} thumb-teaser asset-{asset-id:/cdn/logo.png}-thumb-teaser"

    Examples:
      | provider   | cache tag                                                                               |
      | cloudflare | asset-{asset-id:/cdn/logo.png},thumb-teaser,asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | google     | asset-{asset-id:/cdn/logo.png},thumb-teaser,asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | aws        | asset-{asset-id:/cdn/logo.png},thumb-teaser,asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | azure      | asset-{asset-id:/cdn/logo.png} thumb-teaser asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | fastly     | asset-{asset-id:/cdn/logo.png} thumb-teaser asset-{asset-id:/cdn/logo.png}-thumb-teaser |

  Scenario: Without a CDN provider the thumbnails are not tagged
    Given no CDN provider is selected
    And there is an image thumbnail configuration "teaser"
    And there is an image asset "/cdn/logo.png"
    When I request the thumbnail "teaser" of the image "/cdn/logo.png"
    Then the response status was 200
    And the response had no header "Cache-Tag"
    And the response had no header "Surrogate-Key"

  Scenario Outline: In a chain, one provider that reads commas makes Cache-Tag comma-separated
    Given the CDN provider is "chain"
    And the bundle is configured with:
      """
      cors_cdn:
          chain:
              providers: <providers>
      """
    And there is an image thumbnail configuration "teaser"
    And there is an image asset "/cdn/logo.png"
    When I request the thumbnail "teaser" of the image "/cdn/logo.png"
    Then the response header "Cache-Tag" was "<cache tag>"
    And the response header "Surrogate-Key" was "asset-{asset-id:/cdn/logo.png} thumb-teaser asset-{asset-id:/cdn/logo.png}-thumb-teaser"

    Examples:
      | providers            | cache tag                                                                               |
      | [fastly, cloudflare] | asset-{asset-id:/cdn/logo.png},thumb-teaser,asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | [azure, aws]         | asset-{asset-id:/cdn/logo.png},thumb-teaser,asset-{asset-id:/cdn/logo.png}-thumb-teaser |
      | [fastly, azure]      | asset-{asset-id:/cdn/logo.png} thumb-teaser asset-{asset-id:/cdn/logo.png}-thumb-teaser |

  Scenario Outline: Any Cache-Tag of the app is rewritten, whatever separates the tags
    Given the CDN provider is "cloudflare"
    When a page of the app answers with:
      | Cache-Tag     | <cache tag> |
      | Surrogate-Key | a  b        |
    Then the response header "Cache-Tag" was "<rewritten>"
    And the response header "Surrogate-Key" was "a  b"

    Examples:
      | cache tag    | rewritten |
      | a b c        | a,b,c     |
      | a,b,c        | a,b,c     |
      | a, b ,c      | a,b,c     |
      | ,a,,  b  ,c, | a,b,c     |
      | a	b          | a,b       |

  Scenario: The responses of errors are rewritten too
    Given the CDN provider is "cloudflare"
    When a page of the app answers with:
      | status    | 404   |
      | Cache-Tag | a b c |
    Then the response status was 404
    And the response header "Cache-Tag" was "a,b,c"

  Scenario: A response without Cache-Tag gets none
    Given the CDN provider is "cloudflare"
    When a page of the app answers with:
      | status | 200 |
    Then the response had no header "Cache-Tag"

  Scenario: An empty Cache-Tag stays empty
    Given the CDN provider is "cloudflare"
    When a page of the app answers with:
      | Cache-Tag |  |
    Then the response header "Cache-Tag" was ""

  Scenario: A Cache-Tag of whitespace only becomes empty
    Given the CDN provider is "cloudflare"
    When a page of the app answers with:
      | Cache-Tag | , , |
    Then the response header "Cache-Tag" was ""

  Scenario: With a provider that reads spaces, the Cache-Tag of the app is left as it is
    Given the CDN provider is "azure"
    When a page of the app answers with:
      | Cache-Tag | a, b  c |
    Then the response header "Cache-Tag" was "a, b  c"
