@domain @cdn_image_transform
Feature: Thumbnails transformed by Cloudflare Images
  With CDN_IMAGE_OPTIMIZER=cloudflare Pimcore gives a thumbnail the URL of Cloudflare's image transformation of the
  original (/cdn-cgi/image/<options>/<original>) on CDN_BASE_URL, instead of a thumbnail it generates itself. Pimcore
  decides which thumbnail configurations can be transformed by the CDN (ThumbnailTransformResolver); the bundle's
  adapter turns the transformation into Cloudflare's options.

  Pimcore's thumbnail configurations have the quality 85 unless they set another.

  Background:
    Given the image optimizer is "cloudflare"
    And the CDN base URL is "https://cdn.example.com"

  Scenario Outline: A transformation of Pimcore becomes the options of Cloudflare
    Given there is an image thumbnail configuration "teaser" with:
      | item   | arguments   |
      | <item> | <arguments> |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was "https://cdn.example.com/cdn-cgi/image/<options>/var/assets/cdn/logo.png"

    Examples:
      | item          | arguments                                 | options                                                                       |
      | scaleByWidth  | width=300                                 | width=300,fit=scale-down,format=auto,quality=85                               |
      | scaleByHeight | height=200                                | height=200,fit=scale-down,format=auto,quality=85                              |
      | resize        | width=300, height=200                     | width=300,height=200,fit=squeeze,format=auto,quality=85                       |
      | resize        | width=300                                 | width=300,fit=scale-down,format=auto,quality=85                               |
      | contain       | width=300, height=200                     | width=300,height=200,fit=scale-down,format=auto,quality=85                    |
      | cover         | width=300, height=200                     | width=300,height=200,fit=cover,format=auto,quality=85                         |
      | cover         | width=300, height=200, positioning=center | width=300,height=200,fit=cover,format=auto,quality=85                         |
      | crop          | x=10, y=20, width=100, height=50          | trim.left=10,trim.top=20,trim.width=100,trim.height=50,format=auto,quality=85 |

  Scenario: A crop followed by a resize
    Given there is an image thumbnail configuration "teaser" with:
      | item         | arguments                        |
      | crop         | x=10, y=20, width=100, height=50 |
      | scaleByWidth | width=50                         |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was "https://cdn.example.com/cdn-cgi/image/trim.left=10,trim.top=20,trim.width=100,trim.height=50,width=50,fit=scale-down,format=auto,quality=85/var/assets/cdn/logo.png"

  Scenario Outline: Format, quality and high resolution of the configuration
    Given there is an image thumbnail configuration "teaser" with:
      | item            | arguments        |
      | scaleByWidth    | width=300        |
      | format          | value=<format>   |
      | quality         | value=<quality>  |
      | high resolution | value=<high res> |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was "https://cdn.example.com/cdn-cgi/image/<options>/var/assets/cdn/logo.png"

    Examples:
      | format | quality | high res | options                                               |
      | SOURCE | 85      | 1        | width=300,fit=scale-down,format=auto,quality=85       |
      | JPEG   | 80      | 1        | width=300,fit=scale-down,format=jpeg,quality=80       |
      | jpg    | 85      | 1        | width=300,fit=scale-down,format=jpeg,quality=85       |
      | WEBP   | 75      | 2        | width=300,fit=scale-down,format=webp,quality=75,dpr=2 |
      | AVIF   | 60      | 2        | width=300,fit=scale-down,format=avif,quality=60,dpr=2 |

  @wip
  Scenario Outline: Only formats Cloudflare knows are asked for
    Suspected bug: the adapter passes Pimcore's format on as it is (only "jpg" becomes "jpeg"). Cloudflare's format
    option takes auto, avif, webp, jpeg, baseline-jpeg and json (developers.cloudflare.com/images/optimization/features,
    read 2026-12-07); "png" and "pjpeg", which Pimcore's thumbnail configurations offer, are not among them. Expected
    here: no format option for PNG (Cloudflare keeps the format of the original), "jpeg" for PJPEG (Cloudflare's JPEG
    is progressive).

    Given there is an image thumbnail configuration "teaser" with:
      | item         | arguments      |
      | scaleByWidth | width=300      |
      | format       | value=<format> |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was "https://cdn.example.com/cdn-cgi/image/<options>/var/assets/cdn/logo.png"

    Examples:
      | format | options                                         |
      | PNG    | width=300,fit=scale-down,quality=85             |
      | PJPEG  | width=300,fit=scale-down,format=jpeg,quality=85 |

  Scenario: The path of the original is URL-encoded
    Given there is an image thumbnail configuration "teaser" with:
      | item         | arguments |
      | scaleByWidth | width=300 |
    And there is an image asset "/Car Images/Übersicht 2026.png"
    Then the URL of the thumbnail "teaser" of the image "/Car Images/Übersicht 2026.png" was "https://cdn.example.com/cdn-cgi/image/width=300,fit=scale-down,format=auto,quality=85/var/assets/Car%20Images/%C3%9Cbersicht%202026.png"

  Scenario: A trailing slash of the CDN base URL is not doubled
    Given the CDN base URL is "https://cdn.example.com/"
    And there is an image thumbnail configuration "teaser" with:
      | item         | arguments |
      | scaleByWidth | width=300 |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was "https://cdn.example.com/cdn-cgi/image/width=300,fit=scale-down,format=auto,quality=85/var/assets/cdn/logo.png"

  Scenario Outline: Transformations the CDN cannot reproduce stay thumbnails of Pimcore
    Given there is an image thumbnail configuration "teaser" with:
      | item   | arguments   |
      | <item> | <arguments> |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was one of Pimcore

    Examples:
      | item   | arguments                                  |
      | cover  | width=300, height=200, positioning=topleft |
      | rotate | angle=90                                   |

  Scenario: A high resolution other than 2 stays a thumbnail of Pimcore
    Given there is an image thumbnail configuration "teaser" with:
      | item            | arguments |
      | scaleByWidth    | width=300 |
      | high resolution | value=1.5 |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was one of Pimcore

  Scenario: Without a CDN base URL a thumbnail URL cannot be built
    The exception reaches whatever asks for the URL, e.g. the rendering of a page.

    Given the CDN base URL is ""
    And there is an image thumbnail configuration "teaser" with:
      | item         | arguments |
      | scaleByWidth | width=300 |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" failed with the message "CDN_BASE_URL must be set when CDN_IMAGE_OPTIMIZER=cloudflare (cannot build an absolute /cdn-cgi/image URL without it)."

  Scenario Outline: Without the Cloudflare optimizer Pimcore generates the thumbnails
    Given the image optimizer is "<optimizer>"
    And there is an image thumbnail configuration "teaser" with:
      | item         | arguments |
      | scaleByWidth | width=300 |
    And there is an image asset "/cdn/logo.png"
    Then the URL of the thumbnail "teaser" of the image "/cdn/logo.png" was one of Pimcore

    Examples:
      | optimizer |
      |           |
      | imgix     |
