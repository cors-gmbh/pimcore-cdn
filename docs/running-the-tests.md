# Running the Tests

The bundle is tested with Behat on top of CoreShop's testing kit (`coreshop/core-shop`'s TestBundle, see CoreShop's
"Testing Kit" docs). There is one profile:

| Profile   | Features          | Needs             |
|-----------|-------------------|-------------------|
| `default` | `features/domain` | MySQL, OpenSearch |

The bundle has no Pimcore Studio part (no widgets, no Studio API, no frontend sources) and renders no pages, so there
is no `ui_studio` and no `ui` profile, and no workflow for them. Where a scenario needs a response (the `Cache-Tag`
header of a thumbnail), it sends the request through the HTTP kernel of the test app inside the Behat process, which
runs routing, Pimcore's thumbnail controller and every response listener exactly as a web server would, minus the web
server itself.

No scenario reaches Cloudflare, Google, AWS or Azure. The purge clients send their requests to a fake network
(`tests/Behat/Http/CdnHttpFake.php`) that records them and answers as the APIs do: everything the clients do
themselves (building the requests, authentication, batching, error handling, the AWS SDK's signing, serialisation and
retries, the token requests of Google's auth library) runs for real, only the HTTP transport is replaced. That
happens in the test environment only, by a compiler pass of the test app (`FakeCdnHttpPass`, added in
`Kernel::build()`).

| Suite                         | Feature                                                     | What it covers                                                                                                                                                                  |
|-------------------------------|-------------------------------------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `domain_cdn_purge_triggers`   | `features/domain/purge_triggers/purge_triggers.feature`     | What Pimcore purges when real assets, folders, thumbnail configurations, documents and data objects are saved, renamed or deleted; the purge queue and its retries; a CDN that is down or does not answer never fails saving |
| `domain_cdn_cloudflare`       | `features/domain/cloudflare/cloudflare.feature`             | Requests for tags and URLs, batches of 100, whitespace in tags, rejections in the answer, error statuses, timeouts, Messenger's retries and the failure queue                   |
| `domain_cdn_google`           | `features/domain/google/google.feature`                     | The token of a service account key (signed JWT), invalidateCache for tags and URLs, batches, encoded project and URL map, missing credentials, refused tokens, error statuses     |
| `domain_cdn_aws`              | `features/domain/aws/aws.feature`                           | CloudFront invalidations through the AWS SDK: signature, `#tag` items, batches of 500, URL paths, mapped paths without tag invalidation, errors, the SDK's retries, no credentials |
| `domain_cdn_azure`            | `features/domain/azure/azure.feature`                       | Entra ID token (client credentials) and its reuse, purges of mapped paths and of URLs, batches of 100, refused tokens, error statuses                                            |
| `domain_cdn_chain`            | `features/domain/chain/chain.feature`                       | Order of the providers, Fastly in the chain, a failing provider, the failure re-thrown, retries, no providers, unknown providers                                                |
| `domain_cdn_tag_mapping`      | `features/domain/tag_mapping/tag_mapping.feature`           | Tags to thumbnail paths, compared with the URLs Pimcore gives the thumbnails; unmappable tags, the `purge_all` strategy, the thumbnail frontend prefix                           |
| `domain_cdn_cache_tag_header` | `features/domain/cache_tag_header/cache_tag_header.feature` | `Cache-Tag` of real thumbnail responses per provider and chain, the rewrite of any `Cache-Tag` of the app (separators, errors, empty values), `Surrogate-Key` untouched           |
| `domain_cdn_image_transform`  | `features/domain/image_transform/image_transform.feature`   | The `/cdn-cgi/image` URLs of thumbnails with `CDN_IMAGE_OPTIMIZER=cloudflare`: transformations, format, quality, dpr, encoding, fallbacks to Pimcore, missing base URL           |
| `domain_cdn_configuration`    | `features/domain/configuration/configuration.feature`       | Defaults, registered purge clients, refused configurations, a missing credential variable                                                                                        |

Bundle-specific steps live in `tests/Behat` (namespace `CORS\Bundle\CdnBundle\Tests\Behat`), suites in
`tests/Behat/Resources/config/suites`. Everything else (contexts, profiles, lanes) comes from the kit. The test app
itself is configured in `config/packages/test/cors_cdn.yaml` and `config/routes/test/cdn_behat.yaml`
(`config/packages/test/config.yaml` is synced from the CORS bundle template and stays as it is):

- The bundle runs on its defaults; every credential comes from an environment variable the scenario sets. Scenarios
  that need another `cors_cdn` configuration ("Given the bundle is configured with:") get a container of their own
  for the bundle, built from that configuration by the bundle's extension (`ScenarioCdnConfiguration`); Pimcore's
  purge client registry and the bundle's `Cache-Tag` listener of the app hand over to it.
- Environment variables are resolved once per container. FriendsOfBehat boots the kernel anew for every scenario, and
  a step that sets a variable fails when the container of the scenario has already resolved it (set CDN_PROVIDER and
  friends before the first step that creates an element). The variables are restored after every scenario.
- Google's credentials are a service account key generated for the scenario; the token requests of Google's auth
  library go to the fake network as well. The AWS SDK sees only the credentials the scenario sets (no credential
  files, no instance metadata).
- Pimcore's purge queue (`pimcore_cdn_purge`) stays a doctrine queue: the scenarios consume it with
  `messenger:consume` inside the Behat process (`tests/Behat/Service/PurgeQueueWorker.php`), so failed purges are
  retried and end in `pimcore_cdn_purge_failed` as with a worker. Only the delay between the retries is dropped.
- Thumbnail configurations of the scenarios are stored in Pimcore's settings store instead of Symfony config files,
  which would be read only from the next container build on.
- Originals (`/var/assets/...`) are served by the web server, not by Pimcore, so their tags on the response side are
  not covered; the purges of originals are.
- The test app registers CoreShop's `CoreShopTestBundle` only, not CoreShop's core bundle: the bundle uses nothing of
  CoreShop. The Behat workflow of CI still calls `bin/console coreshop:install`, which the test environment answers
  with a placeholder command (`tests/Behat/Command/CoreShopInstallPlaceholderCommand.php`).

The existing PHPUnit tests (`tests/Unit`) stay as they are.

## Prerequisites

- `composer install` (pulls `coreshop/core-shop` in as a dev dependency, which ships the kit and its contexts;
  `coreshop/test-setup` brings Behat and the bootstrap of the Behat process). The kit needs PHP 8.4 or later.
- MySQL on `127.0.0.1:33306` (root/root) and OpenSearch on `http://127.0.0.1:19200`: the kit's defaults, the same
  servers CoreShop's own Behat setup uses. The bundle gets its own database `cdn_behat` and index prefix `cdn_behat_`
  (see `.testkit.env`), so it does not collide with CoreShop or other bundles on the same servers. Create the database
  once: `CREATE DATABASE cdn_behat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`.
- The Pimcore license variables in `.env.local` (`PIMCORE_ENCRYPTION_SECRET`, `PIMCORE_PRODUCT_KEY`).

## Install

From the bundle root (`K` is only a shorthand):

```bash
K=vendor/bin/coreshop-testkit
$K shell bin/console assets:install --symlink
rm -rf var/cache
cp .env.local var/.env.local.bak                  # pimcore-install appends to it, see below
$K shell vendor/bin/pimcore-install --no-interaction --skip-validation \
    --install-profile 'CoreShop\Bundle\TestBundle\InstallProfile\CoreShopTestInstallProfile'
cp var/.env.local.bak .env.local
git checkout config/bundles.php                   # see below
$K shell bin/console pimcore:deployment:classes-rebuild --force --create-classes
$K shell bin/console generic-data-index:update:index -r
```

`$K shell` runs a command with the kit's environment (`APP_ENV=test`, database DSN, index prefix, ...).
`pimcore-install` appends `DATABASE_URL` and friends of the test database to `.env.local`, which would point the dev
stack at it, hence the copy. It also rewrites `config/bundles.php`, which the checkout restores. The bundle has no
installer of its own, so there is no `pimcore:bundle:install` step.

## Run

```bash
$K run features/domain               # domain profile, no web server needed
$K all 1 everything                  # every profile there is, one lane
```

The kit picks the profile from the path; do not pass `-p` to `run`. Further arguments go to Behat, e.g.
`$K run features/domain/chain --name="first failure"`.

Scenarios tagged `@wip` describe what the bundle should do but currently does not (each has a description starting
with "Suspected bug"); the profile excludes them. Run them with

```bash
$K shell vendor/bin/behat --strict --no-interaction -f progress --config behat.yml.dist -p default --tags='@wip'
```

CI runs the plain Behat invocation, which works locally as well:

```bash
$K shell vendor/bin/behat --strict --no-interaction -vvv -f progress --config behat.yml.dist -p default
```

## Local overrides

The committed settings use the kit's default ports (web server 9080, chromedriver 9515). The domain profile needs
neither, but `all` checks them. If they are taken on your machine, keep the overrides in two git-ignored files instead
of changing committed ones:

`.testkit.local.env`:

```bash
. "$TESTKIT_PROJECT_DIR/.testkit.env"
TESTKIT_HTTP_PORT_BASE=9549                 # lane 1 = :9550
TESTKIT_CHROMEDRIVER_PORT=10050
TESTKIT_CHROMEDRIVER_PORT_BASE=10050
TESTKIT_BEHAT_CONFIG_BASE=behat.local.yml
```

`behat.local.yml`:

```yaml
imports:
    - behat.yml.dist
```

Then select them with an absolute path before calling the kit: `export TESTKIT_CONFIG=$PWD/.testkit.local.env`.

## CI

`.github/workflows/behat_domain.yml` calls `behat.yaml` of `cors-gmbh/shared-workflows` with the `default` profile: a
mirror of the Behat workflow of `coreshop/workflow-collection` that takes the Pimcore registration
(`PIMCORE_ENCRYPTION_SECRET`, `PIMCORE_PRODUCT_KEY`; `PIMCORE_INSTANCE_IDENTIFIER` is passed on as well, but the
identifier is set in `config/license.yaml`) as the explicit secret `env_local`
and the composer credentials (`COMPOSER_AUTH`, optional here: every dependency is public) as `composer_auth`, since
`secrets: inherit` does not reach a workflow of another organization. The scenarios need no CDN credentials.
