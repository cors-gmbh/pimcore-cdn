@domain @cdn_aws
Feature: Purging Amazon CloudFront
  With CDN_PROVIDER=aws Pimcore's purges become CloudFront invalidations of the distribution, sent by the AWS SDK with
  the SDK's default credential chain: tags as "#tag" items (CloudFront's cache tag invalidation), or mapped to path
  patterns when cors_cdn.aws.tag_invalidation is off; a URL as its path with a trailing wildcard. At most 500 items
  per invalidation. The SDK signs, serialises and retries the requests as in production; only its HTTP handler sends
  them to the fake network.

  Background:
    Given the CDN provider is "aws"
    And the environment variables are:
      | AWS_CLOUDFRONT_DISTRIBUTION_ID | EBEHAT123 |
    And the AWS credentials are the access key "AKIABEHAT" with the secret "behat-secret"

  Scenario: Tags are invalidated as cache tag items, signed for CloudFront
    When the CDN purges the tags "asset-42", "thumb-teaser" and "asset-42"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it was signed with AWS Signature Version 4 for the access key "AKIABEHAT", the region "us-east-1" and the service "cloudfront"
    And it invalidated the paths:
      | #asset-42     |
      | #thumb-teaser |

  Scenario: The region of the configuration signs the request
    Given the bundle is configured with:
      """
      cors_cdn:
          aws:
              region: eu-central-1
      """
    When the CDN purges the single tag "asset-42"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it was signed with AWS Signature Version 4 for the access key "AKIABEHAT", the region "us-east-1" and the service "cloudfront"

  Scenario Outline: CloudFront gets at most 500 items per invalidation
    When the CDN purges <count> numbered tags "tag-{n}"
    Then the purge requests to CloudFront carried the <count> items "#tag-{n}" in batches of <batches>

    Examples:
      | count | batches          |
      | 500   | 500              |
      | 501   | 500 and 1        |
      | 1200  | 500, 500 and 200 |

  Scenario: A URL is invalidated as its path with a wildcard, which covers every query string
    When the CDN purges the URL "https://cdn.example.com/var/assets/cdn/logo%20v2.png?width=300"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it invalidated the paths:
      | /var/assets/cdn/logo%20v2.png* |

  Scenario: A URL without a path invalidates the whole distribution
    When the CDN purges the URL "https://cdn.example.com"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it invalidated the paths:
      | /* |

  Scenario: Without tag invalidation the tags are invalidated as the paths of the thumbnails
    Given the bundle is configured with:
      """
      cors_cdn:
          aws:
              tag_invalidation: false
      """
    And there is an image asset "/cdn/logo.png"
    When the CDN purges the tags "asset-{asset-id:/cdn/logo.png}" and "asset-{asset-id:/cdn/logo.png}-thumb-teaser"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it invalidated the paths:
      | /cdn/{asset-id:/cdn/logo.png}/*                                               |
      | /cdn/{asset-id:/cdn/logo.png}/image-thumb__{asset-id:/cdn/logo.png}__teaser/* |
      | /cdn/{asset-id:/cdn/logo.png}/video-thumb__{asset-id:/cdn/logo.png}__teaser/* |

  Scenario: Without tag invalidation, tags that are no path are skipped with a warning
    Given the bundle is configured with:
      """
      cors_cdn:
          aws:
              tag_invalidation: false
      """
    When the CDN purges the tags "thumb-teaser" and "asset-path-0123456789abcdef"
    Then no request went to any CDN API
    And the warning "CDN tags thumb-teaser, asset-path-0123456789abcdef cannot be mapped to paths and were skipped." was logged

  @wip
  Scenario: Without tag invalidation the paths of a folder with spaces are URL-encoded
    Suspected bug: TagToPathMapper returns unencoded path patterns ("/Car Images/12/*"), CloudFrontPurgeClient passes
    them on as they are, although its own docblock expects paths "already URL-encoded where needed" and CloudFront
    requires URL-encoded paths. The thumbnails are requested as "/Car%20Images/12/...", so the invalidation does not
    match them (purgeByUrl, which takes the path of an encoded URL, is consistent with that).

    Given the bundle is configured with:
      """
      cors_cdn:
          aws:
              tag_invalidation: false
      """
    And there is an image asset "/Car Images/Übersicht.png"
    When the CDN purges the single tag "asset-{asset-id:/Car Images/Übersicht.png}"
    Then the request to CloudFront was "POST https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"
    And it invalidated the paths:
      | /Car%20Images/{asset-id:/Car Images/Übersicht.png}/* |

  Scenario: CloudFront's answer that too many invalidations are in progress fails the purge
    Given CloudFront answers every request with status 400 and the body:
      """
      <?xml version="1.0"?>
      <ErrorResponse xmlns="http://cloudfront.amazonaws.com/doc/2020-05-31/"><Error><Type>Sender</Type><Code>TooManyInvalidationsInProgress</Code><Message>Processing your request will cause you to exceed the maximum number of in-progress wildcard invalidations.</Message></Error><RequestId>behat-request</RequestId></ErrorResponse>
      """
    When the CDN tries to purge the tags "asset-42" and "asset-43"
    Then the purge failed with a message containing "TooManyInvalidationsInProgress"
    And CloudFront received 1 request
    And an error starting with 'CloudFront invalidation failed. Items: #asset-42, #asset-43, Error: Error executing "CreateInvalidation" on "https://cloudfront.amazonaws.com/2020-05-31/distribution/EBEHAT123/invalidation"' was logged

  Scenario: Denied access fails the purge
    Given CloudFront answers every request with status 403 and the body:
      """
      <?xml version="1.0"?>
      <ErrorResponse xmlns="http://cloudfront.amazonaws.com/doc/2020-05-31/"><Error><Type>Sender</Type><Code>AccessDenied</Code><Message>User is not authorized to perform: cloudfront:CreateInvalidation</Message></Error><RequestId>behat-request</RequestId></ErrorResponse>
      """
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "AccessDenied"
    And CloudFront received 1 request

  Scenario: The SDK retries a CloudFront that is unavailable for a moment
    Given CloudFront answers the next 2 requests with status 503
    When the CDN purges the single tag "asset-42"
    Then the purge succeeded
    And CloudFront received 3 requests

  Scenario: Without credentials the purge fails before anything is sent
    Given the AWS credentials are the access key "" with the secret ""
    When the CDN tries to purge the tags "asset-42"
    Then the purge failed with a message containing "credentials"
    And no request went to any CDN API
