[![CORS - One system. Down to the Core.](https://raw.githubusercontent.com/cors-gmbh/.github/refs/heads/main/cors-banner.jpg)](https://cors.gmbh)

# CORS Pimcore CDN (cors/pimcore-cdn)

Provider implementations for Pimcore's built-in CDN integration (Pimcore 2026.2 and later). Pimcore emits
`Surrogate-Key` / `Cache-Tag` headers on thumbnail responses and dispatches purge messages when assets or
thumbnail configurations change; this bundle adds the purge clients that send those purges to **Cloudflare**,
**Google Cloud CDN**, **AWS CloudFront** and **Azure Front Door**.

## Features

- Purge clients for Cloudflare, Google Cloud CDN, AWS CloudFront and Azure Front Door, selected with Pimcore's
  `CDN_PROVIDER` environment variable.
- Cloudflare image transformations (`/cdn-cgi/image/…`) as a Pimcore image optimizer (`CDN_IMAGE_OPTIMIZER=cloudflare`).
- `chain` provider that purges several stacked CDNs (for example Cloudflare in front of Azure Front Door) in order.
- Tag-to-path mapping for CDNs without cache tags (Azure Front Door, CloudFront without `CacheTagConfig`).
- Rewrites Pimcore's space-separated `Cache-Tag` header to the comma-separated form Cloudflare, CloudFront and
  Cloud CDN expect.
- Every failed purge is re-thrown, so Symfony Messenger retries it instead of leaving stale objects at the edge.

## Requirements

- PHP 8.3 or later
- Pimcore 2026.2 or later
- `google/auth` for the `google` provider, `aws/aws-sdk-php` for the `aws` provider (both optional)

## Installation

1. Install the bundle, plus the SDK of the provider you use:

   ```bash
   composer require cors/pimcore-cdn:^2026.1
   composer require google/auth        # only for CDN_PROVIDER=google
   composer require aws/aws-sdk-php    # only for CDN_PROVIDER=aws
   ```

2. Register the bundle in `config/bundles.php`:

   ```php
   return [
       // ...
       CORS\Bundle\CdnBundle\CORSCdnBundle::class => ['all' => true],
   ];
   ```

3. Select the provider and the public CDN URL, and set the provider credentials (see
   [Configuration](docs/01-configuration.md)):

   ```dotenv
   CDN_PROVIDER=cloudflare
   CDN_BASE_URL=https://cdn.example.com
   CLOUDFLARE_ZONE_ID=...
   CLOUDFLARE_API_TOKEN=...
   ```

4. Run a Messenger worker for Pimcore's purge transport:

   ```bash
   bin/console messenger:consume pimcore_cdn_purge
   ```

## Documentation

- [Configuration and providers](docs/01-configuration.md) – `cors_cdn` configuration reference, setup per provider,
  stacked CDNs, the `Cache-Tag` rewrite and tag-to-path mapping.
- [Running the tests](docs/running-the-tests.md) – the Behat suites on CoreShop's testing kit, how to install and run
  them locally and in CI.

## Development

```bash
docker compose up -d
docker compose exec php composer install
docker compose exec php vendor/bin/pimcore-install \
    --install-profile='App\InstallProfile\StudioInstallProfile' \
    --admin-username=admin --admin-password=admin --no-interaction
docker compose exec php composer test
```

## License

[MIT](https://opensource.org/license/mit), see [LICENSE.md](LICENSE.md).
