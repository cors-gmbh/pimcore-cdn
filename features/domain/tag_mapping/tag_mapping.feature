@domain @cdn_tag_mapping
Feature: Mapping cache tags to paths for CDNs without cache tags
  Azure Front Door, and CloudFront with tag_invalidation off, purge by path only. TagToPathMapper turns Pimcore's tags
  into path patterns of the thumbnails, below Pimcore's thumbnail frontend prefix:
  "asset-<id>" becomes the thumbnail folder of the asset, "asset-<id>-thumb-<config>" its image and video thumbnail
  folders of that configuration. "thumb-<config>" and "asset-path-<hash>" name no path: they are skipped with a
  warning, or, with the strategy "purge_all", replaced by a purge of everything. The scenarios purge through Azure
  Front Door and compare the paths with the URLs Pimcore gives the thumbnails.

  Background:
    Given the CDN provider is "azure"
    And the environment variables are:
      | AZURE_FRONTDOOR_RESOURCE_ID | /subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat |
      | AZURE_TENANT_ID             | tenant-behat                                                                                                                |
      | AZURE_CLIENT_ID             | client-behat                                                                                                                |
      | AZURE_CLIENT_SECRET         | secret-behat                                                                                                                |
    And there is an image thumbnail configuration "teaser"
    And there is an image asset "/cdn/logo.png"

  Scenario: The tag of an asset becomes the folder of all its thumbnails
    When the CDN purges the single tag "asset-{asset-id:/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/cdn/{asset-id:/cdn/logo.png}/*"]}
      """
    And its paths cover the URL of the thumbnail "teaser" of the image "/cdn/logo.png"

  Scenario: The tag of a thumbnail of an asset becomes the folders of its image and video thumbnails
    When the CDN purges the single tag "asset-{asset-id:/cdn/logo.png}-thumb-teaser"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": [
        "/cdn/{asset-id:/cdn/logo.png}/image-thumb__{asset-id:/cdn/logo.png}__teaser/*",
        "/cdn/{asset-id:/cdn/logo.png}/video-thumb__{asset-id:/cdn/logo.png}__teaser/*"
      ]}
      """
    And its paths cover the URL of the thumbnail "teaser" of the image "/cdn/logo.png"

  Scenario: An asset in the root folder
    Given there is an image asset "/logo.png"
    When the CDN purges the single tag "asset-{asset-id:/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/{asset-id:/logo.png}/*"]}
      """
    And its paths cover the URL of the thumbnail "teaser" of the image "/logo.png"

  Scenario: An asset that was renamed is purged under its new folder
    Given there is an image asset "/cdn/old/logo.png"
    When I rename the asset "/cdn/old" to "new"
    And the CDN purges the single tag "asset-{asset-id:/cdn/new/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/cdn/new/{asset-id:/cdn/new/logo.png}/*"]}
      """

  Scenario: Every path goes out once
    When the CDN purges the tags "asset-{asset-id:/cdn/logo.png}", "asset-{asset-id:/cdn/logo.png}-thumb-teaser" and "asset-{asset-id:/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": [
        "/cdn/{asset-id:/cdn/logo.png}/*",
        "/cdn/{asset-id:/cdn/logo.png}/image-thumb__{asset-id:/cdn/logo.png}__teaser/*",
        "/cdn/{asset-id:/cdn/logo.png}/video-thumb__{asset-id:/cdn/logo.png}__teaser/*"
      ]}
      """

  Scenario: Tags that name no path are skipped with a warning, the others are purged
    When the CDN purges the tags "thumb-teaser", "asset-{asset-id:/cdn/logo.png}" and "{path-tag:/var/assets/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/cdn/{asset-id:/cdn/logo.png}/*"]}
      """
    And the warning "CDN tags thumb-teaser, {path-tag:/var/assets/cdn/logo.png} cannot be mapped to paths and were skipped." was logged

  Scenario: The tags of an asset that does not exist (any more) are skipped with a warning
    When the CDN purges the tags "asset-999999" and "asset-999999-thumb-teaser"
    Then no request went to any CDN API
    And the warning "CDN tags asset-999999, asset-999999-thumb-teaser cannot be mapped to paths and were skipped." was logged

  Scenario: With the strategy "purge_all" a tag that names no path purges everything
    Given the bundle is configured with:
      """
      cors_cdn:
          path_only_purge:
              unmappable_tag_strategy: purge_all
      """
    When the CDN purges the tags "asset-{asset-id:/cdn/logo.png}" and "thumb-teaser"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/*"]}
      """
    And the warning 'CDN tags thumb-teaser cannot be mapped to paths, purging everything ("/*").' was logged

  Scenario: With the strategy "purge_all" tags that name paths purge only those
    Given the bundle is configured with:
      """
      cors_cdn:
          path_only_purge:
              unmappable_tag_strategy: purge_all
      """
    When the CDN purges the single tag "asset-{asset-id:/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/cdn/{asset-id:/cdn/logo.png}/*"]}
      """
    And no warning was logged

  Scenario: The paths are below Pimcore's thumbnail frontend prefix
    Given Pimcore serves the thumbnails below "/media"
    When the CDN purges the single tag "asset-{asset-id:/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/media/cdn/{asset-id:/cdn/logo.png}/*"]}
      """
    And its paths cover the URL of the thumbnail "teaser" of the image "/cdn/logo.png"

  @wip
  Scenario: A thumbnail frontend prefix with the host of the CDN is not part of the paths
    Suspected bug: PimcoreAssetThumbnailDirectoryResolver puts assets.frontend_prefixes.thumbnail in front of the path
    as it is. That prefix is commonly the URL of the CDN ("https://cdn.example.com"), which yields content paths like
    "https://cdn.example.com/cdn/12/*" (CloudFront invalidation paths alike) instead of "/cdn/12/*".

    Given Pimcore serves the thumbnails below "https://cdn.example.com"
    When the CDN purges the single tag "asset-{asset-id:/cdn/logo.png}"
    Then the request to Azure Front Door was "POST https://management.azure.com/subscriptions/sub-behat/resourceGroups/rg-behat/providers/Microsoft.Cdn/profiles/profile-behat/afdEndpoints/endpoint-behat/purge?api-version=2024-02-01"
    And its JSON body was:
      """
      {"contentPaths": ["/cdn/{asset-id:/cdn/logo.png}/*"]}
      """
