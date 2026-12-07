@domain @cdn_google
Feature: Purging Google Cloud CDN
  With CDN_PROVIDER=google Pimcore's purges go to invalidateCache of the URL map: tags as "cacheTags", at most
  cors_cdn.google.max_tags_per_request (100) per request, a URL as host and path. The access token comes from
  Google's Application Default Credentials; here a service account key, exchanged at Google's token endpoint for every
  invalidation.

  Background:
    Given the CDN provider is "google"
    And the environment variables are:
      | GOOGLE_CLOUD_PROJECT | behat-project |
      | GOOGLE_CDN_URL_MAP   | behat-map     |
    And the Application Default Credentials are the key of the service account "purger@behat-project.iam.gserviceaccount.com"

  Scenario: A tag is purged with an access token of the service account
    When the CDN purges the single tag "asset-42"
    Then the requests went out in this order:
      | api                     | request                                                                                                        |
      | Google's token endpoint | POST https://oauth2.googleapis.com/token                                                                       |
      | Google Cloud CDN        | POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache |
    And the request to Google's token endpoint was "POST https://oauth2.googleapis.com/token"
    And its form fields were, besides the assertion:
      | grant_type | urn:ietf:params:oauth:grant-type:jwt-bearer |
    And its assertion was a JWT of the service account "purger@behat-project.iam.gserviceaccount.com" for the scope "https://www.googleapis.com/auth/compute", signed with its key
    And the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And its header "Authorization" was "Bearer google-access-token-1"
    And its header "Accept" was "application/json"
    And its header "Content-Type" was "application/json"
    And its JSON body was:
      """
      {"cacheTags": ["asset-42"]}
      """

  Scenario: Several tags go out in one request, each once
    When the CDN purges the tags "asset-42", "thumb-teaser", "asset-42-thumb-teaser" and "thumb-teaser"
    Then the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And its JSON body was:
      """
      {"cacheTags": ["asset-42", "thumb-teaser", "asset-42-thumb-teaser"]}
      """

  Scenario Outline: Google gets at most 100 tags per request, with a token fetched for each
    When the CDN purges <count> numbered tags "tag-{n}"
    Then the purge requests to Google Cloud CDN carried the <count> items "tag-{n}" in batches of <batches>
    And Google's token endpoint received <tokens> requests

    Examples:
      | count | batches         | tokens |
      | 100   | 100             | 1      |
      | 101   | 100 and 1       | 2      |
      | 250   | 100, 100 and 50 | 3      |

  Scenario: The batch size is configurable
    Given the bundle is configured with:
      """
      cors_cdn:
          google:
              max_tags_per_request: 2
      """
    When the CDN purges 5 numbered tags "tag-{n}"
    Then the purge requests to Google Cloud CDN carried the 5 items "tag-{n}" in batches of 2, 2 and 1
    And request 3 to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And its header "Authorization" was "Bearer google-access-token-3"

  Scenario: A URL is purged as host and path, with its query
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo%20v2.png?width=300"
    Then the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And its JSON body was:
      """
      {"path": "/var/assets/cdn/logo%20v2.png?width=300", "host": "cdn.example.com"}
      """

  Scenario: A URL without a path purges the root of its host
    When the CDN purges the URL "https://cdn.example.com"
    Then the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And its JSON body was:
      """
      {"path": "/", "host": "cdn.example.com"}
      """

  Scenario: Project and URL map are encoded into the path of the API
    Given the environment variables are:
      | GOOGLE_CLOUD_PROJECT | behat project |
      | GOOGLE_CDN_URL_MAP   | map/one       |
    When the CDN purges the single tag "asset-42"
    Then the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/behat%20project/global/urlMaps/map%2Fone/invalidateCache"

  Scenario: A tag with whitespace is refused before anything is sent
    When the CDN tries to purge the tags "asset-42" and "asset	43"
    Then the purge failed with the message 'Cache tag "asset	43" must not contain whitespace.'
    And no request went to any CDN API

  Scenario: Without a credential file there is no Google client
    Given GOOGLE_APPLICATION_CREDENTIALS points to a file that does not exist
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "GOOGLE_APPLICATION_CREDENTIALS"
    And no request went to any CDN API

  Scenario: A token endpoint that refuses the key fails the purge before Google Cloud CDN is asked
    Given Google's token endpoint answers the next request with status 400 and the body:
      """
      {"error": "invalid_grant", "error_description": "Invalid JWT Signature."}
      """
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "invalid_grant"
    And no request went to Google Cloud CDN

  Scenario: An answer of the token endpoint without an access token fails the purge
    Given Google's token endpoint answers the next request with status 200 and the body:
      """
      {"id_token": "not-an-access-token"}
      """
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message "Google Cloud CDN purge: could not obtain an access token from Application Default Credentials."
    And no request went to Google Cloud CDN

  Scenario Outline: An error status of Google Cloud CDN fails the purge
    Given Google Cloud CDN answers the next request with status <status>
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with the message "Google Cloud CDN purge request failed with HTTP <status> for POST https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache"
    And the error "Google Cloud CDN purge request failed. Method: POST, URL: https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache, Status: <status>" was logged

    Examples:
      | status |
      | 400    |
      | 403    |
      | 429    |
      | 500    |

  Scenario: A timeout fails the purge
    Given the next request to Google Cloud CDN times out
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "cURL error 28: Operation timed out"
    And the error "Google Cloud CDN purge request threw an exception. Method: POST, URL: https://compute.googleapis.com/compute/v1/projects/behat-project/global/urlMaps/behat-map/invalidateCache, Error: cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received" was logged

  Scenario: A failed purge from the queue is retried until Google Cloud CDN takes it
    Given Google Cloud CDN answers the next request with status 503
    When Pimcore queues a purge of the tags "asset-42"
    And the CDN purge queue is consumed
    Then Google Cloud CDN received 2 requests
    And the CDN purge queue is empty
    And the failed CDN purge queue holds 0 messages

  Scenario: The configuration takes precedence over the environment variables
    Given the bundle is configured with:
      """
      cors_cdn:
          google:
              project: project-from-config
              url_map: map-from-config
              api_base_url: https://compute.googleapis.com/compute/v1/
      """
    When the CDN purges the single tag "asset-42"
    Then the request to Google Cloud CDN was "POST https://compute.googleapis.com/compute/v1/projects/project-from-config/global/urlMaps/map-from-config/invalidateCache"
